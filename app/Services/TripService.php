<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\DriverProfile;
use App\Models\RouteStop;
use App\Models\Trip;
use App\Models\TripStopArrival;
use Illuminate\Support\Facades\DB;

class TripService
{
    public function __construct(private BookingService $bookings, private WalletService $wallets) {}

    public function start(Trip $trip): Trip
    {
        Fail::unless($trip->status === 'confirmed', 'trip', 'Only a confirmed trip can be started.');
        Fail::unless(now()->gte($trip->departure_at->copy()->subMinutes(60)), 'trip', 'It is too early to start this trip.');

        $trip->update(['status' => 'in_progress', 'started_at' => now()]);
        foreach ($trip->bookings()->where('status', 'confirmed')->with('user')->get() as $booking) {
            Notifier::send($booking->user, 'trip.started', 'Your ride has started', 'The driver is on the way to the pickup points.', ['trip_id' => $trip->id]);
        }

        return $trip;
    }

    public function arriveAtStop(Trip $trip, RouteStop $stop): TripStopArrival
    {
        Fail::unless($trip->status === 'in_progress', 'trip', 'Start the trip first.');
        Fail::unless($stop->route_plan_id === $trip->route_plan_id, 'stop', 'That stop is not on this route.');

        return TripStopArrival::firstOrCreate(['trip_id' => $trip->id, 'route_stop_id' => $stop->id], ['arrived_at' => now()]);
    }

    /** The passenger proves who they are with the 4-digit boarding code or the QR ticket code. */
    public function board(Trip $trip, Booking $booking, string $code): Booking
    {
        Fail::unless($trip->status === 'in_progress', 'trip', 'Start the trip first.');
        Fail::unless($booking->trip_id === $trip->id && $booking->status === 'confirmed', 'booking', 'This booking cannot be boarded.');
        Fail::unless(hash_equals($booking->boarding_code, $code) || hash_equals($booking->ticket_code, $code), 'code', 'The boarding code is wrong.');

        $booking->update(['status' => 'boarded', 'boarded_at' => now()]);

        return $booking;
    }

    /** Allowed only after waiting the set minutes at the passenger's stop. The fare is still due. */
    public function markNoShow(Trip $trip, Booking $booking): Booking
    {
        Fail::unless($booking->trip_id === $trip->id && $booking->status === 'confirmed', 'booking', 'This booking cannot be marked as a no-show.');

        $arrival = TripStopArrival::where('trip_id', $trip->id)->where('route_stop_id', $booking->from_stop_id)->first();
        Fail::unless((bool) $arrival, 'booking', 'Mark your arrival at the pickup point first.');

        $wait = (int) config('rideme.booking.pickup_wait_minutes');
        Fail::unless(now()->gte($arrival->arrived_at->copy()->addMinutes($wait)), 'booking', "Wait {$wait} minutes at the pickup point first.");

        $booking->update(['status' => 'no_show']);

        return $booking;
    }

    /** Finish the trip, pay the owner, charge commission and update the driver's punctuality. */
    public function complete(Trip $trip): Trip
    {
        return DB::transaction(function () use ($trip) {
            $trip = Trip::whereKey($trip->id)->lockForUpdate()->first();
            Fail::unless($trip->status === 'in_progress', 'trip', 'Only a trip in progress can be completed.');

            $plan = $trip->routePlan()->with('stops', 'owner')->first();

            foreach ($trip->bookings()->whereIn('status', ['boarded', 'confirmed', 'no_show'])->get() as $booking) {
                $status = $booking->status === 'boarded' ? 'completed' : 'no_show';

                if ($booking->payment_status === 'paid') {
                    $this->wallets->credit($plan->owner, $booking->fare_total - $booking->commission, 'trip_earning', $booking, 'Trip earning');
                } elseif ($status === 'completed') {
                    // Cash was paid to the driver, so the platform's share is owed from the wallet.
                    $this->wallets->debit($plan->owner, $booking->commission, 'commission_due', $booking, 'Commission on cash fare', true);
                    $booking->payment_status = 'paid';
                }

                $booking->status = $status;
                $booking->save();
            }

            $deadline = $trip->departure_at->copy()->addMinutes($plan->stops->last()->offset_minutes + $plan->arrival_window_minutes);
            $onTime = now()->lte($deadline);
            $trip->update(['status' => 'completed', 'completed_at' => now(), 'arrived_on_time' => $onTime]);

            if ($profile = DriverProfile::where('user_id', $trip->driver_user_id)->lockForUpdate()->first()) {
                $profile->trips_completed++;
                $profile->trips_on_time += $onTime ? 1 : 0;
                $profile->punctuality_score = round($profile->trips_on_time / $profile->trips_completed * 100, 2);
                $profile->save();
            }

            return $trip;
        });
    }

    /** Cancel a trip before it starts and refund every passenger in full. */
    public function cancel(Trip $trip, string $by, ?string $reason = null): Trip
    {
        return DB::transaction(function () use ($trip, $by, $reason) {
            $trip = Trip::whereKey($trip->id)->lockForUpdate()->first();
            Fail::unless(in_array($trip->status, ['scheduled', 'confirmed'], true), 'trip', 'This trip can no longer be cancelled.');

            foreach ($trip->bookings()->where('status', 'confirmed')->with('user')->get() as $booking) {
                $this->bookings->release($booking, $by, $booking->payment_status === 'paid' ? $booking->fare_total : 0);
                Notifier::send($booking->user, 'trip.cancelled', 'Trip cancelled', 'Your trip was cancelled and any payment was refunded.', ['trip_id' => $trip->id]);
            }

            $trip->update(['status' => 'cancelled', 'cancel_reason' => $reason, 'seats_booked' => 0]);

            if ($by === 'driver') {
                DriverProfile::where('user_id', $trip->driver_user_id)->increment('cancellations');
            }

            return $trip;
        });
    }

    /**
     * Minimum-seat rule: shortly before departure, cancel trips that did not reach their minimum.
     * Also closes trips whose time passed without ever being confirmed.
     *
     * @return array{cancelled:int}
     */
    public function enforceMinimumSeats(): array
    {
        $cutoff = now()->addHours((int) config('rideme.trips.confirm_cutoff_hours'));
        $cancelled = 0;

        $trips = Trip::with('routePlan')->where('status', 'scheduled')->where('departure_at', '<=', $cutoff)->get();
        foreach ($trips as $trip) {
            if ($trip->departure_at->isPast() || $trip->routePlan->min_seats_to_confirm > 1) {
                $this->cancel($trip, 'system', 'Not enough seats were booked.');
                $cancelled++;
            }
        }

        return ['cancelled' => $cancelled];
    }
}
