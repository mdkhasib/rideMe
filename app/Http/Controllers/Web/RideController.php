<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Area;
use App\Models\Trip;
use App\Services\BookingService;
use App\Services\FareService;
use App\Services\SearchService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Finding and booking seats on cars, bikes and buses. */
class RideController extends Controller
{
    public function search(Request $request, SearchService $search): View
    {
        $results = null;

        if ($request->filled(['from_area_id', 'to_area_id'])) {
            $filters = $request->validate([
                'from_area_id' => ['required', 'integer', 'exists:areas,id'],
                'to_area_id' => ['required', 'integer', 'exists:areas,id', 'different:from_area_id'],
                'date' => ['required', 'date', 'after_or_equal:today'],
                'service_type' => ['nullable', Rule::in(['commute', 'bus', 'intercity'])],
                'max_fare' => ['nullable', 'numeric', 'min:1'],
            ]);
            if (! empty($filters['max_fare'])) {
                $filters['max_fare'] = (int) round($filters['max_fare'] * 100);
            }
            $results = $search->trips($request->user(), array_filter($filters));
        }

        return view('app.rides.search', [
            'areas' => Area::with('city:id,name')->orderBy('name')->get(),
            'results' => $results,
        ]);
    }

    public function trip(Request $request, Trip $trip, FareService $fares): View
    {
        $trip->load('routePlan.stops.pickupPoint', 'vehicle.category', 'driver.driverProfile');
        $plan = $trip->routePlan;

        $from = $plan->stops->firstWhere('id', (int) $request->query('from')) ?? $plan->stops->first();
        $to = $plan->stops->firstWhere('id', (int) $request->query('to')) ?? $plan->stops->last();
        if ($from->sequence >= $to->sequence) {
            [$from, $to] = [$plan->stops->first(), $plan->stops->last()];
        }

        $share = $fares->segmentFare($plan, $from, $to) / max(1, $plan->fare_per_seat);

        return view('app.rides.trip', [
            'trip' => $trip,
            'plan' => $plan,
            'from' => $from,
            'to' => $to,
            'fare' => $fares->segmentFare($plan, $from, $to),
            'taken' => $trip->bookingSeats()->pluck('seat_label')->all(),
            'planPrices' => collect(['weekly', 'monthly', 'yearly'])
                ->filter(fn (string $period) => $plan->priceFor($period))
                ->mapWithKeys(fn (string $period) => [$period => (int) round($plan->priceFor($period) * $share)])->all(),
        ]);
    }

    public function book(Request $request, Trip $trip, BookingService $bookings): RedirectResponse
    {
        $data = $request->validate([
            'from_stop_id' => ['required', 'integer'],
            'to_stop_id' => ['required', 'integer'],
            'seats' => ['nullable', 'integer', 'between:1,10'],
            'seat_labels' => ['nullable', 'array'],
            'seat_labels.*' => ['string', 'max:10'],
            'payment_method' => ['required', 'in:wallet,cash'],
            'luggage_kg' => ['nullable', 'integer', 'between:0,200'],
        ]);

        $labels = $data['seat_labels'] ?? [];
        $booking = $bookings->book(
            $request->user(), $trip, $data['from_stop_id'], $data['to_stop_id'],
            $labels ? count($labels) : (int) ($data['seats'] ?? 1), $labels, $data['payment_method'], (int) ($data['luggage_kg'] ?? 0),
        );

        return redirect()->route('app.bookings.show', $booking)->with('success', __('Your seat is booked.'));
    }
}
