<?php

use App\Models\Admin;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

it('requires a token for protected routes', function () {
    $this->getJson('/api/v1/me')->assertStatus(401);
});

it('updates the profile and ignores fields a user must not set', function () {
    $user = User::factory()->withRoles('passenger')->create(['name' => null]);
    Sanctum::actingAs($user);

    $this->patchJson('/api/v1/me', [
        'name' => 'Rahim Uddin',
        'gender' => 'male',
        'emergency_contact_phone' => '01812345678',
        'status' => 'suspended',
        'phone' => '+8801999999999',
    ])->assertOk()
        ->assertJsonPath('data.name', 'Rahim Uddin')
        ->assertJsonPath('data.emergency_contact.phone', '+8801812345678')
        ->assertJsonPath('data.profile_complete', true);

    $user->refresh();
    expect($user->isActive())->toBeTrue()->and($user->phone)->not->toBe('+8801999999999');
});

it('logs out only the current device', function () {
    $user = User::factory()->create();
    $phone = $user->createToken('phone')->plainTextToken;
    $tablet = $user->createToken('tablet')->plainTextToken;

    $this->withToken($phone)->postJson('/api/v1/auth/logout')->assertOk();

    expect($user->tokens()->count())->toBe(1);

    $this->app['auth']->forgetGuards();
    $this->withToken($tablet)->getJson('/api/v1/me')->assertOk();
});

it('logs out every device', function () {
    $user = User::factory()->create();
    $token = $user->createToken('phone')->plainTextToken;
    $user->createToken('tablet');

    $this->withToken($token)->postJson('/api/v1/auth/logout-all')->assertOk();

    expect($user->tokens()->count())->toBe(0);
});

it('rejects an expired token', function () {
    $user = User::factory()->create();
    $token = $user->createToken('old', ['*'], now()->subDay())->plainTextToken;

    $this->withToken($token)->getJson('/api/v1/me')->assertStatus(401);
});

it('blocks a suspended user who still holds a token, and suspension revokes tokens', function () {
    $user = User::factory()->create();
    $user->createToken('phone');

    Sanctum::actingAs($user);
    $this->getJson('/api/v1/me')->assertOk();

    $user->suspend();
    expect($user->tokens()->count())->toBe(0);

    Sanctum::actingAs($user->refresh());
    $this->getJson('/api/v1/me')->assertStatus(403);
});

it('keeps passengers out of driver and fleet routes', function () {
    Sanctum::actingAs(User::factory()->withRoles('passenger')->create());

    $this->getJson('/api/v1/driver/trips')->assertStatus(403);
    $this->getJson('/api/v1/fleet/operations')->assertStatus(403);
    $this->getJson('/api/v1/route-plans')->assertStatus(403);
    $this->getJson('/api/v1/demand')->assertStatus(403);
    $this->getJson('/api/v1/my/rental-listings')->assertStatus(403);
});

it('lets each role into its own area only', function (string $role, int $driving, int $fleet, int $posting) {
    $user = $role === 'fleet_owner' ? fleetOwner() : User::factory()->withRoles($role)->create();
    Sanctum::actingAs($user);

    $this->getJson('/api/v1/driver/trips')->assertStatus($driving);
    $this->getJson('/api/v1/fleet/operations')->assertStatus($fleet);
    $this->getJson('/api/v1/route-plans')->assertStatus($posting);
})->with([
    ['driver', 200, 403, 200],
    ['hired_driver', 200, 403, 403],
    ['fleet_owner', 403, 200, 200],
]);

it('sends guests to the admin login page', function () {
    $this->get('/admin')->assertRedirect('/admin/login');
});

it('does not let an app user into the admin panel', function () {
    $this->actingAs(User::factory()->create(), 'web');

    $this->get('/admin')->assertRedirect('/admin/login');
});

it('lets an active admin into the panel and keeps a deactivated one out', function () {
    $admin = Admin::factory()->create();
    $admin->assignRole('super_admin');

    $this->actingAs($admin, 'admin')->get('/admin')->assertOk();

    $admin->update(['is_active' => false]);
    $this->actingAs($admin->refresh(), 'admin')->get('/admin')->assertForbidden();
});
