<?php

namespace App\Filament\Widgets;

use App\Models\Booking;
use App\Models\CommuteRequest;
use App\Models\Document;
use App\Models\DriverPresence;
use App\Models\DriverProfile;
use App\Models\Payout;
use App\Models\RideRequest;
use App\Models\SosAlert;
use App\Models\Subscription;
use App\Models\Trip;
use App\Models\Vehicle;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** The numbers an operator needs first thing: what is waiting, and how today is going. */
class OperationsOverview extends StatsOverviewWidget
{
    protected function getStats(): array
    {
        $today = Trip::whereDate('date', today());
        $finished = (clone $today)->where('status', 'completed');
        $seats = (int) (clone $today)->whereIn('status', ['confirmed', 'in_progress', 'completed'])->sum('seats_total');
        $sold = (int) (clone $today)->whereIn('status', ['confirmed', 'in_progress', 'completed'])->sum('seats_booked');
        $onTime = (clone $finished)->where('arrived_on_time', true)->count();

        return [
            Stat::make('Waiting for verification', DriverProfile::where('status', 'pending')->count() + Vehicle::where('status', 'pending')->count())
                ->description(Document::where('status', 'pending')->count().' documents to review'),
            Stat::make('Drivers online', DriverPresence::available()->count())
                ->description(RideRequest::where('status', 'searching')->count().' rides searching · '.RideRequest::whereIn('status', ['accepted', 'arrived', 'in_progress'])->count().' on the road'),
            Stat::make('On-demand rides today', RideRequest::whereDate('created_at', today())->count())
                ->description(RideRequest::whereDate('completed_at', today())->where('status', 'completed')->count().' completed · '.RideRequest::whereDate('created_at', today())->where('status', 'no_driver')->count().' with no driver'),
            Stat::make('Open route requests', CommuteRequest::where('status', 'open')->count())
                ->description('Passengers waiting for a daily route'),
            Stat::make('Open emergency alerts', SosAlert::where('status', 'open')->count()),
            Stat::make('Trips today', (clone $today)->whereIn('status', ['confirmed', 'in_progress', 'completed'])->count())
                ->description((clone $today)->where('status', 'cancelled')->count().' cancelled'),
            Stat::make('Seats filled today', $seats ? round($sold / $seats * 100).'%' : '—')
                ->description("{$sold} of {$seats} seats"),
            Stat::make('On time today', $finished->count() ? round($onTime / $finished->count() * 100).'%' : '—')
                ->description($finished->count().' trips finished'),
            Stat::make('Active plans', Subscription::where('status', 'active')->count())
                ->description(Booking::whereDate('created_at', today())->count().' bookings made today'),
            Stat::make('Payouts to process', Payout::where('status', 'requested')->count())
                ->description('৳'.number_format(Payout::where('status', 'requested')->sum('amount') / 100)),
        ];
    }
}
