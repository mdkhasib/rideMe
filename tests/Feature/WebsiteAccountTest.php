<?php

use App\Jobs\SendSms;
use App\Models\SosAlert;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleCategory;
use App\Services\KycService;
use App\Services\Notifier;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

/** Fill in the sign-up form. */
function signUp(array $overrides = [])
{
    return test()->post('/register', $overrides + [
        'name' => 'Rahim Uddin', 'phone' => '01712345678', 'gender' => 'male', 'account_type' => 'passenger',
        'password' => 'secret-pass-1', 'password_confirmation' => 'secret-pass-1', 'terms' => '1',
    ]);
}

/** The code texted to a phone, read from the queued SMS. */
function textedCode(): string
{
    $code = null;
    Queue::assertPushed(SendSms::class, function (SendSms $job) use (&$code) {
        preg_match('/\b(\d{6})\b/', $job->message, $m);
        $code = $m[1];

        return true;
    });

    return $code;
}

it('registers a passenger, confirms the phone by SMS code and opens the dashboard', function () {
    Queue::fake();

    signUp()->assertRedirect('/verify-phone');

    $user = User::sole();
    expect($user->phone)->toBe('+8801712345678')
        ->and(Hash::check('secret-pass-1', $user->password))->toBeTrue()
        ->and($user->hasRole('passenger'))->toBeTrue()
        ->and($user->phone_verified_at)->toBeNull();

    // The dashboard is closed until the number is confirmed.
    $this->get('/app')->assertRedirect('/verify-phone');
    $this->get('/verify-phone')->assertOk()->assertSee('+8801712345678');

    $this->post('/verify-phone', ['code' => '000000'])->assertSessionHasErrors('code');
    $this->post('/verify-phone', ['code' => textedCode()])->assertRedirect('/app');

    expect($user->fresh()->phone_verified_at)->not->toBeNull();
    $this->get('/app')->assertOk()->assertSee('Hello, Rahim')->assertSee('No rides booked yet');
});

it('shows the code on the page in development only', function () {
    Queue::fake();
    config(['rideme.otp.expose_code' => true]);

    signUp()->assertSessionHas('dev_code');

    app()->detectEnvironment(fn () => 'production');
    $this->travel(61)->seconds();
    $this->post('/verify-phone/resend')->assertSessionMissing('dev_code');
});

it('takes a new driver, fleet owner or rental owner straight to their application', function (string $type) {
    Queue::fake();

    signUp(['account_type' => $type]);
    $this->post('/verify-phone', ['code' => textedCode()])->assertRedirect("/app/verification?apply={$type}");
    $this->get("/app/verification?apply={$type}")->assertOk()->assertSee('Drive or earn with RideMe');
})->with(['driver', 'fleet_owner', 'rental_owner']);

it('rejects bad sign-ups', function () {
    Queue::fake();
    passenger(attributes: ['phone' => '+8801712345678']);

    signUp()->assertSessionHasErrors('phone');                                            // number already used
    signUp(['phone' => '12345'])->assertSessionHasErrors('phone');                        // not a BD mobile
    signUp(['phone' => '01812345678', 'password' => 'short', 'password_confirmation' => 'short'])->assertSessionHasErrors('password');
    signUp(['phone' => '01812345678', 'password_confirmation' => 'different'])->assertSessionHasErrors('password');
    signUp(['phone' => '01812345678', 'terms' => null])->assertSessionHasErrors('terms');
    signUp(['phone' => '01812345678', 'account_type' => 'admin'])->assertSessionHasErrors('account_type');

    expect(User::count())->toBe(1);
});

it('signs in with phone and password, and keeps suspended accounts out', function () {
    $user = passenger(attributes: ['phone' => '+8801712345678']);

    $this->post('/login', ['phone' => '01712345678', 'password' => 'wrong'])->assertSessionHasErrors('phone');
    $this->assertGuest('web');

    $this->post('/login', ['phone' => '01712345678', 'password' => 'password'])->assertRedirect('/app');
    $this->assertAuthenticatedAs($user, 'web');

    $this->post('/logout')->assertRedirect('/');
    $this->assertGuest('web');

    $user->suspend();
    $this->post('/login', ['phone' => '01712345678', 'password' => 'password'])->assertSessionHasErrors('phone');
    $this->assertGuest('web');
});

it('keeps website users out of the admin panel and signed-in users off the sign-up page', function () {
    web(passenger());

    $this->get('/admin')->assertRedirect('/admin/login');
    $this->get('/register')->assertRedirect('/app');
});

it('lets someone apply to drive on the website and unlocks the driver screens once approved', function () {
    Storage::fake('local');
    $user = passenger();
    $file = fn () => UploadedFile::fake()->create('scan.pdf', 200, 'application/pdf');
    $car = VehicleCategory::where('slug', 'car')->value('id');

    web($user)->get('/app/routes')->assertForbidden();

    web($user)->post('/app/verification/documents', ['for' => 'driver_profile', 'type' => 'nid', 'file' => $file()])->assertSessionHasErrors('file'); // apply first
    web($user)->post('/app/verification/driver', ['driver_type' => 'professional'])->assertSessionHas('success');
    foreach (['nid', 'driving_licence'] as $type) {
        web($user)->post('/app/verification/documents', ['for' => 'driver_profile', 'type' => $type, 'file' => $file()])->assertSessionHas('success');
    }
    web($user)->post('/app/verification/vehicles', ['vehicle_category_id' => $car, 'model' => 'Axio'])->assertSessionHasErrors('plate');
    web($user)->post('/app/verification/vehicles', ['vehicle_category_id' => $car, 'model' => 'Axio', 'plate' => 'DHAKA-11-2233'])->assertSessionHas('success');
    $vehicle = Vehicle::sole();
    web($user)->post('/app/verification/documents', ['for' => 'vehicle', 'vehicle_id' => $vehicle->id, 'type' => 'registration', 'file' => $file()])->assertSessionHas('success');

    web($user)->get('/app/verification')->assertOk()->assertSee('Driving licence')->assertSee('Axio')->assertSee('pending');
    web($user)->get('/app')->assertSee('Your application is waiting for documents or review.');

    // The admin approves the papers.
    $kyc = app(KycService::class);
    $profile = $user->driverProfile()->first();
    $profile->documents->each(fn ($d) => $kyc->reviewDocument($d, null, true));
    $vehicle->documents->each(fn ($d) => $kyc->reviewDocument($d, null, true));
    $kyc->approveDriver($profile, null);
    $kyc->approveVehicle($vehicle, null);

    $user = $user->fresh();
    web($user)->get('/app/routes')->assertOk();
    web($user)->get('/app/routes/create')->assertOk()->assertSee('Axio');
    web($user)->get('/app')->assertSee('My routes')->assertDontSee('Your application is waiting');
});

it('lets someone apply as a fleet owner and as a rental owner', function () {
    Storage::fake('local');
    $user = passenger();

    web($user)->post('/app/verification/owner', ['type' => 'fleet', 'business_name' => 'Karim Transport'])->assertSessionHas('success');
    web($user)->post('/app/verification/owner', ['type' => 'rental'])->assertSessionHas('success');
    web($user)->post('/app/verification/documents', [
        'for' => 'owner_profile', 'owner_type' => 'fleet', 'type' => 'nid', 'file' => UploadedFile::fake()->create('nid.jpg', 100, 'image/jpeg'),
    ])->assertSessionHas('success');

    expect($user->ownerProfiles()->count())->toBe(2)
        ->and($user->ownerProfiles()->where('type', 'fleet')->first()->documents()->count())->toBe(1);

    web($user)->get('/app/fleet')->assertForbidden();
    web($user)->get('/app/listings')->assertForbidden();
});

it('updates the profile, sends an emergency alert and lists notifications', function () {
    Queue::fake();
    $user = passenger();

    web($user)->patch('/app/account', ['name' => 'New Name', 'gender' => 'female', 'emergency_contact_name' => 'Ma', 'emergency_contact_phone' => '01811111111'])
        ->assertSessionHas('success');
    expect($user->fresh())->name->toBe('New Name')->emergency_contact_phone->toBe('+8801811111111');

    web($user->fresh())->post('/app/sos', ['lat' => 23.78, 'lng' => 90.41])->assertSessionHas('success');
    expect(SosAlert::sole()->status)->toBe('open');
    Queue::assertPushed(SendSms::class, fn (SendSms $job) => $job->phone === '+8801811111111');

    Notifier::send($user, 'test', 'Hello there', 'A message for you');
    web($user)->get('/app/notifications')->assertOk()->assertSee('Hello there');
    expect($user->unreadNotifications()->count())->toBe(0);
});
