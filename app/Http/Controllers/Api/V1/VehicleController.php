<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\RoutePlan;
use App\Models\Vehicle;
use App\Models\VehicleCategory;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class VehicleController extends Controller
{
    public function index(Request $request)
    {
        return ['data' => $request->user()->vehicles()->with('category:id,slug,name', 'vehicleClass:id,slug,name', 'documents')->latest()->get()];
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'vehicle_category_id' => ['required', 'exists:vehicle_categories,id'],
            'vehicle_class_id' => ['nullable', Rule::exists('vehicle_classes', 'id')->where('vehicle_category_id', $request->input('vehicle_category_id'))],
            'plate' => ['nullable', 'string', 'max:40', 'unique:vehicles,plate'],
            'model' => ['required', 'string', 'max:100'],
            'colour' => ['nullable', 'string', 'max:40'],
            'seats' => ['nullable', 'integer', 'min:1', 'max:60'],
            'for_fleet' => ['nullable', 'boolean'],
        ]);

        $user = $request->user();
        $category = VehicleCategory::find($data['vehicle_category_id']);

        abort_if($category->requires_licence && empty($data['plate']), 422, __('A registration plate is required for this vehicle.'));

        $fleetId = null;
        if ($request->boolean('for_fleet')) {
            abort_unless($user->hasRole('fleet_owner') && $user->fleet, 403, __('Only verified fleet owners can add fleet vehicles.'));
            $fleetId = $user->fleet->id;
        }

        $seats = $category->carries_passengers ? ($data['seats'] ?? $category->default_seats) : 0;

        $vehicle = Vehicle::create([
            'owner_user_id' => $user->id,
            'fleet_id' => $fleetId,
            'vehicle_category_id' => $category->id,
            'vehicle_class_id' => $data['vehicle_class_id'] ?? null,
            'plate' => $data['plate'] ?? null,
            'model' => $data['model'],
            'colour' => $data['colour'] ?? null,
            'seats' => $seats,
            'seat_labels' => $category->seat_selection ? Vehicle::generateSeatLabels($seats) : null,
        ]);

        return response()->json(['data' => $vehicle], 201);
    }

    public function show(Request $request, Vehicle $vehicle)
    {
        abort_unless($vehicle->isOwnedBy($request->user()), 403);

        return ['data' => $vehicle->load('category', 'vehicleClass', 'documents')];
    }

    public function destroy(Request $request, Vehicle $vehicle)
    {
        abort_unless($vehicle->isOwnedBy($request->user()), 403);
        abort_if(
            $vehicle->rentalListing()->exists() || RoutePlan::where('vehicle_id', $vehicle->id)->exists(),
            422, __('This vehicle is in use on a route or rental listing.'),
        );

        $vehicle->documents()->delete();
        $vehicle->delete();

        return response()->noContent();
    }
}
