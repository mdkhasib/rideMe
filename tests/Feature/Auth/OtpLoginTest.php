<?php

use App\Jobs\SendSms;
use App\Models\OtpCode;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;

const PHONE = '+8801712345678';

/** Request a code and return the plain code taken from the queued SMS. */
function requestCode(string $phone = PHONE): string
{
    Queue::fake();

    test()->postJson('/api/v1/auth/otp/request', ['phone' => $phone])->assertOk();

    $code = null;
    Queue::assertPushed(SendSms::class, function (SendSms $job) use (&$code) {
        preg_match('/\b(\d{6})\b/', $job->message, $m);
        $code = $m[1] ?? null;

        return true;
    });

    return $code;
}

it('sends a code by SMS and stores only its hash', function () {
    $code = requestCode();

    $otp = OtpCode::sole();
    expect($otp->phone)->toBe(PHONE)
        ->and($otp->code_hash)->not->toBe($code)
        ->and(Hash::check($code, $otp->code_hash))->toBeTrue();
});

it('accepts local number formats and stores them normalised', function (string $input) {
    Queue::fake();

    $this->postJson('/api/v1/auth/otp/request', ['phone' => $input])->assertOk();

    expect(OtpCode::sole()->phone)->toBe(PHONE);
})->with(['01712345678', '8801712345678', '+880 1712-345678']);

it('rejects numbers that are not Bangladeshi mobiles', function (string $input) {
    $this->postJson('/api/v1/auth/otp/request', ['phone' => $input])
        ->assertStatus(422)
        ->assertJsonValidationErrors('phone');
})->with(['12345', '+14155550100', '01212345678']);

it('does not expose the code in the response by default', function () {
    Queue::fake();

    $this->postJson('/api/v1/auth/otp/request', ['phone' => PHONE])
        ->assertOk()
        ->assertJsonMissingPath('debug_code');
});

it('never exposes the code in production even when the setting is on', function () {
    Queue::fake();
    config(['rideme.otp.expose_code' => true]);
    app()->detectEnvironment(fn () => 'production');

    $this->postJson('/api/v1/auth/otp/request', ['phone' => PHONE])
        ->assertOk()
        ->assertJsonMissingPath('debug_code');
});

it('allows only one code request per minute per phone', function () {
    Queue::fake();

    $this->postJson('/api/v1/auth/otp/request', ['phone' => PHONE])->assertOk();
    $this->postJson('/api/v1/auth/otp/request', ['phone' => PHONE])->assertStatus(429);

    $this->travel(61)->seconds();
    $this->postJson('/api/v1/auth/otp/request', ['phone' => PHONE])->assertOk();
});

it('allows at most five code requests per hour per phone', function () {
    Queue::fake();

    for ($i = 0; $i < 5; $i++) {
        $this->postJson('/api/v1/auth/otp/request', ['phone' => PHONE])->assertOk();
        $this->travel(61)->seconds();
    }

    $this->postJson('/api/v1/auth/otp/request', ['phone' => PHONE])->assertStatus(429);
});

it('creates a passenger account and returns a token on first login', function () {
    $code = requestCode();

    $response = $this->postJson('/api/v1/auth/otp/verify', [
        'phone' => PHONE, 'code' => $code, 'device_name' => 'Pixel 8',
    ])->assertOk()
        ->assertJsonPath('is_new_user', true)
        ->assertJsonPath('user.phone', PHONE)
        ->assertJsonPath('user.roles', ['passenger']);

    $user = User::sole();
    expect($user->hasRole('passenger'))->toBeTrue()
        ->and($user->phone_verified_at)->not->toBeNull()
        ->and($user->tokens()->sole()->expires_at->isFuture())->toBeTrue();

    $this->withToken($response->json('token'))
        ->getJson('/api/v1/me')
        ->assertOk()
        ->assertJsonPath('data.phone', PHONE);
});

it('signs an existing user in without creating a second account', function () {
    $user = User::factory()->withRoles('passenger')->create(['phone' => PHONE]);
    $code = requestCode();

    $this->postJson('/api/v1/auth/otp/verify', [
        'phone' => PHONE, 'code' => $code, 'device_name' => 'iPhone',
    ])->assertOk()->assertJsonPath('is_new_user', false)->assertJsonPath('user.id', $user->id);

    expect(User::count())->toBe(1);
});

it('rejects a wrong code and a code used twice', function () {
    $code = requestCode();
    $wrong = $code === '000000' ? '111111' : '000000';
    $payload = ['phone' => PHONE, 'device_name' => 'x'];

    $this->postJson('/api/v1/auth/otp/verify', $payload + ['code' => $wrong])
        ->assertStatus(422)->assertJsonValidationErrors('code');

    $this->postJson('/api/v1/auth/otp/verify', $payload + ['code' => $code])->assertOk();
    $this->postJson('/api/v1/auth/otp/verify', $payload + ['code' => $code])->assertStatus(422);
});

it('rejects an expired code', function () {
    $code = requestCode();

    $this->travel(6)->minutes();

    $this->postJson('/api/v1/auth/otp/verify', [
        'phone' => PHONE, 'code' => $code, 'device_name' => 'x',
    ])->assertStatus(422);

    expect(User::count())->toBe(0);
});

it('burns the code after five wrong attempts', function () {
    $code = requestCode();
    $wrong = $code === '000000' ? '111111' : '000000';
    $payload = ['phone' => PHONE, 'device_name' => 'x'];

    for ($i = 0; $i < 5; $i++) {
        $this->postJson('/api/v1/auth/otp/verify', $payload + ['code' => $wrong])->assertStatus(422);
    }

    // The right code no longer works.
    $this->postJson('/api/v1/auth/otp/verify', $payload + ['code' => $code])->assertStatus(422);
    expect(User::count())->toBe(0);
});

it('invalidates the previous code when a new one is requested', function () {
    $first = requestCode();
    $this->travel(61)->seconds();
    $second = requestCode();

    $payload = ['phone' => PHONE, 'device_name' => 'x'];

    if ($first !== $second) {
        $this->postJson('/api/v1/auth/otp/verify', $payload + ['code' => $first])->assertStatus(422);
    }
    $this->postJson('/api/v1/auth/otp/verify', $payload + ['code' => $second])->assertOk();
});

it('refuses to sign in a suspended account', function () {
    User::factory()->suspended()->create(['phone' => PHONE]);
    $code = requestCode();

    $this->postJson('/api/v1/auth/otp/verify', [
        'phone' => PHONE, 'code' => $code, 'device_name' => 'x',
    ])->assertStatus(403);
});
