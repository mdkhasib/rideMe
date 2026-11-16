<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\City;
use App\Models\FareRule;
use App\Models\PickupPoint;
use App\Models\VehicleCategory;
use Illuminate\Http\Request;

class ReferenceController extends Controller
{
    public function cities()
    {
        return ['data' => City::with('areas:id,city_id,name')->where('is_active', true)->orderBy('name')->get(['id', 'name'])];
    }

    public function pickupPoints(Request $request)
    {
        $points = PickupPoint::with('area:id,city_id,name')->where('is_active', true)
            ->when($request->integer('area_id'), fn ($q, $id) => $q->where('area_id', $id))
            ->when($request->integer('city_id'), fn ($q, $id) => $q->whereHas('area', fn ($a) => $a->where('city_id', $id)))
            ->orderBy('name')->get();

        return ['data' => $points];
    }

    public function vehicleCategories()
    {
        return ['data' => VehicleCategory::with('classes:id,vehicle_category_id,slug,name')->get()];
    }

    /** The limits in force today, so the app can show the allowed fare range. */
    public function fareRules()
    {
        $rules = FareRule::with('category:id,slug,name', 'vehicleClass:id,slug,name')
            ->whereDate('effective_from', '<=', today())->orderByDesc('effective_from')->orderByDesc('id')->get()
            ->unique(fn ($r) => implode('|', [$r->vehicle_category_id, $r->vehicle_class_id, $r->service_type, $r->driver_type]))
            ->values();

        return ['data' => $rules];
    }
}
