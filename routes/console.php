<?php

use App\Models\DriverPresence;
use App\Models\RideRequest;
use App\Services\KycService;
use App\Services\RideDispatchService;
use App\Services\SubscriptionService;
use App\Services\TripGenerator;
use App\Services\TripService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('rideme:generate-trips', function (TripGenerator $generator) {
    $this->info($generator->generateAll().' trips created.');
})->purpose('Put the coming days of every active route on sale');

Artisan::command('rideme:enforce-minimum-seats', function (TripService $trips) {
    $this->info($trips->enforceMinimumSeats()['cancelled'].' trips cancelled.');
})->purpose('Cancel and refund trips that did not reach their minimum seats');

Artisan::command('rideme:process-subscriptions', function (SubscriptionService $subscriptions) {
    $result = $subscriptions->processEnded();
    $this->info("{$result['expired']} plans ended, {$result['renewed']} renewed.");
})->purpose('Close ended plans and renew the ones set to auto-renew');

Artisan::command('rideme:expire-documents', function (KycService $kyc) {
    $this->info($kyc->expireDocuments().' documents expired.');
})->purpose('Suspend drivers and vehicles whose documents have expired');

Artisan::command('rideme:expire-rides', function (RideDispatchService $rides) {
    $result = $rides->expireStale();
    $this->info("{$result['offers_expired']} offers lapsed, {$result['rides_checked']} searching rides checked.");
})->purpose('Lapse unanswered ride offers and keep searching rides moving');

Artisan::command('rideme:simulate-drivers {--every=5 : Seconds between moves}', function () {
    if (app()->isProduction()) {
        $this->error('This is for development only.');

        return 1;
    }

    $this->info('Keeping the demo drivers (+88017000000 5x) online and moving. Press Ctrl+C to stop.');
    while (true) {
        DriverPresence::where('is_online', true)->whereHas('user', fn ($users) => $users->where('phone', 'like', '+880170000005%'))->get()
            ->each(function (DriverPresence $presence) {
                // Drivers on a ride stay put; the others wander a few metres.
                $onRide = RideRequest::where('driver_id', $presence->user_id)->whereIn('status', RideRequest::ACTIVE_STATUSES)->exists();
                $presence->update([
                    'lat' => $onRide ? $presence->lat : round($presence->lat + mt_rand(-2, 2) / 10000, 7),
                    'lng' => $onRide ? $presence->lng : round($presence->lng + mt_rand(-2, 2) / 10000, 7),
                    'last_seen_at' => now(),
                ]);
            });
        sleep((int) $this->option('every'));
    }
})->purpose('Development: keep the demo drivers online and moving');

Schedule::command('rideme:expire-rides')->everyMinute();
Schedule::command('rideme:generate-trips')->dailyAt('00:10');
Schedule::command('rideme:process-subscriptions')->dailyAt('00:20');
Schedule::command('rideme:expire-documents')->dailyAt('00:30');
Schedule::command('rideme:enforce-minimum-seats')->everyTenMinutes();
