<?php

namespace App\Services;

use App\Models\Admin;
use App\Models\AuditLog;
use App\Models\DriverPresence;
use App\Models\Rating;
use App\Models\RideOffer;
use App\Models\RideRequest;
use App\Models\Trip;
use App\Models\User;
use App\Models\Vehicle;
use App\Support\Geo;
use Illuminate\Support\Facades\DB;

/**
 * On-demand rides: the passenger asks, nearby drivers are offered the ride, the first to accept gets it,
 * then the ride moves accepted, arrived, in progress, completed. Money moves through the wallet.
 */
class RideDispatchService
{
    public function __construct(private RidePricingService $pricing, private WalletService $wallets, private FareService $fares) {}

    // ---- Driver availability -------------------------------------------

    public function goOnline(User $driver, int $vehicleId, float $lat, float $lng): DriverPresence
    {
        $profile = $driver->driverProfile;
        Fail::unless($profile && $profile->isApproved() && $profile->driver_type !== 'hired', 'vehicle_id', 'Only verified drivers can take rides.');

        $vehicle = Vehicle::with('category')->find($vehicleId);
        Fail::unless($vehicle && $vehicle->isOwnedBy($driver) && $vehicle->isApproved(), 'vehicle_id', 'Choose one of your verified vehicles.');
        $this->pricing->pricingFor($vehicle->vehicle_category_id);

        return DriverPresence::updateOrCreate(['user_id' => $driver->id], [
            'vehicle_id' => $vehicle->id, 'is_online' => true, 'lat' => $lat, 'lng' => $lng, 'last_seen_at' => now(),
        ]);
    }

    public function goOffline(User $driver): void
    {
        Fail::unless(! $this->currentRideOfDriver($driver), 'ride', 'Finish or cancel your current ride first.');

        DriverPresence::where('user_id', $driver->id)->update(['is_online' => false]);
    }

    public function updateLocation(User $driver, float $lat, float $lng): DriverPresence
    {
        $presence = DriverPresence::where('user_id', $driver->id)->first();
        Fail::unless((bool) $presence, 'location', 'Go online first.');

        $presence->update(['lat' => $lat, 'lng' => $lng, 'last_seen_at' => now()]);

        return $presence;
    }

    // ---- Asking for a ride ---------------------------------------------

    /**
     * @param  array{vehicle_category_id: int, pickup_lat: float, pickup_lng: float, dropoff_lat: float, dropoff_lng: float, pickup_label?: ?string, dropoff_label?: ?string, payment_method: string}  $data
     */
    public function request(User $passenger, array $data): RideRequest
    {
        Fail::unless(! $this->currentRideOfPassenger($passenger), 'ride', 'You already have a ride in progress.');
        Fail::unless($this->wallets->balance($passenger) >= 0, 'payment_method', 'Settle your wallet balance before booking another ride.');
        Fail::unless(in_array($data['payment_method'], ['wallet', 'cash'], true), 'payment_method', 'Choose wallet or cash.');
        Fail::unless($data['payment_method'] !== 'cash' || config('rideme.booking.cash_allowed'), 'payment_method', 'Cash payment is not available.');

        $quote = $this->pricing->quote((int) $data['vehicle_category_id'], $data['pickup_lat'], $data['pickup_lng'], $data['dropoff_lat'], $data['dropoff_lng']);

        $ride = DB::transaction(function () use ($passenger, $data, $quote) {
            $ride = RideRequest::create([
                'passenger_id' => $passenger->id,
                'vehicle_category_id' => $data['vehicle_category_id'],
                'pickup_label' => $data['pickup_label'] ?? null, 'pickup_lat' => $data['pickup_lat'], 'pickup_lng' => $data['pickup_lng'],
                'dropoff_label' => $data['dropoff_label'] ?? null, 'dropoff_lat' => $data['dropoff_lat'], 'dropoff_lng' => $data['dropoff_lng'],
                'distance_km' => $quote['distance_km'], 'fare_estimate' => $quote['fare'], 'surge_multiplier' => $quote['surge_multiplier'],
                'payment_method' => $data['payment_method'],
                'payment_status' => $data['payment_method'] === 'wallet' ? 'paid' : 'due',
                'start_code' => str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT),
                'search_expires_at' => now()->addSeconds($quote['pricing']->search_seconds),
            ]);

            if ($data['payment_method'] === 'wallet') {
                $this->wallets->debit($passenger, $quote['fare'], 'ride_payment', $ride, 'On-demand ride');
            }

            return $ride;
        });

        $this->dispatchOffers($ride);

        return $ride->refresh();
    }

    /**
     * Offer a searching ride to the nearest free drivers who have not been offered it yet.
     *
     * @return int how many drivers were offered the ride
     */
    public function dispatchOffers(RideRequest $ride): int
    {
        if ($ride->status !== 'searching') {
            return 0;
        }

        $pricing = $this->pricing->pricingFor($ride->vehicle_category_id);
        [$latBox, $lngBox] = Geo::boxDegrees($ride->pickup_lat, $pricing->search_radius_km);

        // A driver whose offer was only withdrawn because someone else took the ride can be asked again.
        $alreadyOffered = $ride->offers()->where('status', '!=', 'taken')->pluck('driver_id');
        $busy = RideRequest::whereIn('status', RideRequest::ACTIVE_STATUSES)->pluck('driver_id')
            ->merge(Trip::where('status', 'in_progress')->pluck('driver_user_id'));

        $candidates = DriverPresence::available()
            ->with('user.driverProfile', 'vehicle')
            ->whereBetween('lat', [$ride->pickup_lat - $latBox, $ride->pickup_lat + $latBox])
            ->whereBetween('lng', [$ride->pickup_lng - $lngBox, $ride->pickup_lng + $lngBox])
            ->whereNotIn('user_id', $alreadyOffered->merge($busy)->push($ride->passenger_id)->unique()->all())
            ->get()
            ->filter(fn (DriverPresence $presence) => $presence->user->isActive()
                && $presence->user->driverProfile?->isApproved()
                && $presence->user->driverProfile->driver_type !== 'hired'
                && $presence->vehicle?->isApproved()
                && $presence->vehicle->vehicle_category_id === $ride->vehicle_category_id)
            ->map(fn (DriverPresence $presence) => [$presence, Geo::distanceKm($ride->pickup_lat, $ride->pickup_lng, $presence->lat, $presence->lng)])
            ->filter(fn (array $pair) => $pair[1] <= $pricing->search_radius_km)
            ->sortBy(fn (array $pair) => $pair[1])
            ->take((int) config('rideme.ride.offers_per_round'));

        foreach ($candidates as [$presence, $km]) {
            RideOffer::updateOrCreate(['ride_request_id' => $ride->id, 'driver_id' => $presence->user_id], [
                'status' => 'pending', 'distance_km' => round($km, 2), 'responded_at' => null,
                'expires_at' => now()->addSeconds($pricing->offer_seconds),
            ]);
            Notifier::send($presence->user, 'ride.offer', 'New ride request', sprintf('%.1f km away · pickup at %s', $km, $ride->pickup_label ?: 'a pinned location'), ['ride_id' => $ride->id]);
        }

        return $candidates->count();
    }

    // ---- Driver answers ------------------------------------------------

    public function accept(User $driver, RideOffer $offer): RideRequest
    {
        return DB::transaction(function () use ($driver, $offer) {
            $ride = RideRequest::whereKey($offer->ride_request_id)->lockForUpdate()->firstOrFail();
            $offer->refresh();

            Fail::unless($offer->driver_id === $driver->id, 'offer', 'This offer is not yours.');
            Fail::unless($ride->status === 'searching' && $offer->status === 'pending' && $offer->expires_at->isFuture(), 'offer', 'This ride is no longer available.');
            Fail::unless(! $this->currentRideOfDriver($driver), 'offer', 'Finish your current ride first.');

            $presence = DriverPresence::where('user_id', $driver->id)->first();
            Fail::unless($presence?->is_online && $presence->vehicle_id, 'offer', 'Go online to take rides.');

            return $this->assignDriver($ride, $driver, $presence->vehicle_id, $offer);
        });
    }

    public function decline(User $driver, RideOffer $offer): void
    {
        Fail::unless($offer->driver_id === $driver->id && $offer->status === 'pending', 'offer', 'This offer cannot be declined.');

        $offer->update(['status' => 'declined', 'responded_at' => now()]);
        $this->continueSearch($offer->ride);
    }

    /** An admin puts a chosen driver on a ride that is still looking. */
    public function assign(RideRequest $ride, User $driver, ?Admin $admin): RideRequest
    {
        return DB::transaction(function () use ($ride, $driver, $admin) {
            $ride = RideRequest::whereKey($ride->id)->lockForUpdate()->firstOrFail();
            Fail::unless($ride->status === 'searching', 'ride', 'Only a ride that is still looking for a driver can be assigned.');

            $presence = DriverPresence::with('vehicle')->where('user_id', $driver->id)->first();
            Fail::unless($presence?->is_online && $presence->vehicle?->isApproved() && $presence->vehicle->vehicle_category_id === $ride->vehicle_category_id, 'driver', 'That driver is not online with a matching vehicle.');
            Fail::unless(! $this->currentRideOfDriver($driver), 'driver', 'That driver already has a ride.');

            $offer = RideOffer::firstOrCreate(['ride_request_id' => $ride->id, 'driver_id' => $driver->id], ['distance_km' => 0, 'expires_at' => now()->addMinute()]);
            AuditLog::record($admin, 'ride.assigned', $ride, ['driver_id' => $driver->id]);

            return $this->assignDriver($ride, $driver, $presence->vehicle_id, $offer);
        });
    }

    private function assignDriver(RideRequest $ride, User $driver, int $vehicleId, RideOffer $offer): RideRequest
    {
        $ride->update(['driver_id' => $driver->id, 'vehicle_id' => $vehicleId, 'status' => 'accepted', 'accepted_at' => now()]);
        $offer->update(['status' => 'accepted', 'responded_at' => now()]);
        $ride->offers()->where('id', '!=', $offer->id)->where('status', 'pending')->update(['status' => 'taken']);

        $vehicle = Vehicle::find($vehicleId);
        Notifier::send($ride->passenger, 'ride.accepted', 'Your driver is on the way', "{$driver->name} · {$vehicle->model} {$vehicle->plate}", ['ride_id' => $ride->id]);

        return $ride->refresh();
    }

    // ---- The ride itself -----------------------------------------------

    public function arrive(User $driver, RideRequest $ride): RideRequest
    {
        $ride = $this->ownedBy($driver, $ride);
        Fail::unless($ride->status === 'accepted', 'ride', 'You can only arrive at the pickup after accepting the ride.');

        $ride->update(['status' => 'arrived', 'arrived_at' => now()]);
        Notifier::send($ride->passenger, 'ride.arrived', 'Your driver has arrived', 'Give your 4-digit code to start the ride.', ['ride_id' => $ride->id]);

        return $ride;
    }

    public function start(User $driver, RideRequest $ride, string $code): RideRequest
    {
        $ride = $this->ownedBy($driver, $ride);
        Fail::unless($ride->status === 'arrived', 'ride', 'Arrive at the pickup point first.');
        Fail::unless(hash_equals($ride->start_code, trim($code)), 'code', 'The start code is wrong.');

        $ride->update(['status' => 'in_progress', 'started_at' => now()]);

        return $ride;
    }

    /** Finish the ride: the driver is paid the agreed fare less commission. */
    public function complete(User $driver, RideRequest $ride): RideRequest
    {
        return DB::transaction(function () use ($driver, $ride) {
            $ride = RideRequest::whereKey($ride->id)->lockForUpdate()->firstOrFail();
            $ride = $this->ownedBy($driver, $ride);
            Fail::unless($ride->status === 'in_progress', 'ride', 'Only a ride in progress can be completed.');

            $fare = $ride->fare_estimate;
            $commission = $this->fares->commission('ondemand', $fare);

            if ($ride->payment_method === 'wallet') {
                $this->wallets->credit($driver, $fare - $commission, 'ride_earning', $ride, 'On-demand ride');
            } else {
                $this->wallets->debit($driver, $commission, 'commission_due', $ride, 'Commission on cash ride', true);
            }

            $ride->update(['status' => 'completed', 'completed_at' => now(), 'fare_final' => $fare, 'commission' => $commission, 'payment_status' => 'paid']);
            Notifier::send($ride->passenger, 'ride.completed', 'Ride completed', 'Thanks for riding with RideMe. Please rate your driver.', ['ride_id' => $ride->id]);

            return $ride;
        });
    }

    // ---- Cancelling ----------------------------------------------------

    /** The passenger cancels. Free while searching and shortly after a driver accepts; later a cancellation fee goes to the driver. */
    public function cancelByPassenger(User $passenger, RideRequest $ride): RideRequest
    {
        Fail::unless($ride->passenger_id === $passenger->id, 'ride', 'This is not your ride.');

        return DB::transaction(function () use ($ride) {
            $ride = RideRequest::whereKey($ride->id)->lockForUpdate()->firstOrFail();
            Fail::unless(in_array($ride->status, ['searching', 'accepted', 'arrived'], true), 'ride', 'This ride can no longer be cancelled. Ask your driver or contact support.');

            $fee = 0;
            $late = $ride->status === 'arrived'
                || ($ride->status === 'accepted' && $ride->accepted_at->diffInSeconds(now()) > config('rideme.ride.cancel_grace_seconds'));
            if ($late) {
                $fee = min($this->pricing->pricingFor($ride->vehicle_category_id)->cancellation_fee, $ride->fare_estimate);
            }

            $this->closeCancelled($ride, 'passenger', null, $fee);

            return $ride;
        });
    }

    /** The driver cancels after accepting: the passenger is not charged and the ride goes back to the nearest other drivers. */
    public function cancelByDriver(User $driver, RideRequest $ride, string $reason): RideRequest
    {
        return DB::transaction(function () use ($driver, $ride, $reason) {
            $ride = RideRequest::whereKey($ride->id)->lockForUpdate()->firstOrFail();
            $ride = $this->ownedBy($driver, $ride);
            Fail::unless(in_array($ride->status, ['accepted', 'arrived'], true), 'ride', 'This ride can no longer be cancelled.');

            $ride->offers()->where('driver_id', $driver->id)->update(['status' => 'cancelled', 'responded_at' => now()]);
            $driver->driverProfile?->increment('cancellations');
            $ride->update([
                'status' => 'searching', 'driver_id' => null, 'vehicle_id' => null, 'accepted_at' => null, 'arrived_at' => null,
                'cancel_reason' => $reason,
                'search_expires_at' => now()->addSeconds($this->pricing->pricingFor($ride->vehicle_category_id)->search_seconds),
            ]);
            Notifier::send($ride->passenger, 'ride.driver_cancelled', 'Your driver cancelled', 'We are finding you another driver.', ['ride_id' => $ride->id]);

            $this->dispatchOffers($ride);

            return $ride;
        });
    }

    /** Staff cancel a ride at any point before it starts, with a full refund. */
    public function cancelByAdmin(RideRequest $ride, ?Admin $admin, string $reason): RideRequest
    {
        return DB::transaction(function () use ($ride, $admin, $reason) {
            $ride = RideRequest::whereKey($ride->id)->lockForUpdate()->firstOrFail();
            Fail::unless($ride->isOpen(), 'ride', 'This ride is already finished.');

            $this->closeCancelled($ride, 'admin', $reason, 0);
            AuditLog::record($admin, 'ride.cancelled', $ride, ['reason' => $reason]);

            return $ride;
        });
    }

    private function closeCancelled(RideRequest $ride, string $by, ?string $reason, int $fee): void
    {
        $driver = $ride->driver;
        $refund = 0;

        if ($ride->payment_method === 'wallet') {
            $refund = $ride->fare_estimate - $fee;
            $this->wallets->credit($ride->passenger, $refund, 'ride_refund', $ride, 'Ride cancelled');
        } elseif ($fee > 0) {
            // Cash ride: the fee is taken from the passenger's wallet, which may go below zero until they add money.
            $this->wallets->debit($ride->passenger, $fee, 'cancellation_fee', $ride, 'Ride cancellation fee', true);
        }
        if ($fee > 0 && $driver) {
            $this->wallets->credit($driver, $fee, 'cancellation_fee', $ride, 'Passenger cancellation fee');
        }

        $ride->offers()->where('status', 'pending')->update(['status' => 'taken']);
        $ride->update([
            'status' => 'cancelled', 'cancelled_by' => $by, 'cancelled_at' => now(), 'cancel_reason' => $reason,
            'cancellation_fee' => $fee, 'refunded_amount' => $refund, 'payment_status' => $ride->payment_method === 'wallet' ? 'refunded' : ($fee > 0 ? 'paid' : 'due'),
        ]);

        if ($driver) {
            Notifier::send($driver, 'ride.cancelled', 'Ride cancelled', 'The passenger cancelled this ride.'.($fee ? ' You received the cancellation fee.' : ''), ['ride_id' => $ride->id]);
        }
        if ($by === 'admin') {
            Notifier::send($ride->passenger, 'ride.cancelled', 'Ride cancelled by RideMe', $reason ?? 'Your ride was cancelled and any payment refunded.', ['ride_id' => $ride->id]);
        }
    }

    // ---- Keeping the search moving -------------------------------------

    /** After offers lapse or are declined: offer to the next nearest drivers, or give up when the search time is over. */
    public function continueSearch(RideRequest $ride): void
    {
        $ride->refresh();
        if ($ride->status !== 'searching' || $ride->offers()->where('status', 'pending')->where('expires_at', '>', now())->exists()) {
            return;
        }

        if ($ride->search_expires_at->isPast() || $this->dispatchOffers($ride) === 0) {
            // Nothing left to offer: wait out the search time in case a driver comes online.
            if ($ride->search_expires_at->isPast()) {
                $this->giveUp($ride);
            }
        }
    }

    private function giveUp(RideRequest $ride): void
    {
        DB::transaction(function () use ($ride) {
            $ride = RideRequest::whereKey($ride->id)->lockForUpdate()->firstOrFail();
            if ($ride->status !== 'searching') {
                return;
            }

            if ($ride->payment_method === 'wallet') {
                $this->wallets->credit($ride->passenger, $ride->fare_estimate, 'ride_refund', $ride, 'No driver found');
            }
            $ride->update(['status' => 'no_driver', 'refunded_amount' => $ride->payment_method === 'wallet' ? $ride->fare_estimate : 0, 'payment_status' => $ride->payment_method === 'wallet' ? 'refunded' : 'due']);
            Notifier::send($ride->passenger, 'ride.no_driver', 'No driver found', 'No driver was free nearby. Please try again in a few minutes.', ['ride_id' => $ride->id]);
        });
    }

    /**
     * Scheduled every minute: lapse unanswered offers and keep every searching ride moving.
     *
     * @return array{offers_expired: int, rides_checked: int}
     */
    public function expireStale(): array
    {
        $expired = RideOffer::where('status', 'pending')->where('expires_at', '<=', now())->update(['status' => 'expired', 'responded_at' => now()]);

        $rides = RideRequest::where('status', 'searching')->get();
        $rides->each(fn (RideRequest $ride) => $this->continueSearch($ride));

        return ['offers_expired' => $expired, 'rides_checked' => $rides->count()];
    }

    // ---- Rating --------------------------------------------------------

    public function rate(User $by, RideRequest $ride, int $stars, ?string $comment): Rating
    {
        Fail::unless(in_array($by->id, [$ride->passenger_id, $ride->driver_id], true), 'ride', 'This is not your ride.');
        Fail::unless($ride->status === 'completed', 'ride', 'You can rate after the ride is completed.');
        Fail::unless(! $ride->ratings()->where('from_user_id', $by->id)->exists(), 'ride', 'You have already rated this ride.');

        $toId = $by->id === $ride->passenger_id ? $ride->driver_id : $ride->passenger_id;
        $rating = $ride->ratings()->create(['stars' => $stars, 'comment' => $comment, 'from_user_id' => $by->id, 'to_user_id' => $toId]);

        User::whereKey($toId)->update([
            'rating_avg' => round(Rating::where('to_user_id', $toId)->avg('stars'), 2),
            'rating_count' => Rating::where('to_user_id', $toId)->count(),
        ]);

        return $rating;
    }

    // ---- Lookups -------------------------------------------------------

    public function currentRideOfPassenger(User $passenger): ?RideRequest
    {
        return RideRequest::where('passenger_id', $passenger->id)->whereIn('status', ['searching', ...RideRequest::ACTIVE_STATUSES])->latest('id')->first();
    }

    public function currentRideOfDriver(User $driver): ?RideRequest
    {
        return RideRequest::where('driver_id', $driver->id)->whereIn('status', RideRequest::ACTIVE_STATUSES)->latest('id')->first();
    }

    private function ownedBy(User $driver, RideRequest $ride): RideRequest
    {
        Fail::unless($ride->driver_id === $driver->id, 'ride', 'This is not your ride.');

        return $ride;
    }
}
