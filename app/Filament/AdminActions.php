<?php

namespace App\Filament;

use App\Models\AuditLog;
use App\Models\CommuteRequest;
use App\Models\DamageClaim;
use App\Models\Document;
use App\Models\DriverPresence;
use App\Models\DriverProfile;
use App\Models\OwnerProfile;
use App\Models\Payout;
use App\Models\Report;
use App\Models\RideRequest;
use App\Models\RoutePlan;
use App\Models\SosAlert;
use App\Models\Trip;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\DemandAssignmentService;
use App\Services\KycService;
use App\Services\PaymentService;
use App\Services\RentalService;
use App\Services\RideDispatchService;
use App\Services\TripGenerator;
use App\Services\TripService;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Illuminate\Validation\ValidationException;

/** Row buttons for the admin tables. Each one calls the same service the rest of the app uses. */
class AdminActions
{
    public static function driverProfile(): array
    {
        return [
            static::approve(fn (DriverProfile $r) => app(KycService::class)->approveDriver($r, static::admin())),
            static::reject(fn (DriverProfile $r, array $data) => app(KycService::class)->rejectDriver($r, static::admin(), $data['reason']), ['pending', 'approved']),
        ];
    }

    public static function ownerProfile(): array
    {
        return [
            static::approve(fn (OwnerProfile $r) => app(KycService::class)->approveOwner($r, static::admin())),
            static::reject(fn (OwnerProfile $r, array $data) => app(KycService::class)->rejectOwner($r, static::admin(), $data['reason']), ['pending', 'approved']),
        ];
    }

    public static function vehicle(): array
    {
        return [
            static::approve(fn (Vehicle $r) => app(KycService::class)->approveVehicle($r, static::admin())),
            static::reject(fn (Vehicle $r, array $data) => app(KycService::class)->rejectVehicle($r, static::admin(), $data['reason']), ['pending', 'approved']),
        ];
    }

    public static function document(): array
    {
        return [
            Action::make('file')->label('View file')->icon('heroicon-o-document')
                ->url(fn (Document $r) => route('admin.documents.file', $r))->openUrlInNewTab(),
            static::approve(fn (Document $r) => app(KycService::class)->reviewDocument($r, static::admin(), true)),
            static::reject(fn (Document $r, array $data) => app(KycService::class)->reviewDocument($r, static::admin(), false, $data['reason']), ['pending']),
        ];
    }

    public static function payout(): array
    {
        return [
            Action::make('paid')->label('Mark paid')->color('success')->requiresConfirmation()
                ->visible(fn (Payout $r) => $r->status === 'requested')
                ->action(static::guarded(fn (Payout $r) => app(PaymentService::class)->processPayout($r, static::admin(), true))),
            Action::make('reject')->color('danger')->requiresConfirmation()
                ->visible(fn (Payout $r) => $r->status === 'requested')
                ->action(static::guarded(fn (Payout $r) => app(PaymentService::class)->processPayout($r, static::admin(), false))),
        ];
    }

    public static function damageClaim(): array
    {
        return [
            Action::make('resolve')->color('warning')
                ->visible(fn (DamageClaim $r) => $r->status === 'open')
                ->schema([
                    TextInput::make('amount_approved')->label('Amount approved (paisa, 0 to reject)')->numeric()->minValue(0)->required(),
                ])
                ->action(static::guarded(fn (DamageClaim $r, array $data) => app(RentalService::class)->resolveClaim($r, static::admin(), (int) $data['amount_approved']))),
        ];
    }

    public static function rideRequest(): array
    {
        return [
            Action::make('assign')->label('Assign driver')->color('warning')
                ->visible(fn (RideRequest $record) => $record->status === 'searching')
                ->schema([
                    Select::make('driver_id')->label('Online driver with a matching vehicle')->required()->options(
                        fn (RideRequest $record) => DriverPresence::available()->with('user:id,name', 'vehicle:id,model,vehicle_category_id')->get()
                            ->filter(fn (DriverPresence $presence) => $presence->vehicle?->vehicle_category_id === $record->vehicle_category_id)
                            ->mapWithKeys(fn (DriverPresence $presence) => [$presence->user_id => $presence->user->name.' · '.$presence->vehicle->model])->all()
                    ),
                ])
                ->action(static::guarded(fn (RideRequest $record, array $data) => app(RideDispatchService::class)->assign($record, User::findOrFail($data['driver_id']), static::admin()))),
            Action::make('cancel')->color('danger')
                ->visible(fn (RideRequest $record) => $record->isOpen())
                ->schema([Textarea::make('reason')->required()->maxLength(255)])
                ->action(static::guarded(fn (RideRequest $record, array $data) => app(RideDispatchService::class)->cancelByAdmin($record, static::admin(), $data['reason']))),
        ];
    }

    public static function commuteRequest(): array
    {
        return [
            Action::make('assign')->label('Assign to driver')->color('warning')
                ->visible(fn (CommuteRequest $record) => $record->status === 'open')
                ->schema([
                    Select::make('driver_id')->label('Driver')->required()->searchable()->options(
                        fn () => DriverProfile::with('user:id,name,phone')->where('status', 'approved')->where('driver_type', '!=', 'hired')->get()
                            ->mapWithKeys(fn (DriverProfile $profile) => [$profile->user_id => $profile->user->name.' · '.$profile->user->phone])->all()
                    ),
                    Textarea::make('note')->maxLength(500),
                ])
                ->action(static::guarded(fn (CommuteRequest $record, array $data) => app(DemandAssignmentService::class)->assign($record, User::findOrFail($data['driver_id']), static::admin(), $data['note'] ?? null))),
            Action::make('close')->color('gray')->requiresConfirmation()
                ->visible(fn (CommuteRequest $record) => $record->status === 'open')
                ->action(function (CommuteRequest $record) {
                    $record->update(['status' => 'closed']);
                    AuditLog::record(static::admin(), 'commute_request.closed', $record);
                }),
        ];
    }

    public static function routePlan(): array
    {
        return [
            Action::make('pause')->color('warning')->requiresConfirmation()
                ->visible(fn (RoutePlan $record) => $record->status === 'active')
                ->action(function (RoutePlan $record) {
                    $record->update(['status' => 'paused']);
                    AuditLog::record(static::admin(), 'route_plan.paused', $record);
                }),
            Action::make('resume')->color('success')
                ->visible(fn (RoutePlan $record) => $record->status === 'paused')
                ->action(function (RoutePlan $record) {
                    $record->update(['status' => 'active']);
                    app(TripGenerator::class)->generate($record);
                    AuditLog::record(static::admin(), 'route_plan.resumed', $record);
                }),
        ];
    }

    public static function trip(): array
    {
        return [
            Action::make('cancel')->label('Cancel trip')->color('danger')
                ->visible(fn (Trip $record) => in_array($record->status, ['scheduled', 'confirmed'], true))
                ->schema([Textarea::make('reason')->required()->maxLength(255)->helperText('Every passenger is refunded in full.')])
                ->action(static::guarded(function (Trip $record, array $data) {
                    app(TripService::class)->cancel($record, 'admin', $data['reason']);
                    AuditLog::record(static::admin(), 'trip.cancelled', $record, ['reason' => $data['reason']]);
                })),
        ];
    }

    public static function user(): array
    {
        return [
            Action::make('suspend')->color('danger')
                ->visible(fn (User $r) => $r->isActive())
                ->schema([Textarea::make('reason')->required()])
                ->action(static::guarded(fn (User $r, array $data) => app(KycService::class)->suspendUser($r, static::admin(), $data['reason']))),
            Action::make('reinstate')->color('success')->requiresConfirmation()
                ->visible(fn (User $r) => ! $r->isActive())
                ->action(static::guarded(fn (User $r) => app(KycService::class)->reinstateUser($r, static::admin()))),
        ];
    }

    public static function sosAlert(): array
    {
        return [
            Action::make('resolve')->color('success')->requiresConfirmation()
                ->visible(fn (SosAlert $r) => $r->status === 'open')
                ->action(fn (SosAlert $r) => $r->update(['status' => 'resolved'])),
        ];
    }

    public static function report(): array
    {
        return [
            Action::make('resolve')->color('success')
                ->visible(fn (Report $r) => $r->status === 'open')
                ->schema([Textarea::make('resolution')->required()])
                ->action(fn (Report $r, array $data) => $r->update(['status' => 'resolved', 'resolution' => $data['resolution']])),
        ];
    }

    private static function approve(Closure $run): Action
    {
        return Action::make('approve')->color('success')->requiresConfirmation()
            ->visible(fn ($record) => $record->status === 'pending')
            ->action(static::guarded($run));
    }

    private static function reject(Closure $run, array $fromStatuses): Action
    {
        return Action::make('reject')->color('danger')
            ->visible(fn ($record) => in_array($record->status, $fromStatuses, true))
            ->schema([Textarea::make('reason')->required()->maxLength(255)])
            ->action(static::guarded($run));
    }

    /** Run the service call; show a rule violation as a red notice instead of an error page. */
    private static function guarded(Closure $run): Closure
    {
        return function ($record, array $data = []) use ($run) {
            try {
                $run($record, $data);
                Notification::make()->success()->title('Done')->send();
            } catch (ValidationException $e) {
                Notification::make()->danger()->title(collect($e->errors())->flatten()->first())->send();
            }
        };
    }

    private static function admin()
    {
        return auth('admin')->user();
    }
}
