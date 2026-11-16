<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Api\V1\CommuteRequestController;
use App\Http\Controllers\Controller;
use App\Models\Area;
use App\Models\DemandAssignment;
use App\Models\PickupPoint;
use App\Models\RoutePlan;
use App\Services\RoutePlanService;
use App\Services\TripGenerator;
use App\Support\Geo;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Posting routes: for independent drivers and fleet owners. */
class RouteController extends Controller
{
    public function index(Request $request): View
    {
        return view('app.routes.index', [
            'plans' => RoutePlan::with('stops.pickupPoint', 'vehicle:id,plate,model', 'driver:id,name')
                ->withCount(['subscriptions' => fn ($q) => $q->where('status', 'active')])
                ->withSum(['trips as seats_sold' => fn ($q) => $q->where('departure_at', '>', now())->whereIn('status', ['scheduled', 'confirmed'])], 'seats_booked')
                ->where('owner_user_id', $request->user()->id)->latest()->get(),
        ]);
    }

    public function create(Request $request): View
    {
        $user = $request->user();
        $fleet = $user->hasRole('fleet_owner') ? $user->fleet : null;

        return view('app.routes.create', [
            'prefill' => $this->prefillFromDemand($request),
            'vehicles' => $user->vehicles()->with('category')->where('status', 'approved')->get()->filter(fn ($v) => $v->category->carries_passengers)->values(),
            'points' => PickupPoint::with('area.city')->where('is_active', true)->orderBy('name')->get(),
            'fleetDrivers' => $fleet ? $fleet->drivers()->with('user:id,name,phone')->where('status', 'active')->get() : collect(),
        ]);
    }

    public function store(Request $request, RoutePlanService $plans): RedirectResponse
    {
        $data = $request->validate([
            'vehicle_id' => ['required', 'integer'],
            'driver_user_id' => ['nullable', 'integer'],
            'service_type' => ['required', Rule::in(['commute', 'bus', 'intercity'])],
            'stops' => ['required', 'array', 'min:2', 'max:30'],
            'stops.*.pickup_point_id' => ['required', 'integer', 'distinct'],
            'stops.*.offset_minutes' => ['nullable', 'integer', 'min:0', 'max:2880'],
            'days_of_week' => ['required', 'array', 'min:1'],
            'days_of_week.*' => ['integer', 'between:1,7'],
            'start_date' => ['nullable', 'date', 'after_or_equal:today'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'departure_time' => ['required', 'date_format:H:i'],
            'seats_offered' => ['required', 'integer', 'min:1'],
            'fare_per_seat' => ['required', 'numeric', 'min:1'],
            'min_seats_to_confirm' => ['nullable', 'integer', 'min:1', 'lte:seats_offered'],
            'weekly_price' => ['nullable', 'numeric', 'min:1'],
            'monthly_price' => ['nullable', 'numeric', 'min:1'],
            'yearly_price' => ['nullable', 'numeric', 'min:1'],
            'luggage_kg_included' => ['nullable', 'integer', 'min:0', 'max:100'],
            'extra_luggage_fee_per_kg' => ['nullable', 'numeric', 'min:0'],
            'demand_assignment_id' => ['nullable', 'integer'],
        ]);

        // The form takes taka; the service works in paisa.
        foreach (['fare_per_seat', 'weekly_price', 'monthly_price', 'yearly_price', 'extra_luggage_fee_per_kg'] as $money) {
            $data[$money] = isset($data[$money]) ? (int) round($data[$money] * 100) : null;
        }
        $data['women_only'] = $request->boolean('women_only');

        $plans->create($request->user(), array_filter($data, fn ($value) => $value !== null));

        return redirect()->route('app.routes.index')->with('success', __('Route posted. The coming trips are on sale.'));
    }

    public function toggle(Request $request, RoutePlan $routePlan, TripGenerator $generator): RedirectResponse
    {
        abort_unless($routePlan->isManagedBy($request->user()), 403);

        $routePlan->update(['status' => $routePlan->status === 'active' ? 'paused' : 'active']);
        $generator->generate($routePlan);

        return back()->with('success', $routePlan->status === 'active' ? __('Route resumed.') : __('Route paused. Trips already on sale still run.'));
    }

    public function demand(Request $request, CommuteRequestController $api): View
    {
        return view('app.routes.demand', [
            'rows' => $api->demand($request)['data'],
            'areas' => Area::orderBy('name')->get(),
            'assignments' => DemandAssignment::with('commuteRequest.originArea', 'commuteRequest.destinationArea')
                ->where('driver_user_id', $request->user()->id)->where('status', 'offered')->latest('id')->get(),
        ]);
    }

    /**
     * Start a route form from passenger demand: the nearest pickup points to where people start and end,
     * a departure that gets them there on time, and the days they travel.
     *
     * @return array{stops: list<array<string, int>>, departure_time: string, days: list<int>, assignment: ?int, note: string}|null
     */
    private function prefillFromDemand(Request $request): ?array
    {
        $assignment = null;
        if ($request->filled('assignment')) {
            $assignment = DemandAssignment::with('commuteRequest.originArea', 'commuteRequest.destinationArea')
                ->where('driver_user_id', $request->user()->id)->where('status', 'offered')->find($request->integer('assignment'));
        }

        $commute = $assignment?->commuteRequest;
        $from = $commute ? $this->spot($commute->origin_lat, $commute->origin_lng, $commute->origin_area_id) : [$request->float('from_lat'), $request->float('from_lng')];
        $to = $commute ? $this->spot($commute->destination_lat, $commute->destination_lng, $commute->destination_area_id) : [$request->float('to_lat'), $request->float('to_lng')];
        if (! $from[0] || ! $to[0]) {
            return null;
        }

        $start = PickupPoint::nearestTo($from[0], $from[1]);
        $end = PickupPoint::nearestTo($to[0], $to[1]);
        if (! $start || ! $end || $start->id === $end->id) {
            return null;
        }

        $minutes = max(10, (int) round(Geo::distanceKm($start->lat, $start->lng, $end->lat, $end->lng) * 1.3 / 22 * 60));
        $arriveBy = substr((string) ($commute?->arrive_by ?? $request->input('arrive_by', '09:00')), 0, 5);
        $departure = Carbon::createFromFormat('H:i', $arriveBy)->subMinutes($minutes + 5)->format('H:i');

        return [
            'stops' => [['pickup_point_id' => $start->id, 'offset_minutes' => 0], ['pickup_point_id' => $end->id, 'offset_minutes' => $minutes]],
            'departure_time' => $departure,
            'days' => $commute ? $commute->days_of_week : array_map('intval', array_filter(explode(',', (string) $request->input('days', '1,2,3,4,7')))),
            'assignment' => $assignment?->id,
            'note' => $start->name.' → '.$end->name.', arrive by '.$arriveBy,
        ];
    }

    /** @return array{0: float, 1: float} a coordinate pair, or the middle of an area's pickup points when the request has none */
    private function spot(?float $lat, ?float $lng, int $areaId): array
    {
        if ($lat !== null) {
            return [$lat, $lng];
        }
        $points = PickupPoint::where('area_id', $areaId)->get();

        return [(float) $points->avg('lat'), (float) $points->avg('lng')];
    }
}
