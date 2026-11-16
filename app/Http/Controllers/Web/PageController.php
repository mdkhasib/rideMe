<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Area;
use App\Models\City;
use App\Models\ContactMessage;
use App\Models\FareRule;
use App\Models\PickupPoint;
use App\Models\RentalListing;
use App\Models\RoutePlan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** The public marketing pages. */
class PageController extends Controller
{
    public function home(): View
    {
        return view('pages.home', [
            'stats' => [
                'routes' => RoutePlan::where('status', 'active')->count(),
                'cities' => City::where('is_active', true)->count(),
                'points' => PickupPoint::where('is_active', true)->count(),
                'rentals' => RentalListing::where('status', 'active')->count(),
            ],
            'areas' => Area::with('city:id,name')->orderBy('name')->get(),
            'fareRules' => $this->seatFareRules(),
        ]);
    }

    public function features(): View
    {
        return view('pages.features');
    }

    public function services(): View
    {
        return view('pages.services', ['fareRules' => $this->seatFareRules()]);
    }

    public function about(): View
    {
        return view('pages.about');
    }

    public function contact(): View
    {
        return view('pages.contact', ['topics' => ContactMessage::TOPICS]);
    }

    public function sendContact(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'phone' => ['required', 'string', 'max:20'],
            'email' => ['nullable', 'email', 'max:255'],
            'topic' => ['required', Rule::in(ContactMessage::TOPICS)],
            'message' => ['required', 'string', 'min:10', 'max:3000'],
        ]);

        ContactMessage::create($data);

        return back()->with('success', __('Thank you. We have your message and will call you back.'));
    }

    /**
     * Fare limits in force today for the fare estimator, general rules only.
     *
     * @return list<array{key: string, label: string, min: int, max: int}>
     */
    private function seatFareRules(): array
    {
        $labels = ['commute' => 'city commute', 'bus' => 'city bus', 'intercity' => 'intercity'];

        return FareRule::with('category:id,name')
            ->whereNull('driver_type')->whereNull('vehicle_class_id')->whereNotNull('max_per_km')
            ->whereDate('effective_from', '<=', today())
            ->orderByDesc('effective_from')->orderByDesc('id')->get()
            ->unique(fn (FareRule $rule) => $rule->vehicle_category_id.'|'.$rule->service_type)
            ->map(fn (FareRule $rule) => [
                'key' => $rule->vehicle_category_id.'-'.$rule->service_type,
                'label' => $rule->category->name.' — '.$labels[$rule->service_type],
                'min' => (int) $rule->min_per_km,
                'max' => (int) $rule->max_per_km,
            ])->values()->all();
    }
}
