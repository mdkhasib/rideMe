<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\RentalListing;
use App\Services\FareService;
use App\Services\RentalService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class RentalListingController extends Controller
{
    public function index(Request $request)
    {
        return ['data' => RentalListing::with('vehicle.category:id,slug,name')->where('owner_user_id', $request->user()->id)->latest()->get()];
    }

    public function show(RentalListing $rentalListing)
    {
        return ['data' => $rentalListing->load('vehicle.category:id,slug,name', 'owner:id,name,rating_avg,rating_count', 'city:id,name')];
    }

    public function store(Request $request, RentalService $service)
    {
        $data = $request->validate([
            'vehicle_id' => ['required', 'integer'],
            'city_id' => ['required', 'exists:cities,id'],
            'mode' => ['required', Rule::in(['with_driver', 'self_drive', 'both'])],
            'price_per_hour' => ['required', 'integer', 'min:1'],
            'price_per_day' => ['required', 'integer', 'min:1'],
            'deposit' => ['nullable', 'integer', 'min:0'],
            'pickup_address' => ['required', 'string', 'max:255'],
            'rules' => ['nullable', 'string', 'max:2000'],
        ]);

        return response()->json(['data' => $service->createListing($request->user(), $data)], 201);
    }

    public function update(Request $request, RentalListing $rentalListing, FareService $fares)
    {
        abort_unless($rentalListing->owner_user_id === $request->user()->id, 403);

        $data = $request->validate([
            'status' => ['sometimes', Rule::in(['active', 'paused'])],
            'price_per_hour' => ['sometimes', 'integer', 'min:1'],
            'price_per_day' => ['sometimes', 'integer', 'min:1'],
            'deposit' => ['sometimes', 'integer', 'min:0'],
            'pickup_address' => ['sometimes', 'string', 'max:255'],
            'rules' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ]);

        $fares->assertRentalPrices(
            $rentalListing->vehicle,
            (int) ($data['price_per_hour'] ?? $rentalListing->price_per_hour),
            (int) ($data['price_per_day'] ?? $rentalListing->price_per_day),
        );
        $rentalListing->update($data);

        return ['data' => $rentalListing];
    }
}
