<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\RentalBooking;
use App\Models\RentalListing;
use App\Services\RentalService;
use Illuminate\Http\Request;

class RentalBookingController extends Controller
{
    /** Rentals I asked for, or (as=owner) rentals of my vehicles. */
    public function index(Request $request)
    {
        $user = $request->user();
        $query = RentalBooking::with('listing.vehicle:id,model,plate', 'user:id,name,rating_avg');

        $request->input('as') === 'owner'
            ? $query->whereHas('listing', fn ($q) => $q->where('owner_user_id', $user->id))
            : $query->where('user_id', $user->id);

        return ['data' => $query->latest()->get()];
    }

    public function store(Request $request, RentalListing $rentalListing, RentalService $service)
    {
        $data = $request->validate([
            'mode' => ['required', 'in:with_driver,self_drive'],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['required', 'date', 'after:starts_at'],
        ]);

        return response()->json(['data' => $service->request($request->user(), $rentalListing, $data['mode'], $data['starts_at'], $data['ends_at'])], 201);
    }

    public function show(Request $request, RentalBooking $rentalBooking)
    {
        abort_unless($this->isRenter($request, $rentalBooking) || $this->isOwner($request, $rentalBooking), 403);
        $rentalBooking->load('listing.vehicle', 'handovers', 'damageClaim');

        // Phone numbers are shared once the owner has accepted.
        $shareContact = in_array($rentalBooking->status, ['accepted', 'active', 'returned'], true);

        return ['data' => $rentalBooking->toArray() + [
            'renter' => $rentalBooking->user->only($shareContact ? ['id', 'name', 'phone'] : ['id', 'name']),
            'owner' => $rentalBooking->listing->owner->only($shareContact ? ['id', 'name', 'phone'] : ['id', 'name']),
        ]];
    }

    public function accept(Request $request, RentalBooking $rentalBooking, RentalService $service)
    {
        abort_unless($this->isOwner($request, $rentalBooking), 403);

        return ['data' => $service->accept($rentalBooking)];
    }

    public function reject(Request $request, RentalBooking $rentalBooking, RentalService $service)
    {
        abort_unless($this->isOwner($request, $rentalBooking), 403);

        return ['data' => $service->reject($rentalBooking)];
    }

    public function cancel(Request $request, RentalBooking $rentalBooking, RentalService $service)
    {
        abort_unless($this->isRenter($request, $rentalBooking), 403);

        return ['data' => $service->cancel($rentalBooking)];
    }

    /** Owner records the vehicle's condition when giving it out. */
    public function handOver(Request $request, RentalBooking $rentalBooking, RentalService $service)
    {
        abort_unless($this->isOwner($request, $rentalBooking), 403);

        return ['data' => $service->handOver($rentalBooking, $request->user(), $this->condition($request, $rentalBooking))];
    }

    /** Owner records the vehicle's condition when it comes back. */
    public function takeBack(Request $request, RentalBooking $rentalBooking, RentalService $service)
    {
        abort_unless($this->isOwner($request, $rentalBooking), 403);

        return ['data' => $service->takeBack($rentalBooking, $request->user(), $this->condition($request, $rentalBooking))];
    }

    public function claim(Request $request, RentalBooking $rentalBooking, RentalService $service)
    {
        abort_unless($this->isOwner($request, $rentalBooking), 403);
        $data = $request->validate([
            'amount_claimed' => ['required', 'integer', 'min:1'],
            'description' => ['required', 'string', 'max:2000'],
            'photos' => ['nullable', 'array', 'max:10'],
            'photos.*' => ['image', 'max:5120'],
        ]);

        $photos = collect($request->file('photos', []))->map(fn ($f) => $f->store('rentals/'.$rentalBooking->id, 'local'))->all();

        return response()->json(['data' => $service->fileClaim($rentalBooking, $data['amount_claimed'], $data['description'], $photos)], 201);
    }

    /** Owner confirms there is no damage: the deposit goes back and the rent is paid out. */
    public function close(Request $request, RentalBooking $rentalBooking, RentalService $service)
    {
        abort_unless($this->isOwner($request, $rentalBooking), 403);

        return ['data' => $service->close($rentalBooking)];
    }

    private function condition(Request $request, RentalBooking $booking): array
    {
        $data = $request->validate([
            'odometer_km' => ['nullable', 'integer', 'min:0'],
            'fuel_percent' => ['nullable', 'integer', 'between:0,100'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'photos' => ['nullable', 'array', 'max:10'],
            'photos.*' => ['image', 'max:5120'],
        ]);
        unset($data['photos']);

        return $data + ['photos' => collect($request->file('photos', []))->map(fn ($f) => $f->store('rentals/'.$booking->id, 'local'))->all()];
    }

    private function isRenter(Request $request, RentalBooking $booking): bool
    {
        return $booking->user_id === $request->user()->id;
    }

    private function isOwner(Request $request, RentalBooking $booking): bool
    {
        return $booking->listing->owner_user_id === $request->user()->id;
    }
}
