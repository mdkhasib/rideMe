<?php

namespace App\Services;

use App\Models\Admin;
use App\Models\AuditLog;
use App\Models\CommuteRequest;
use App\Models\DemandAssignment;
use App\Models\RoutePlan;
use App\Models\User;

/**
 * Turning passenger route requests into driver routes: an admin can ask a driver to serve a request,
 * and every new route tells the passengers whose requests it suits.
 */
class DemandAssignmentService
{
    public function __construct(private SearchService $search) {}

    /** The admin asks a verified driver to serve this request. */
    public function assign(CommuteRequest $request, User $driver, ?Admin $admin, ?string $note = null): DemandAssignment
    {
        Fail::unless($driver->driverProfile?->isApproved() && $driver->driverProfile->driver_type !== 'hired', 'driver', 'Choose a verified driver who can post routes.');
        Fail::unless($request->status === 'open', 'request', 'This request is closed.');

        $assignment = DemandAssignment::updateOrCreate(
            ['commute_request_id' => $request->id, 'driver_user_id' => $driver->id],
            ['status' => 'offered', 'assigned_by_admin_id' => $admin?->id, 'note' => $note, 'route_plan_id' => null],
        );

        Notifier::send($driver, 'demand.assigned', 'RideMe asks you to serve a route', ($request->originArea->name ?? 'Start').' → '.($request->destinationArea->name ?? 'End').', arrive by '.substr($request->arrive_by, 0, 5).'. Open Demand map to post it.', ['commute_request_id' => $request->id]);
        AuditLog::record($admin, 'demand.assigned', $request, ['driver_id' => $driver->id]);

        return $assignment;
    }

    public function decline(DemandAssignment $assignment, User $driver): void
    {
        Fail::unless($assignment->driver_user_id === $driver->id && $assignment->status === 'offered', 'assignment', 'This request cannot be declined.');

        $assignment->update(['status' => 'declined']);
    }

    /** The driver posted a route for an assigned request. */
    public function fulfil(User $driver, int $assignmentId, RoutePlan $plan): void
    {
        $assignment = DemandAssignment::where('driver_user_id', $driver->id)->where('status', 'offered')->find($assignmentId);
        if (! $assignment) {
            return;
        }

        $assignment->update(['status' => 'fulfilled', 'route_plan_id' => $plan->id]);
        Notifier::send($assignment->commuteRequest->user, 'demand.served', 'A driver posted your route', "{$plan->title} now runs at ".substr($plan->departure_time, 0, 5).'. Book your seat or take a plan.', ['route_plan_id' => $plan->id]);
    }

    /** Tell the passengers whose open requests suit a newly posted route. */
    public function notifyMatching(RoutePlan $plan): int
    {
        $plan->loadMissing('stops.pickupPoint');
        $areas = [$plan->stops->first()?->pickupPoint->area_id, $plan->stops->last()?->pickupPoint->area_id];

        $notified = 0;
        CommuteRequest::with('user')->where('status', 'open')
            ->whereIn('origin_area_id', $plan->stops->pluck('pickupPoint.area_id'))
            ->whereIn('destination_area_id', $plan->stops->pluck('pickupPoint.area_id'))
            ->limit(200)->get()
            ->each(function (CommuteRequest $request) use ($plan, &$notified) {
                if ($this->search->plansFor($request)->contains('route_plan_id', $plan->id)) {
                    Notifier::send($request->user, 'route.match', 'A route matches your request', "{$plan->title} at ".substr($plan->departure_time, 0, 5).'.', ['route_plan_id' => $plan->id]);
                    $notified++;
                }
            });

        return $notified;
    }
}
