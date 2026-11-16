<?php

use App\Models\AuditLog;
use App\Models\Document;
use App\Models\Fleet;
use App\Models\Vehicle;
use App\Models\VehicleCategory;
use App\Services\KycService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

function upload(string $name = 'doc.pdf'): UploadedFile
{
    return UploadedFile::fake()->create($name, 200, 'application/pdf');
}

it('takes a driver from application to approval and grants the driver role', function () {
    Storage::fake('local');
    $user = passenger();
    $kyc = app(KycService::class);

    api($user)->postJson('/api/v1/kyc/driver-profile', ['driver_type' => 'professional'])->assertCreated();
    $profile = $user->driverProfile()->first();

    // Not approvable without documents.
    expect(fn () => $kyc->approveDriver($profile, null))->toThrow(ValidationException::class);

    foreach (['nid', 'driving_licence'] as $type) {
        api($user)->post('/api/v1/kyc/documents', [
            'for' => 'driver_profile', 'type' => $type, 'number' => '123', 'file' => upload(),
        ], ['Accept' => 'application/json'])->assertCreated()->assertJsonMissingPath('data.file_path');
    }

    // Uploaded but not yet reviewed: still not approvable.
    expect(fn () => $kyc->approveDriver($profile, null))->toThrow(ValidationException::class);
    expect($user->fresh()->hasRole('driver'))->toBeFalse();

    $profile->documents->each(fn (Document $d) => $kyc->reviewDocument($d, null, true));
    $kyc->approveDriver($profile, null);

    expect($user->fresh()->hasRole('driver'))->toBeTrue()
        ->and($profile->fresh()->status)->toBe('approved')
        ->and(AuditLog::where('action', 'DriverProfile.approved')->exists())->toBeTrue();

    Storage::disk('local')->assertExists(Document::first()->file_path);
    api($user)->getJson('/api/v1/kyc')->assertOk()->assertJsonPath('data.driver_profile.status', 'approved');
});

it('accepts a passport instead of an NID', function () {
    $user = passenger();
    $profile = $user->driverProfile()->create(['driver_type' => 'biker']);
    document($profile, 'passport');
    document($profile, 'driving_licence');

    app(KycService::class)->approveDriver($profile, null);

    expect($user->fresh()->hasRole('driver'))->toBeTrue();
});

it('gives a hired driver the restricted hired_driver role', function () {
    $user = passenger();
    $profile = $user->driverProfile()->create(['driver_type' => 'hired']);
    document($profile, 'nid');
    document($profile, 'driving_licence');

    app(KycService::class)->approveDriver($profile, null);

    expect($user->fresh()->hasRole('hired_driver'))->toBeTrue()
        ->and($user->fresh()->hasRole('driver'))->toBeFalse();
});

it('requires a reason to reject a document and removes the role when a driver is rejected', function () {
    [$driver] = driver();
    $kyc = app(KycService::class);
    $doc = $driver->driverProfile->documents->first();

    expect(fn () => $kyc->reviewDocument($doc, null, false))->toThrow(ValidationException::class);

    $kyc->rejectDriver($driver->driverProfile, null, 'Licence photo unreadable');

    expect($driver->fresh()->hasRole('driver'))->toBeFalse()
        ->and($driver->driverProfile->fresh()->rejection_reason)->toBe('Licence photo unreadable');
});

it('approves a fleet owner, creating the fleet, and a rental owner', function () {
    $user = passenger();
    $kyc = app(KycService::class);

    api($user)->postJson('/api/v1/kyc/owner-profile', ['type' => 'fleet', 'business_name' => 'Karim Transport'])->assertCreated();
    api($user)->postJson('/api/v1/kyc/owner-profile', ['type' => 'rental'])->assertCreated();

    foreach ($user->ownerProfiles as $profile) {
        expect(fn () => $kyc->approveOwner($profile, null))->toThrow(ValidationException::class);
        document($profile, 'nid');
        $kyc->approveOwner($profile, null);
    }

    $user = $user->fresh();
    expect($user->hasRole('fleet_owner'))->toBeTrue()
        ->and($user->hasRole('rental_owner'))->toBeTrue()
        ->and(Fleet::where('owner_user_id', $user->id)->value('name'))->toBe('Karim Transport');
});

it('verifies vehicles: registration for motor vehicles, ownership proof for cycles', function () {
    $user = passenger();
    $kyc = app(KycService::class);

    $car = vehicle($user, 'car', status: 'pending');
    $car->documents()->delete();
    expect(fn () => $kyc->approveVehicle($car, null))->toThrow(ValidationException::class);
    document($car, 'registration');
    expect($kyc->approveVehicle($car, null)->status)->toBe('approved');

    $cycle = vehicle($user, 'cycle', status: 'pending');
    expect($kyc->approveVehicle($cycle, null)->status)->toBe('approved');
});

it('replaces an unapproved document when the same type is uploaded again', function () {
    Storage::fake('local');
    $user = passenger();

    foreach ([1, 2] as $i) {
        api($user)->post('/api/v1/kyc/documents', ['for' => 'user', 'type' => 'nid', 'file' => upload()], ['Accept' => 'application/json'])->assertCreated();
    }

    expect($user->documents()->count())->toBe(1);
});

it('rejects documents for a profile that does not exist and files of the wrong kind', function () {
    Storage::fake('local');
    $user = passenger();

    api($user)->post('/api/v1/kyc/documents', ['for' => 'driver_profile', 'type' => 'nid', 'file' => upload()], ['Accept' => 'application/json'])->assertStatus(422);
    api($user)->post('/api/v1/kyc/documents', [
        'for' => 'user', 'type' => 'nid', 'file' => UploadedFile::fake()->create('virus.exe', 10, 'application/octet-stream'),
    ], ['Accept' => 'application/json'])->assertStatus(422)->assertJsonValidationErrors('file');
});

it('suspends a driver and a vehicle when their documents expire', function () {
    [$driver, $car] = driver();
    $driver->driverProfile->documents()->where('type', 'driving_licence')->update(['expires_on' => '2026-11-10']);
    $car->documents()->update(['expires_on' => '2026-11-10']);

    $this->artisan('rideme:expire-documents')->assertSuccessful();

    expect($driver->fresh()->hasRole('driver'))->toBeFalse()
        ->and($driver->driverProfile->fresh()->status)->toBe('suspended')
        ->and($car->fresh()->status)->toBe('suspended');
});

it('records suspension of a user and signs them out', function () {
    $user = passenger();
    $user->createToken('phone');

    app(KycService::class)->suspendUser($user, null, 'Abusive behaviour');

    expect($user->fresh()->isActive())->toBeFalse()
        ->and($user->tokens()->count())->toBe(0)
        ->and(AuditLog::where('action', 'user.suspended')->exists())->toBeTrue();
});

it('registers vehicles with the right seats and seat labels', function () {
    $user = passenger();
    $bus = VehicleCategory::where('slug', 'bus')->first();
    $cycle = VehicleCategory::where('slug', 'cycle')->first();

    api($user)->postJson('/api/v1/vehicles', ['vehicle_category_id' => $bus->id, 'plate' => 'DHAKA-B-1111', 'model' => 'Hino AK', 'seats' => 36])
        ->assertCreated()->assertJsonPath('data.status', 'pending')->assertJsonCount(36, 'data.seat_labels')->assertJsonPath('data.seat_labels.4', 'B1');

    // Motor vehicles need a plate; cycles do not.
    api($user)->postJson('/api/v1/vehicles', ['vehicle_category_id' => $bus->id, 'model' => 'No plate'])->assertStatus(422);
    api($user)->postJson('/api/v1/vehicles', ['vehicle_category_id' => $cycle->id, 'model' => 'Phoenix'])->assertCreated()->assertJsonPath('data.seats', 0);

    api($user)->getJson('/api/v1/vehicles')->assertOk()->assertJsonCount(2, 'data');
});

it('lets only fleet owners add fleet vehicles and keeps other people out of a vehicle', function () {
    $car = VehicleCategory::where('slug', 'car')->first();
    $payload = ['vehicle_category_id' => $car->id, 'plate' => 'DHAKA-C-2222', 'model' => 'Axio', 'for_fleet' => true];

    api(passenger())->postJson('/api/v1/vehicles', $payload)->assertStatus(403);

    $owner = fleetOwner();
    $id = api($owner)->postJson('/api/v1/vehicles', $payload)->assertCreated()->json('data.id');
    expect(Vehicle::find($id)->fleet_id)->toBe($owner->fleet->id);

    api(passenger())->getJson("/api/v1/vehicles/{$id}")->assertStatus(403);
    api(passenger())->deleteJson("/api/v1/vehicles/{$id}")->assertStatus(403);
});

it('lets a fleet owner add verified drivers by phone and nobody else', function () {
    $owner = fleetOwner();
    [$hired] = driver('hired');
    $stranger = passenger();

    api($owner)->postJson('/api/v1/fleet/drivers', ['phone' => $hired->phone])->assertCreated();
    api($owner)->postJson('/api/v1/fleet/drivers', ['phone' => $stranger->phone])->assertStatus(422);
    api($owner)->getJson('/api/v1/fleet')->assertOk()->assertJsonCount(1, 'data.drivers');

    expect($owner->fleet->hasActiveDriver($hired->id))->toBeTrue();

    api($owner)->deleteJson("/api/v1/fleet/drivers/{$hired->id}")->assertNoContent();
    expect($owner->fleet->hasActiveDriver($hired->id))->toBeFalse();

    api($hired)->getJson('/api/v1/fleet')->assertStatus(403);
});
