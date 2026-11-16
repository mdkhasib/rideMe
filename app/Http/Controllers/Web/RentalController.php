<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\City;
use App\Models\Rating;
use App\Models\RentalBooking;
use App\Models\RentalListing;
use App\Models\User;
use App\Services\RentalService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Renting cars, bikes and cycles — both the renter's side and the owner's side. */
class RentalController extends Controller
{
    public function search(Request $request, RentalService $rentals): View
    {
        $filters = $request->validate([
            'city_id' => ['nullable', 'integer'],
            'category' => ['nullable', 'string'],
            'mode' => ['nullable', Rule::in(['with_driver', 'self_drive'])],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after:starts_at'],
        ]);

        $start = ! empty($filters['starts_at']) && ! empty($filters['ends_at']) ? Carbon::parse($filters['starts_at']) : null;
        $end = $start ? Carbon::parse($filters['ends_at']) : null;

        $listings = RentalListing::with('vehicle.category', 'owner:id,name,rating_avg,rating_count', 'city:id,name')
            ->where('status', 'active')
            ->when($filters['city_id'] ?? null, fn ($q, $id) => $q->where('city_id', $id))
            ->when($filters['category'] ?? null, fn ($q, $slug) => $q->whereHas('vehicle.category', fn ($c) => $c->where('slug', $slug)))
            ->when($filters['mode'] ?? null, fn ($q, $mode) => $q->whereIn('mode', [$mode, 'both']))
            ->get()
            ->filter(fn (RentalListing $listing) => ! $start || $rentals->isFree($listing, $start, $end))
            ->each(fn (RentalListing $listing) => $listing->quote = $start ? $rentals->quote($listing, $start, $end) : null)
            ->values();

        return view('app.rentals.search', ['listings' => $listings, 'cities' => City::orderBy('name')->get()]);
    }

    public function show(RentalListing $rentalListing): View
    {
        return view('app.rentals.show', [
            'listing' => $rentalListing->load('vehicle.category', 'owner:id,name,rating_avg,rating_count', 'city:id,name'),
        ]);
    }

    public function request(Request $request, RentalListing $rentalListing, RentalService $rentals): RedirectResponse
    {
        $data = $request->validate([
            'mode' => ['required', 'in:with_driver,self_drive'],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['required', 'date', 'after:starts_at'],
        ]);

        $rentals->request($request->user(), $rentalListing, $data['mode'], $data['starts_at'], $data['ends_at']);

        return redirect()->route('app.rentals.mine')->with('success', __('Request sent. The rent and deposit are held until the owner answers.'));
    }

    public function mine(Request $request): View
    {
        return view('app.rentals.mine', [
            'title' => 'My rentals',
            'asOwner' => false,
            'bookings' => RentalBooking::with('listing.vehicle.category', 'listing.owner:id,name,phone', 'user:id,name,phone', 'damageClaim', 'ratings')
                ->where('user_id', $request->user()->id)->latest()->get(),
        ]);
    }

    public function requests(Request $request): View
    {
        return view('app.rentals.mine', [
            'title' => 'Rental requests',
            'asOwner' => true,
            'bookings' => RentalBooking::with('listing.vehicle.category', 'listing.owner:id,name,phone', 'user:id,name,phone', 'damageClaim', 'ratings')
                ->whereHas('listing', fn ($q) => $q->where('owner_user_id', $request->user()->id))->latest()->get(),
        ]);
    }

    /** Every button on a rental: renter may cancel or rate; owner may accept, reject, hand over, take back, claim, close or rate. */
    public function act(Request $request, RentalBooking $rentalBooking, string $action, RentalService $rentals): RedirectResponse
    {
        $user = $request->user();
        $isRenter = $rentalBooking->user_id === $user->id;
        $isOwner = $rentalBooking->listing->owner_user_id === $user->id;

        $allowed = ['cancel' => $isRenter, 'rate' => $isRenter || $isOwner];
        abort_unless($allowed[$action] ?? $isOwner, 403);

        $condition = fn (): array => $request->validate([
            'odometer_km' => ['nullable', 'integer', 'min:0'],
            'fuel_percent' => ['nullable', 'integer', 'between:0,100'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]) + ['photos' => collect($request->file('photos', []))->map(fn ($file) => $file->store('rentals/'.$rentalBooking->id, 'local'))->all()];

        $message = match ($action) {
            'cancel' => [$rentals->cancel($rentalBooking), __('Rental cancelled.')][1],
            'accept' => [$rentals->accept($rentalBooking), __('Request accepted.')][1],
            'reject' => [$rentals->reject($rentalBooking), __('Request declined and refunded.')][1],
            'hand-over' => [$rentals->handOver($rentalBooking, $user, $condition()), __('Vehicle handed over.')][1],
            'take-back' => [$rentals->takeBack($rentalBooking, $user, $condition()), __('Vehicle returned.')][1],
            'close' => [$rentals->close($rentalBooking), __('Rental settled. The deposit was released.')][1],
            'claim' => $this->claim($request, $rentalBooking, $rentals),
            'rate' => $this->rate($request, $rentalBooking, $isRenter),
            default => abort(404),
        };

        return back()->with('success', $message);
    }

    public function listings(Request $request): View
    {
        $user = $request->user();

        return view('app.rentals.listings', [
            'listings' => RentalListing::with('vehicle.category', 'city:id,name')->where('owner_user_id', $user->id)->latest()->get(),
            'vehicles' => $user->vehicles()->with('category')->where('status', 'approved')->whereNull('fleet_id')->doesntHave('rentalListing')->get(),
            'cities' => City::orderBy('name')->get(),
        ]);
    }

    public function storeListing(Request $request, RentalService $rentals): RedirectResponse
    {
        $data = $request->validate([
            'vehicle_id' => ['required', 'integer'],
            'city_id' => ['required', 'exists:cities,id'],
            'mode' => ['required', Rule::in(['with_driver', 'self_drive', 'both'])],
            'price_per_hour' => ['required', 'numeric', 'min:1'],
            'price_per_day' => ['required', 'numeric', 'min:1'],
            'deposit' => ['nullable', 'numeric', 'min:0'],
            'pickup_address' => ['required', 'string', 'max:255'],
            'rules' => ['nullable', 'string', 'max:2000'],
        ]);

        foreach (['price_per_hour', 'price_per_day', 'deposit'] as $money) {
            $data[$money] = (int) round(($data[$money] ?? 0) * 100);
        }
        $rentals->createListing($request->user(), $data);

        return back()->with('success', __('Your vehicle is listed for rent.'));
    }

    public function toggleListing(Request $request, RentalListing $rentalListing): RedirectResponse
    {
        abort_unless($rentalListing->owner_user_id === $request->user()->id, 403);
        $rentalListing->update(['status' => $rentalListing->status === 'active' ? 'paused' : 'active']);

        return back()->with('success', __('Listing updated.'));
    }

    private function claim(Request $request, RentalBooking $booking, RentalService $rentals): string
    {
        $data = $request->validate(['amount_claimed' => ['required', 'numeric', 'min:1'], 'description' => ['required', 'string', 'max:2000']]);
        $rentals->fileClaim($booking, (int) round($data['amount_claimed'] * 100), $data['description']);

        return __('Damage claim sent to RideMe for review.');
    }

    private function rate(Request $request, RentalBooking $booking, bool $isRenter): string
    {
        $data = $request->validate(['stars' => ['required', 'integer', 'between:1,5'], 'comment' => ['nullable', 'string', 'max:1000']]);
        $user = $request->user();

        abort_unless($booking->status === 'closed' && ! $booking->ratings()->where('from_user_id', $user->id)->exists(), 422);

        $toUserId = $isRenter ? $booking->listing->owner_user_id : $booking->user_id;
        $booking->ratings()->create($data + ['from_user_id' => $user->id, 'to_user_id' => $toUserId]);

        $rated = User::find($toUserId);
        $rated->rating_avg = round(Rating::where('to_user_id', $toUserId)->avg('stars'), 2);
        $rated->rating_count = Rating::where('to_user_id', $toUserId)->count();
        $rated->save();

        return __('Thanks for the rating.');
    }
}
