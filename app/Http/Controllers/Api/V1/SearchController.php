<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\RentalListing;
use App\Services\RentalService;
use App\Services\SearchService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class SearchController extends Controller
{
    /** Seats on cars, bikes and buses, inside a city or between cities. */
    public function trips(Request $request, SearchService $search)
    {
        $filters = $request->validate([
            'date' => ['required', 'date', 'after_or_equal:today'],
            'from_area_id' => ['required_without:from_city_id', 'integer'],
            'from_city_id' => ['required_without:from_area_id', 'integer'],
            'to_area_id' => ['required_without:to_city_id', 'integer'],
            'to_city_id' => ['required_without:to_area_id', 'integer'],
            'service_type' => ['nullable', Rule::in(['commute', 'bus', 'intercity'])],
            'arrive_by' => ['nullable', 'date_format:H:i'],
            'max_fare' => ['nullable', 'integer', 'min:1'],
        ]);

        return ['data' => $search->trips($request->user(), $filters)];
    }

    /** Vehicles to rent in a city, free for the wanted period. */
    public function rentals(Request $request, RentalService $rentals)
    {
        $filters = $request->validate([
            'city_id' => ['required', 'integer'],
            'category' => ['nullable', 'string'],
            'mode' => ['nullable', Rule::in(['with_driver', 'self_drive'])],
            'starts_at' => ['nullable', 'date', 'after:now'],
            'ends_at' => ['nullable', 'required_with:starts_at', 'date', 'after:starts_at'],
        ]);

        $start = isset($filters['starts_at']) ? Carbon::parse($filters['starts_at']) : null;
        $end = isset($filters['ends_at']) ? Carbon::parse($filters['ends_at']) : null;

        $listings = RentalListing::with('vehicle.category:id,slug,name', 'owner:id,name,rating_avg')
            ->where('status', 'active')->where('city_id', $filters['city_id'])
            ->when($filters['category'] ?? null, fn ($q, $slug) => $q->whereHas('vehicle.category', fn ($c) => $c->where('slug', $slug)))
            ->when($filters['mode'] ?? null, fn ($q, $mode) => $q->whereIn('mode', [$mode, 'both']))
            ->get()
            ->filter(fn (RentalListing $l) => ! $start || $rentals->isFree($l, $start, $end))
            ->map(fn (RentalListing $l) => $l->toArray() + ['quote' => $start ? $rentals->quote($l, $start, $end) : null])
            ->values();

        return ['data' => $listings];
    }
}
