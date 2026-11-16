<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Trip;
use App\Models\User;
use App\Support\PhoneNumber;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** The owner's view of the business: vehicles, hired drivers, live trips and earnings. */
class FleetController extends Controller
{
    public function show(Request $request)
    {
        $fleet = $request->user()->fleet()->withCount('vehicles', 'routePlans')->firstOrFail();

        return ['data' => $fleet->load('drivers.user:id,name,phone,rating_avg')];
    }

    /** Add a verified driver to the fleet by phone number. */
    public function addDriver(Request $request)
    {
        $phone = PhoneNumber::normalize($request->input('phone'));
        abort_unless((bool) $phone, 422, __('Enter a valid Bangladeshi mobile number.'));

        $driver = User::where('phone', $phone)->first();
        abort_unless($driver && $driver->hasAnyRole(['hired_driver', 'driver']), 422, __('No verified driver has this phone number.'));

        $member = $request->user()->fleet->drivers()->updateOrCreate(['user_id' => $driver->id], ['status' => 'active']);

        return response()->json(['data' => $member->load('user:id,name,phone')], 201);
    }

    public function removeDriver(Request $request, User $driver)
    {
        $request->user()->fleet->drivers()->where('user_id', $driver->id)->update(['status' => 'removed']);

        return response()->noContent();
    }

    /** Today's trips for the fleet with seat counts, status and the last known position of running trips. */
    public function operations(Request $request)
    {
        $fleet = $request->user()->fleet;
        $date = $request->date('date') ?? today();

        $trips = Trip::with('routePlan:id,title,service_type,fleet_id', 'driver:id,name,phone', 'vehicle:id,plate,model')
            ->whereHas('routePlan', fn ($q) => $q->where('fleet_id', $fleet->id))
            ->whereDate('date', $date)->orderBy('departure_at')->get()
            ->map(fn (Trip $trip) => [
                'trip_id' => $trip->id,
                'route' => $trip->routePlan->title,
                'service_type' => $trip->routePlan->service_type,
                'driver' => $trip->driver->only('id', 'name', 'phone'),
                'vehicle' => $trip->vehicle->only('id', 'plate', 'model'),
                'departure_at' => $trip->departure_at,
                'status' => $trip->status,
                'seats_booked' => $trip->seats_booked,
                'seats_total' => $trip->seats_total,
                'arrived_on_time' => $trip->arrived_on_time,
                'last_location' => $trip->status === 'in_progress' ? $trip->locations()->latest('recorded_at')->first(['lat', 'lng', 'recorded_at']) : null,
            ]);

        return ['data' => $trips];
    }

    /** What the fleet earned from finished trips, per vehicle and per driver. */
    public function earnings(Request $request)
    {
        $fleet = $request->user()->fleet;
        $from = $request->date('from') ?? today()->subDays(30);
        $to = $request->date('to') ?? today();

        $rows = Booking::query()
            ->join('trips', 'trips.id', '=', 'bookings.trip_id')
            ->join('route_plans', 'route_plans.id', '=', 'trips.route_plan_id')
            ->where('route_plans.fleet_id', $fleet->id)
            ->where('trips.status', 'completed')
            ->whereIn('bookings.status', ['completed', 'no_show'])
            ->where('bookings.payment_status', 'paid')
            ->whereDate('trips.date', '>=', $from)->whereDate('trips.date', '<=', $to)
            ->get(['trips.vehicle_id', 'trips.driver_user_id', DB::raw('bookings.fare_total - bookings.commission as net'), 'bookings.commission', 'bookings.fare_total']);

        return ['data' => [
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'fares' => (int) $rows->sum('fare_total'),
            'commission' => (int) $rows->sum('commission'),
            'net' => (int) $rows->sum('net'),
            'by_vehicle' => $rows->groupBy('vehicle_id')->map(fn ($g) => (int) $g->sum('net')),
            'by_driver' => $rows->groupBy('driver_user_id')->map(fn ($g) => (int) $g->sum('net')),
        ]];
    }
}
