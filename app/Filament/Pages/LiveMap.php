<?php

namespace App\Filament\Pages;

use App\Filament\Resources\CommuteRequests\CommuteRequestResource;
use App\Models\CommuteRequest;
use App\Models\DriverPresence;
use App\Models\RideRequest;
use App\Models\RoutePlan;
use App\Services\MapDataService;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/** Every posted route, every passenger request and every driver on one map, refreshed as it changes. */
class LiveMap extends Page
{
    protected string $view = 'filament.pages.live-map';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMap;

    protected static string|UnitEnum|null $navigationGroup = 'On-demand';

    protected static ?int $navigationSort = -10;

    protected static ?string $title = 'Live map';

    public static function canAccess(): bool
    {
        return auth('admin')->user()?->hasAnyRole(['super_admin', 'operations', 'support']) ?? false;
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        return [
            'data' => app(MapDataService::class)->adminData(),
            'dataUrl' => route('admin.live-map.data'),
            'commuteUrl' => CommuteRequestResource::getUrl('index'),
            'stats' => [
                'Drivers online' => DriverPresence::available()->count(),
                'Rides searching' => RideRequest::where('status', 'searching')->count(),
                'Rides in progress' => RideRequest::whereIn('status', ['accepted', 'arrived', 'in_progress'])->count(),
                'Open route requests' => CommuteRequest::where('status', 'open')->count(),
                'Routes posted' => RoutePlan::where('status', 'active')->count(),
            ],
            'googleKey' => config('services.google_maps.key'),
        ];
    }
}
