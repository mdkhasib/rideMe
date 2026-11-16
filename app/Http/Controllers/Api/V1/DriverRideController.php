<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\RideOfferResource;
use App\Http\Resources\RideResource;
use App\Models\DemandAssignment;
use App\Models\DriverPresence;
use App\Models\RideOffer;
use App\Models\RideRequest;
use App\Services\DemandAssignmentService;
use App\Services\RideDispatchService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** On-demand rides, from the driver's side: go online, answer offers, drive the ride. */
class DriverRideController extends Controller
{
    /** Everything the driver's screen needs in one call: whether online, the offers waiting, and the current ride. */
    public function state(Request $request, RideDispatchService $rides): array
    {
        $driver = $request->user();
        $presence = DriverPresence::with('vehicle')->where('user_id', $driver->id)->first();
        $ride = $rides->currentRideOfDriver($driver);

        $offers = $presence?->is_online && ! $ride
            ? RideOffer::with('ride.category')->where('driver_id', $driver->id)->where('status', 'pending')->where('expires_at', '>', now())
                ->whereHas('ride', fn ($q) => $q->where('status', 'searching'))->get()
            : collect();

        return ['data' => [
            'online' => (bool) $presence?->is_online,
            'vehicle' => $presence?->vehicle?->only('id', 'model', 'plate'),
            'location' => $presence?->lat ? ['lat' => $presence->lat, 'lng' => $presence->lng] : null,
            'offers' => RideOfferResource::collection($offers)->resolve($request),
            'ride' => $ride ? (new RideResource($ride))->resolve($request) : null,
        ]];
    }

    public function online(Request $request, RideDispatchService $rides): array
    {
        $data = $request->validate($this->locationRules() + ['vehicle_id' => ['required', 'integer']]);
        $rides->goOnline($request->user(), $data['vehicle_id'], $data['lat'], $data['lng']);

        return $this->state($request, $rides);
    }

    public function offline(Request $request, RideDispatchService $rides): array
    {
        $rides->goOffline($request->user());

        return $this->state($request, $rides);
    }

    /** Report the driver's position and get the current state back, so one call every few seconds is enough. */
    public function location(Request $request, RideDispatchService $rides): array
    {
        $data = $request->validate($this->locationRules());
        $rides->updateLocation($request->user(), $data['lat'], $data['lng']);

        return $this->state($request, $rides);
    }

    public function accept(Request $request, RideOffer $offer, RideDispatchService $rides): RideResource
    {
        return new RideResource($rides->accept($request->user(), $offer));
    }

    public function decline(Request $request, RideOffer $offer, RideDispatchService $rides): array
    {
        $rides->decline($request->user(), $offer);

        return $this->state($request, $rides);
    }

    public function arrive(Request $request, RideRequest $ride, RideDispatchService $rides): RideResource
    {
        return new RideResource($rides->arrive($request->user(), $ride));
    }

    public function start(Request $request, RideRequest $ride, RideDispatchService $rides): RideResource
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:10']]);

        return new RideResource($rides->start($request->user(), $ride, $data['code']));
    }

    public function complete(Request $request, RideRequest $ride, RideDispatchService $rides): RideResource
    {
        return new RideResource($rides->complete($request->user(), $ride));
    }

    public function cancel(Request $request, RideRequest $ride, RideDispatchService $rides): array
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);
        $rides->cancelByDriver($request->user(), $ride, $data['reason']);

        return $this->state($request, $rides);
    }

    public function history(Request $request): AnonymousResourceCollection
    {
        return RideResource::collection(RideRequest::where('driver_id', $request->user()->id)->latest('id')->cursorPaginate(20));
    }

    // ---- Route requests an admin has handed to this driver -------------

    public function assignments(Request $request): array
    {
        $rows = DemandAssignment::with('commuteRequest.originArea', 'commuteRequest.destinationArea')
            ->where('driver_user_id', $request->user()->id)->where('status', 'offered')->latest('id')->get()
            ->map(fn (DemandAssignment $assignment) => [
                'id' => $assignment->id, 'note' => $assignment->note,
                'purpose' => $assignment->commuteRequest->purpose,
                'origin' => ['label' => $assignment->commuteRequest->origin_label ?: $assignment->commuteRequest->originArea->name, 'lat' => $assignment->commuteRequest->origin_lat, 'lng' => $assignment->commuteRequest->origin_lng],
                'destination' => ['label' => $assignment->commuteRequest->destination_label ?: $assignment->commuteRequest->destinationArea->name, 'lat' => $assignment->commuteRequest->destination_lat, 'lng' => $assignment->commuteRequest->destination_lng],
                'arrive_by' => substr($assignment->commuteRequest->arrive_by, 0, 5),
                'days_of_week' => $assignment->commuteRequest->days_of_week,
            ]);

        return ['data' => $rows];
    }

    public function declineAssignment(Request $request, DemandAssignment $assignment, DemandAssignmentService $demand): array
    {
        $demand->decline($assignment, $request->user());

        return $this->assignments($request);
    }

    /** @return array<string, list<string>> */
    private function locationRules(): array
    {
        return ['lat' => ['required', 'numeric', 'between:20.5,26.7'], 'lng' => ['required', 'numeric', 'between:88,92.8']];
    }
}
