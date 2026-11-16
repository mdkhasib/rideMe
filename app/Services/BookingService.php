<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\BookingSeat;
use App\Models\Subscription;
use App\Models\Trip;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class BookingService
{
    public function __construct(private FareService $fares, private WalletService $wallets) {}

    public function book(
        User $user, Trip $trip, int $fromStopId, int $toStopId, int $seats = 1, array $seatLabels = [],
        string $method = 'wallet', int $luggageKg = 0, ?Subscription $subscription = null,
    ): Booking {
        return DB::transaction(function () use ($user, $trip, $fromStopId, $toStopId, $seats, $seatLabels, $method, $luggageKg, $subscription) {
            // Lock the trip so two people cannot take the last seat.
            $trip = Trip::whereKey($trip->id)->lockForUpdate()->firstOrFail();
            $plan = $trip->routePlan()->with('stops', 'vehicle.category')->first();

            Fail::unless($trip->isOpenForBooking(), 'trip', 'This trip is not open for booking.');
            Fail::unless($plan->driver_user_id !== $user->id && $plan->owner_user_id !== $user->id, 'trip', 'You cannot book your own trip.');
            Fail::unless(! $plan->women_only || $user->gender === 'female', 'trip', 'This route is for women only.');

            $from = $plan->stops->firstWhere('id', $fromStopId);
            $to = $plan->stops->firstWhere('id', $toStopId);
            Fail::unless($from && $to && $from->sequence < $to->sequence, 'from_stop_id', 'Choose a pickup stop that comes before the drop stop.');

            $already = Booking::where('trip_id', $trip->id)->where('user_id', $user->id)->whereIn('status', ['confirmed', 'boarded'])->exists();
            Fail::unless(! $already, 'trip', 'You already have a booking on this trip.');
            Fail::unless($seats >= 1 && $seats <= $trip->seatsLeft(), 'seats', 'Not enough seats left.');

            $labels = [];
            if ($plan->vehicle->category->seat_selection) {
                $all = $plan->vehicle->seat_labels ?? [];
                $taken = BookingSeat::where('trip_id', $trip->id)->pluck('seat_label')->all();
                $labels = $seatLabels ? array_values(array_unique($seatLabels)) : array_slice(array_values(array_diff($all, $taken)), 0, $seats);
                Fail::unless(count($labels) === $seats, 'seat_labels', 'Choose one seat for each passenger.');
                Fail::unless(! array_diff($labels, $all), 'seat_labels', 'That seat does not exist on this vehicle.');
                Fail::unless(! array_intersect($labels, $taken), 'seat_labels', 'One of those seats is already taken.');
            }

            if ($subscription) {
                $fare = $subscription->per_trip_value;
                $method = 'subscription';
            } else {
                Fail::unless(in_array($method, ['wallet', 'cash'], true), 'payment_method', 'Choose wallet or cash.');
                Fail::unless($method !== 'cash' || config('rideme.booking.cash_allowed'), 'payment_method', 'Cash payment is not available.');
                $extraKg = max(0, $luggageKg - $plan->luggage_kg_included);
                $fare = $this->fares->segmentFare($plan, $from, $to) * $seats + $extraKg * $plan->extra_luggage_fee_per_kg;
            }

            $booking = Booking::create([
                'trip_id' => $trip->id,
                'user_id' => $user->id,
                'subscription_id' => $subscription?->id,
                'from_stop_id' => $from->id,
                'to_stop_id' => $to->id,
                'seats' => $seats,
                'luggage_kg' => $luggageKg,
                'fare_total' => $fare,
                'commission' => $this->fares->commission($plan->service_type, $fare),
                'status' => 'confirmed',
                'payment_method' => $method,
                'payment_status' => $method === 'cash' ? 'due' : 'paid',
                'boarding_code' => str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT),
                'ticket_code' => (string) Str::uuid(),
            ]);

            try {
                foreach ($labels as $label) {
                    BookingSeat::create(['trip_id' => $trip->id, 'booking_id' => $booking->id, 'seat_label' => $label]);
                }
            } catch (UniqueConstraintViolationException) {
                Fail::with('seat_labels', 'One of those seats is already taken.');
            }

            $trip->seats_booked += $seats;
            if ($trip->status === 'scheduled' && $trip->seats_booked >= max(1, $plan->min_seats_to_confirm)) {
                $trip->status = 'confirmed';
            }
            $trip->save();

            if ($method === 'wallet') {
                $this->wallets->debit($user, $fare, 'booking_payment', $booking, 'Seat booking');
            }

            Notifier::send($user, 'booking.confirmed', 'Booking confirmed', "Your seat on {$plan->title} is booked.", ['booking_id' => $booking->id]);

            return $booking;
        });
    }

    /** Passenger cancels; the refund depends on how long before departure. */
    public function cancelByPassenger(Booking $booking): Booking
    {
        $trip = $booking->trip;
        Fail::unless($booking->status === 'confirmed' && $trip->isOpenForBooking(), 'booking', 'This booking can no longer be cancelled.');
        Fail::unless(! $booking->subscription_id, 'booking', 'Skip this day from your subscription instead.');

        $percent = $this->refundPercent($trip->routePlan->service_type, now()->diffInMinutes($trip->departure_at, false) / 60);
        $refund = $booking->payment_status === 'paid' ? (int) floor($booking->fare_total * $percent / 100) : 0;

        return $this->release($booking, 'passenger', $refund);
    }

    public function refundPercent(string $service, float $hoursBefore): int
    {
        foreach (config("rideme.cancellation.$service", [[0, 100]]) as [$hours, $percent]) {
            if ($hoursBefore >= $hours) {
                return $percent;
            }
        }

        return 0;
    }

    /** Cancel a booking, free its seats and pay back the given amount. */
    public function release(Booking $booking, string $by, int $refund): Booking
    {
        return DB::transaction(function () use ($booking, $by, $refund) {
            $trip = Trip::whereKey($booking->trip_id)->lockForUpdate()->first();
            $booking->refresh();
            if ($booking->status !== 'confirmed') {
                return $booking;
            }

            $booking->update([
                'status' => 'cancelled',
                'cancelled_by' => $by,
                'cancelled_at' => now(),
                'refunded_amount' => $refund,
                'payment_status' => $refund > 0 ? 'refunded' : $booking->payment_status,
            ]);
            $booking->seatsTaken()->delete();
            $trip->update(['seats_booked' => max(0, $trip->seats_booked - $booking->seats)]);

            $this->wallets->credit($booking->user, $refund, 'booking_refund', $booking, 'Booking refund');

            return $booking;
        });
    }
}
