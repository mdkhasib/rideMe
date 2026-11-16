<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Jobs\SendSms;
use App\Models\Booking;
use App\Models\Rating;
use App\Models\RentalBooking;
use App\Models\Report;
use App\Models\SosAlert;
use App\Models\User;
use Illuminate\Http\Request;

class SafetyController extends Controller
{
    /** Emergency button: logs the alert for the admin console and texts the emergency contact. */
    public function sos(Request $request)
    {
        $data = $request->validate([
            'trip_id' => ['nullable', 'exists:trips,id'],
            'lat' => ['nullable', 'numeric', 'between:-90,90'],
            'lng' => ['nullable', 'numeric', 'between:-180,180'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $user = $request->user();
        $alert = SosAlert::create($data + ['user_id' => $user->id]);

        if ($user->emergency_contact_phone) {
            $where = isset($data['lat']) ? " Location: https://maps.google.com/?q={$data['lat']},{$data['lng']}" : '';
            SendSms::dispatch($user->emergency_contact_phone, ($user->name ?: 'A RideME user')." pressed the emergency button on RideME.{$where}");
        }

        return response()->json(['data' => $alert], 201);
    }

    /** Public page behind a share link: where the trip is, without personal details of other passengers. */
    public function sharedTrip(string $token)
    {
        $booking = Booking::with('trip.routePlan:id,title', 'trip.driver:id,name', 'trip.vehicle:id,plate,model,colour', 'user:id,name')
            ->where('share_token', $token)->firstOrFail();
        $trip = $booking->trip;

        return ['data' => [
            'passenger' => $booking->user->name,
            'route' => $trip->routePlan->title,
            'status' => $trip->status,
            'booking_status' => $booking->status,
            'departure_at' => $trip->departure_at,
            'driver' => $trip->driver->name,
            'vehicle' => $trip->vehicle->only('plate', 'model', 'colour'),
            'location' => $trip->locations()->latest('recorded_at')->first(['lat', 'lng', 'recorded_at']),
        ]];
    }

    /** Passenger rates the driver, or the driver rates the passenger, after a finished ride. */
    public function rateBooking(Request $request, Booking $booking)
    {
        $user = $request->user();
        $driverId = $booking->trip->driver_user_id;
        abort_unless(in_array($user->id, [$booking->user_id, $driverId], true), 403);
        abort_unless($booking->status === 'completed', 422, __('You can rate after the ride is completed.'));

        return $this->rate($request, $booking, $user->id === $booking->user_id ? $driverId : $booking->user_id);
    }

    public function rateRental(Request $request, RentalBooking $rentalBooking)
    {
        $user = $request->user();
        $ownerId = $rentalBooking->listing->owner_user_id;
        abort_unless(in_array($user->id, [$rentalBooking->user_id, $ownerId], true), 403);
        abort_unless($rentalBooking->status === 'closed', 422, __('You can rate after the rental is closed.'));

        return $this->rate($request, $rentalBooking, $user->id === $rentalBooking->user_id ? $ownerId : $rentalBooking->user_id);
    }

    public function report(Request $request)
    {
        $data = $request->validate([
            'subject' => ['required', 'in:booking,rental_booking,user'],
            'subject_id' => ['required', 'integer'],
            'reason' => ['required', 'string', 'max:150'],
            'details' => ['nullable', 'string', 'max:2000'],
        ]);

        $subject = match ($data['subject']) {
            'booking' => Booking::find($data['subject_id']),
            'rental_booking' => RentalBooking::find($data['subject_id']),
            'user' => User::find($data['subject_id']),
        };
        abort_unless((bool) $subject, 422, __('That item does not exist.'));

        $report = Report::create([
            'user_id' => $request->user()->id, 'subject_type' => $subject->getMorphClass(), 'subject_id' => $subject->getKey(),
            'reason' => $data['reason'], 'details' => $data['details'] ?? null,
        ]);

        return response()->json(['data' => $report], 201);
    }

    private function rate(Request $request, Booking|RentalBooking $subject, int $toUserId)
    {
        $data = $request->validate(['stars' => ['required', 'integer', 'between:1,5'], 'comment' => ['nullable', 'string', 'max:1000']]);

        $exists = $subject->ratings()->where('from_user_id', $request->user()->id)->exists();
        abort_if($exists, 422, __('You have already rated this.'));

        $rating = $subject->ratings()->create($data + ['from_user_id' => $request->user()->id, 'to_user_id' => $toUserId]);

        $to = User::find($toUserId);
        $to->rating_avg = round(Rating::where('to_user_id', $toUserId)->avg('stars'), 2);
        $to->rating_count = Rating::where('to_user_id', $toUserId)->count();
        $to->save();

        return response()->json(['data' => $rating], 201);
    }
}
