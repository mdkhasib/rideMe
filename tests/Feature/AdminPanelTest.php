<?php

use App\Filament\Resources\AuditLogs\AuditLogResource;
use App\Filament\Resources\Bookings\BookingResource;
use App\Filament\Resources\DriverProfiles\DriverProfileResource;
use App\Filament\Resources\DriverProfiles\Pages\ListDriverProfiles;
use App\Filament\Resources\FareRules\FareRuleResource;
use App\Filament\Resources\Payouts\Pages\ListPayouts;
use App\Filament\Resources\Payouts\PayoutResource;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Filament\Widgets\OperationsOverview;
use App\Models\Admin;
use App\Models\AuditLog;
use App\Models\CommuteRequest;
use App\Models\FareRule;
use App\Models\Report;
use App\Models\SosAlert;
use App\Services\BookingService;
use App\Services\PaymentService;
use App\Services\RentalService;
use App\Services\SubscriptionService;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

function admin(string $role = 'super_admin'): Admin
{
    $admin = Admin::factory()->create();
    $admin->assignRole($role);
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    test()->actingAs($admin, 'admin');

    return $admin;
}

/** Some of everything, so the tables have rows to render. */
function sampleData(): void
{
    [$driver, $car] = driver();
    $plan = plan($driver, $car, ['weekly_price' => 63000]);
    $stops = stopIds($plan);
    $rider = passenger(900000, ['emergency_contact_phone' => '+8801811111111']);
    app(BookingService::class)->book($rider, tripOf($plan), $stops[0], $stops[2]);
    app(SubscriptionService::class)->subscribe(passenger(100000), $plan->fresh('stops'), 'weekly', $stops[0], $stops[2], '2026-11-17');
    $owner = rentalOwner();
    $rental = app(RentalService::class)->request($rider, listing($owner, 'car'), 'with_driver', '2026-11-18 10:00', '2026-11-18 12:00');
    fleetOwner();
    SosAlert::create(['user_id' => $rider->id]);
    Report::create(['user_id' => $rider->id, 'subject_type' => $rental->getMorphClass(), 'subject_id' => $rental->id, 'reason' => 'Test']);
    CommuteRequest::create(['user_id' => $rider->id, 'origin_area_id' => 1, 'destination_area_id' => 2, 'arrive_by' => '09:00', 'days_of_week' => [1]]);
    app(PaymentService::class)->startTopup($rider, 10000);
    app(PaymentService::class)->requestPayout($rider, 10000, 'bkash', '017');
    AuditLog::record(null, 'test');
}

it('opens the dashboard and every admin screen with data in it', function () {
    sampleData();
    admin();

    $this->get('/admin')->assertOk();
    Livewire::test(OperationsOverview::class)->assertSee('Waiting for verification')->assertSee('Trips today')->assertSee('1 of 3 seats');

    $resources = Filament::getPanel('admin')->getResources();
    expect($resources)->toHaveCount(31);

    foreach ($resources as $resource) {
        $this->get($resource::getUrl('index'))->assertOk();
    }
});

it('lets staff edit reference data but only read operational records', function () {
    admin();

    $this->get(FareRuleResource::getUrl('create'))->assertOk();
    $this->get(FareRuleResource::getUrl('edit', ['record' => FareRule::first()]))->assertOk();
    $this->get(BookingResource::getUrl('create'))->assertForbidden();

    expect(BookingResource::canCreate())->toBeFalse()->and(FareRuleResource::canCreate())->toBeTrue()
        ->and(FareRuleResource::canDeleteAny())->toBeFalse();
});

it('limits each admin role to its own screens', function () {
    admin('verifier');
    $this->get(DriverProfileResource::getUrl('index'))->assertOk();
    $this->get(PayoutResource::getUrl('index'))->assertForbidden();
    $this->get(FareRuleResource::getUrl('index'))->assertForbidden();

    admin('finance');
    $this->get(PayoutResource::getUrl('index'))->assertOk();
    $this->get(FareRuleResource::getUrl('create'))->assertOk();
    $this->get(DriverProfileResource::getUrl('index'))->assertForbidden();

    admin('support');
    $this->get(BookingResource::getUrl('index'))->assertOk();
    $this->get(AuditLogResource::getUrl('index'))->assertForbidden();
});

it('approves and rejects a driver from the verification table', function () {
    $admin = admin('verifier');
    $applicant = passenger();
    $profile = $applicant->driverProfile()->create(['driver_type' => 'professional']);

    // Without documents the approve button reports the missing papers and changes nothing.
    Livewire::test(ListDriverProfiles::class)->callTableAction('approve', $profile)->assertNotified();
    expect($profile->fresh()->status)->toBe('pending');

    document($profile, 'nid');
    document($profile, 'driving_licence');
    Livewire::test(ListDriverProfiles::class)->callTableAction('approve', $profile);

    expect($profile->fresh()->status)->toBe('approved')
        ->and($profile->fresh()->reviewed_by_admin_id)->toBe($admin->id)
        ->and($applicant->fresh()->hasRole('driver'))->toBeTrue();

    Livewire::test(ListDriverProfiles::class)->callTableAction('reject', $profile, ['reason' => 'Fake licence']);
    expect($profile->fresh()->status)->toBe('rejected')->and($applicant->fresh()->hasRole('driver'))->toBeFalse()
        ->and(AuditLog::where('admin_id', $admin->id)->count())->toBe(2);
});

it('suspends a user and processes a payout from the tables', function () {
    admin();
    $user = fund(passenger(), 50000);
    $user->createToken('phone');
    $payout = app(PaymentService::class)->requestPayout($user, 20000, 'bkash', '017');

    Livewire::test(ListPayouts::class)->callTableAction('reject', $payout);
    expect($payout->fresh()->status)->toBe('rejected')->and(balance($user))->toBe(50000);

    Livewire::test(ListUsers::class)->callTableAction('suspend', $user, ['reason' => 'Fraud']);
    expect($user->fresh()->isActive())->toBeFalse()->and($user->tokens()->count())->toBe(0);

    Livewire::test(ListUsers::class)->callTableAction('reinstate', $user);
    expect($user->fresh()->isActive())->toBeTrue();
});

it('shows a private document only to verifiers and logs the view', function () {
    Storage::fake('local');
    Storage::disk('local')->put('kyc/test/nid.pdf', 'pdf-bytes');
    $doc = document(passenger(), 'nid', 'pending');
    $url = route('admin.documents.file', $doc);

    $this->get($url)->assertRedirect();                 // not signed in
    $this->actingAs(passenger(), 'web')->get($url)->assertRedirect(); // an app user is not an admin

    admin('finance');
    $this->get($url)->assertForbidden();

    admin('verifier');
    $this->get($url)->assertOk();
    expect(AuditLog::where('action', 'document.viewed')->count())->toBe(1);
});
