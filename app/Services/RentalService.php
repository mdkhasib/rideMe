<?php

namespace App\Services;

use App\Models\Admin;
use App\Models\AuditLog;
use App\Models\DamageClaim;
use App\Models\RentalBooking;
use App\Models\RentalListing;
use App\Models\User;
use App\Models\Vehicle;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class RentalService
{
    public function __construct(private FareService $fares, private WalletService $wallets, private KycService $kyc) {}

    public function createListing(User $owner, array $data): RentalListing
    {
        $vehicle = Vehicle::with('category')->find($data['vehicle_id']);
        Fail::unless($vehicle && $vehicle->isOwnedBy($owner), 'vehicle_id', 'This is not your vehicle.');
        Fail::unless($vehicle->isApproved(), 'vehicle_id', 'This vehicle is not verified yet.');
        Fail::unless(! $vehicle->rentalListing, 'vehicle_id', 'This vehicle is already listed.');
        Fail::unless($vehicle->category->requires_licence || $data['mode'] === 'self_drive', 'mode', 'Cycles can only be rented self-ride.');

        $this->fares->assertRentalPrices($vehicle, (int) $data['price_per_hour'], (int) $data['price_per_day']);

        return RentalListing::create([
            'owner_user_id' => $owner->id, 'vehicle_id' => $vehicle->id, 'city_id' => $data['city_id'],
            'mode' => $data['mode'], 'price_per_hour' => $data['price_per_hour'], 'price_per_day' => $data['price_per_day'],
            'deposit' => $data['deposit'] ?? 0, 'pickup_address' => $data['pickup_address'], 'rules' => $data['rules'] ?? null,
        ]);
    }

    /** Hourly up to the daily price; from 24 hours on, charged per started day. */
    public function quote(RentalListing $listing, CarbonInterface $start, CarbonInterface $end): int
    {
        $hours = (int) ceil($start->diffInMinutes($end) / 60);

        return $hours < 24
            ? min($hours * $listing->price_per_hour, $listing->price_per_day)
            : (int) ceil($hours / 24) * $listing->price_per_day;
    }

    public function isFree(RentalListing $listing, CarbonInterface $start, CarbonInterface $end, ?int $ignoreId = null): bool
    {
        return ! $listing->bookings()->whereIn('status', ['accepted', 'active'])
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->where('starts_at', '<', $end)->where('ends_at', '>', $start)->exists();
    }

    /** Renter asks for the vehicle; rent and deposit are taken from the wallet and held until the owner answers. */
    public function request(User $renter, RentalListing $listing, string $mode, string $startsAt, string $endsAt): RentalBooking
    {
        $start = Carbon::parse($startsAt);
        $end = Carbon::parse($endsAt);
        $listing->loadMissing('vehicle.category');

        Fail::unless($listing->status === 'active', 'listing', 'This vehicle is not available.');
        Fail::unless($listing->owner_user_id !== $renter->id, 'listing', 'You cannot rent your own vehicle.');
        Fail::unless($listing->allows($mode), 'mode', 'This vehicle is not offered that way.');
        Fail::unless($start->isFuture() && $end->gt($start), 'starts_at', 'Choose a start in the future and an end after it.');
        Fail::unless($this->isFree($listing, $start, $end), 'starts_at', 'The vehicle is already booked for those dates.');

        if ($mode === 'self_drive') {
            Fail::unless($this->kyc->hasValidDocument($renter, ['nid', 'passport']), 'mode', 'Verify your NID or passport before a self-drive rental.');
            if ($listing->vehicle->category->requires_licence) {
                $licensed = $this->kyc->hasValidDocument($renter, ['driving_licence'])
                    || ($renter->driverProfile?->isApproved() ?? false);
                Fail::unless($licensed, 'mode', 'Verify your driving licence before a self-drive rental.');
            }
        }

        $price = $this->quote($listing, $start, $end);

        return DB::transaction(function () use ($renter, $listing, $mode, $start, $end, $price) {
            $booking = RentalBooking::create([
                'rental_listing_id' => $listing->id, 'user_id' => $renter->id, 'mode' => $mode,
                'starts_at' => $start, 'ends_at' => $end, 'price' => $price, 'deposit' => $listing->deposit,
                'commission' => $this->fares->commission('rental', $price),
            ]);

            $this->wallets->debit($renter, $price + $listing->deposit, 'rental_payment', $booking, 'Rental payment and deposit');
            Notifier::send($listing->owner, 'rental.requested', 'New rental request', 'Someone wants to rent your vehicle.', ['rental_booking_id' => $booking->id]);

            return $booking;
        });
    }

    public function accept(RentalBooking $booking): RentalBooking
    {
        Fail::unless($booking->status === 'requested', 'booking', 'This request was already answered.');
        Fail::unless($this->isFree($booking->listing, $booking->starts_at, $booking->ends_at, $booking->id), 'booking', 'The vehicle is already booked for those dates.');

        $booking->update(['status' => 'accepted']);
        Notifier::send($booking->user, 'rental.accepted', 'Rental accepted', 'The owner accepted your rental.', ['rental_booking_id' => $booking->id]);

        return $booking;
    }

    public function reject(RentalBooking $booking): RentalBooking
    {
        Fail::unless($booking->status === 'requested', 'booking', 'This request was already answered.');

        return DB::transaction(function () use ($booking) {
            $booking->update(['status' => 'rejected']);
            $this->wallets->credit($booking->user, $booking->price + $booking->deposit, 'rental_refund', $booking, 'Rental request declined');

            return $booking;
        });
    }

    /** Renter cancels. Free until the cut-off; after that part of the rent goes to the owner. */
    public function cancel(RentalBooking $booking): RentalBooking
    {
        Fail::unless(in_array($booking->status, ['requested', 'accepted'], true), 'booking', 'This rental can no longer be cancelled.');

        return DB::transaction(function () use ($booking) {
            $free = $booking->status === 'requested'
                || now()->diffInMinutes($booking->starts_at, false) >= config('rideme.rental.cancel_free_hours') * 60;
            $rentBack = $free ? $booking->price : (int) floor($booking->price * config('rideme.rental.late_cancel_refund_percent') / 100);
            $kept = $booking->price - $rentBack;

            $booking->update(['status' => 'cancelled']);
            $this->wallets->credit($booking->user, $rentBack + $booking->deposit, 'rental_refund', $booking, 'Rental cancelled');
            $this->wallets->credit($booking->listing->owner, $kept - $this->fares->commission('rental', $kept), 'rental_earning', $booking, 'Late cancellation');

            return $booking;
        });
    }

    /** Owner hands the vehicle over, recording its condition. */
    public function handOver(RentalBooking $booking, User $by, array $condition): RentalBooking
    {
        Fail::unless($booking->status === 'accepted', 'booking', 'Only an accepted rental can be handed over.');

        return DB::transaction(function () use ($booking, $by, $condition) {
            $booking->handovers()->create($condition + ['type' => 'pickup', 'recorded_by_user_id' => $by->id]);
            $booking->update(['status' => 'active', 'picked_up_at' => now()]);

            return $booking;
        });
    }

    /** Owner takes the vehicle back; a late return is charged from the deposit. */
    public function takeBack(RentalBooking $booking, User $by, array $condition): RentalBooking
    {
        Fail::unless($booking->status === 'active', 'booking', 'This rental is not out with the renter.');

        return DB::transaction(function () use ($booking, $by, $condition) {
            $lateMinutes = max(0, $booking->ends_at->diffInMinutes(now(), false));
            $lateFee = (int) min(
                $booking->deposit,
                ceil($lateMinutes / 60) * $booking->listing->price_per_hour * config('rideme.rental.late_fee_multiplier'),
            );

            $booking->handovers()->create($condition + ['type' => 'return', 'recorded_by_user_id' => $by->id]);
            $booking->update(['status' => 'returned', 'returned_at' => now(), 'late_fee' => $lateFee]);

            return $booking;
        });
    }

    public function fileClaim(RentalBooking $booking, int $amount, string $description, array $photos = []): DamageClaim
    {
        Fail::unless($booking->status === 'returned' && ! $booking->damageClaim, 'booking', 'A damage claim can be made once, after the vehicle is returned.');
        Fail::unless($amount <= $booking->deposit - $booking->late_fee, 'amount_claimed', 'The claim cannot be more than the remaining deposit.');

        return $booking->damageClaim()->create(['amount_claimed' => $amount, 'description' => $description, 'photos' => $photos ?: null]);
    }

    public function resolveClaim(DamageClaim $claim, ?Admin $admin, int $approvedAmount): RentalBooking
    {
        Fail::unless($claim->status === 'open', 'claim', 'This claim was already decided.');
        Fail::unless($approvedAmount >= 0 && $approvedAmount <= $claim->amount_claimed, 'amount_approved', 'The approved amount cannot exceed the claim.');

        return DB::transaction(function () use ($claim, $admin, $approvedAmount) {
            $claim->update([
                'status' => $approvedAmount > 0 ? 'approved' : 'rejected', 'amount_approved' => $approvedAmount,
                'resolved_by_admin_id' => $admin?->id, 'resolved_at' => now(),
            ]);
            $claim->rentalBooking->update(['damage_deduction' => $approvedAmount]);
            AuditLog::record($admin, 'damage_claim.resolved', $claim, ['approved' => $approvedAmount]);

            return $this->close($claim->rentalBooking->refresh());
        });
    }

    /** Settle: pay the owner, release what is left of the deposit to the renter. */
    public function close(RentalBooking $booking): RentalBooking
    {
        Fail::unless($booking->status === 'returned', 'booking', 'The vehicle must be returned first.');
        Fail::unless($booking->damageClaim?->status !== 'open', 'booking', 'The damage claim is still being reviewed.');

        return DB::transaction(function () use ($booking) {
            $deductions = $booking->late_fee + $booking->damage_deduction;

            $this->wallets->credit($booking->user, $booking->deposit - $deductions, 'rental_deposit_release', $booking, 'Deposit returned');
            $this->wallets->credit($booking->listing->owner, $booking->price - $booking->commission + $deductions, 'rental_earning', $booking, 'Rental earning');
            $booking->update(['status' => 'closed']);

            return $booking;
        });
    }
}
