<?php

use App\Models\Device;
use App\Models\Payment;
use App\Models\Payout;
use App\Models\RentalBooking;
use App\Services\Notifier;
use App\Services\Payments\FakePaymentGateway;
use App\Services\PaymentService;
use App\Services\RentalService;
use Illuminate\Validation\ValidationException;

/** Ask to rent a listing through the API and return the RentalBooking. */
function rent($renter, $listing, string $mode = 'with_driver', string $from = '2026-11-18 10:00', string $to = '2026-11-18 15:00'): RentalBooking
{
    $id = api($renter)->postJson("/api/v1/rental-listings/{$listing->id}/bookings", ['mode' => $mode, 'starts_at' => $from, 'ends_at' => $to])
        ->assertCreated()->json('data.id');

    return RentalBooking::find($id);
}

it('lets a verified owner list a car within the admin price limits', function () {
    $owner = rentalOwner();
    $car = vehicle($owner, 'car');
    $payload = [
        'vehicle_id' => $car->id, 'city_id' => point('Gulshan 1 Circle')->area->city_id, 'mode' => 'both',
        'price_per_hour' => 30000, 'price_per_day' => 300000, 'deposit' => 500000, 'pickup_address' => 'Gulshan 1',
    ];

    api(passenger())->postJson('/api/v1/rental-listings', $payload)->assertStatus(403);
    api($owner)->postJson('/api/v1/rental-listings', ['price_per_hour' => 500000] + $payload)->assertStatus(422)->assertJsonValidationErrors('price_per_hour');
    api($owner)->postJson('/api/v1/rental-listings', ['price_per_day' => 100] + $payload)->assertStatus(422)->assertJsonValidationErrors('price_per_day');

    $id = api($owner)->postJson('/api/v1/rental-listings', $payload)->assertCreated()->assertJsonPath('data.status', 'active')->json('data.id');
    api($owner)->postJson('/api/v1/rental-listings', $payload)->assertStatus(422); // already listed

    api($owner)->patchJson("/api/v1/rental-listings/{$id}", ['price_per_hour' => 900000])->assertStatus(422);
    api($owner)->patchJson("/api/v1/rental-listings/{$id}", ['status' => 'paused'])->assertOk()->assertJsonPath('data.status', 'paused');
    api(rentalOwner())->patchJson("/api/v1/rental-listings/{$id}", ['status' => 'active'])->assertStatus(403);
    api($owner)->getJson('/api/v1/my/rental-listings')->assertOk()->assertJsonCount(1, 'data');
});

it('lists cycles for self-ride only and bikes either way', function () {
    $owner = rentalOwner();
    $cycle = vehicle($owner, 'cycle');
    $base = ['city_id' => point('Gulshan 1 Circle')->area->city_id, 'pickup_address' => 'Banani'];

    api($owner)->postJson('/api/v1/rental-listings', $base + ['vehicle_id' => $cycle->id, 'mode' => 'with_driver', 'price_per_hour' => 2000, 'price_per_day' => 10000])
        ->assertStatus(422)->assertJsonValidationErrors('mode');
    api($owner)->postJson('/api/v1/rental-listings', $base + ['vehicle_id' => $cycle->id, 'mode' => 'self_drive', 'price_per_hour' => 2000, 'price_per_day' => 10000])->assertCreated();
    api($owner)->postJson('/api/v1/rental-listings', $base + ['vehicle_id' => vehicle($owner, 'bike')->id, 'mode' => 'both', 'price_per_hour' => 8000, 'price_per_day' => 60000])->assertCreated();
});

it('finds rentals by city, type, mode and free dates, with a price quote', function () {
    $owner = rentalOwner();
    $car = listing($owner, 'car');
    listing($owner, 'cycle');
    $user = passenger();
    $city = $car->city_id;

    api($user)->getJson("/api/v1/search/rentals?city_id={$city}")->assertOk()->assertJsonCount(2, 'data');
    api($user)->getJson("/api/v1/search/rentals?city_id={$city}&category=cycle")->assertJsonCount(1, 'data');
    api($user)->getJson("/api/v1/search/rentals?city_id={$city}&mode=with_driver")->assertJsonCount(1, 'data');

    // 5 hours at 300 taka; 2 days at 3000 taka; a long day is capped at the daily price.
    $quote = fn (string $from, string $to) => api($user)->getJson("/api/v1/search/rentals?city_id={$city}&category=car&starts_at=".urlencode($from).'&ends_at='.urlencode($to))->json('data.0.quote');
    expect($quote('2026-11-18 10:00', '2026-11-18 15:00'))->toBe(150000)
        ->and($quote('2026-11-18 10:00', '2026-11-20 08:00'))->toBe(600000)
        ->and($quote('2026-11-18 06:00', '2026-11-18 22:00'))->toBe(300000);

    // Once booked and accepted, the car is not offered for overlapping dates.
    $booking = rent(passenger(700000), $car);
    api($owner)->postJson("/api/v1/rental-bookings/{$booking->id}/accept")->assertOk();
    api($user)->getJson("/api/v1/search/rentals?city_id={$city}&category=car&starts_at=".urlencode('2026-11-18 12:00').'&ends_at='.urlencode('2026-11-18 18:00'))->assertJsonCount(0, 'data');
});

it('runs a with-driver rental from request to settlement', function () {
    $owner = rentalOwner();
    $car = listing($owner, 'car');
    $renter = passenger(700000);

    $booking = rent($renter, $car); // 5 h = 1500 taka + 5000 deposit
    expect($booking->status)->toBe('requested')->and($booking->price)->toBe(150000)->and(balance($renter))->toBe(50000);

    // Phone numbers stay hidden until the owner accepts.
    expect(api($renter)->getJson("/api/v1/rental-bookings/{$booking->id}")->json('data.owner'))->not->toHaveKey('phone');
    api($renter)->postJson("/api/v1/rental-bookings/{$booking->id}/accept")->assertStatus(403);
    api($owner)->postJson("/api/v1/rental-bookings/{$booking->id}/accept")->assertOk()->assertJsonPath('data.status', 'accepted');
    api($renter)->getJson("/api/v1/rental-bookings/{$booking->id}")->assertJsonPath('data.owner.phone', $owner->phone);
    api(passenger())->getJson("/api/v1/rental-bookings/{$booking->id}")->assertStatus(403);

    $this->travelTo('2026-11-18 10:00:00');
    api($owner)->postJson("/api/v1/rental-bookings/{$booking->id}/hand-over", ['odometer_km' => 42000, 'fuel_percent' => 80])->assertOk()->assertJsonPath('data.status', 'active');
    $this->travelTo('2026-11-18 14:50:00');
    api($owner)->postJson("/api/v1/rental-bookings/{$booking->id}/take-back", ['odometer_km' => 42090, 'fuel_percent' => 60])->assertOk()
        ->assertJsonPath('data.status', 'returned')->assertJsonPath('data.late_fee', 0);

    api($owner)->postJson("/api/v1/rental-bookings/{$booking->id}/rating", ['stars' => 5])->assertStatus(422); // not closed yet
    api($owner)->postJson("/api/v1/rental-bookings/{$booking->id}/close")->assertOk()->assertJsonPath('data.status', 'closed');

    // Renter gets the whole deposit back; owner gets the rent less 12% commission.
    expect(balance($renter))->toBe(550000)->and(balance($owner))->toBe(132000)
        ->and($booking->handovers()->count())->toBe(2);

    api($renter)->postJson("/api/v1/rental-bookings/{$booking->id}/rating", ['stars' => 4])->assertCreated();
    api($owner)->postJson("/api/v1/rental-bookings/{$booking->id}/rating", ['stars' => 5])->assertCreated();
    expect((float) $owner->fresh()->rating_avg)->toBe(4.0);

    api($renter)->getJson('/api/v1/rental-bookings')->assertJsonCount(1, 'data');
    api($owner)->getJson('/api/v1/rental-bookings?as=owner')->assertJsonCount(1, 'data');
});

it('requires verified identity and licence for self-drive, but only identity for a cycle', function () {
    $owner = rentalOwner();
    $car = listing($owner, 'car');
    $cycle = listing($owner, 'cycle');
    $renter = passenger(900000);
    $ask = fn ($listing) => api($renter)->postJson("/api/v1/rental-listings/{$listing->id}/bookings", ['mode' => 'self_drive', 'starts_at' => '2026-11-18 10:00', 'ends_at' => '2026-11-18 12:00']);

    $ask($car)->assertStatus(422)->assertJsonValidationErrors('mode');   // no NID
    $ask($cycle)->assertStatus(422);

    document($renter, 'nid', 'pending');
    $ask($cycle)->assertStatus(422);                                      // uploaded but not approved
    $renter->documents()->update(['status' => 'approved']);

    $ask($cycle)->assertCreated();                                        // a cycle needs no licence
    $ask($car)->assertStatus(422)->assertJsonValidationErrors('mode');   // a car does

    document($renter, 'driving_licence', 'approved', '2026-11-01');       // expired
    $ask($car)->assertStatus(422);
    document($renter, 'driving_licence');
    $ask($car)->assertCreated();

    expect(balance($renter))->toBe(900000 - (4000 + 20000) - (60000 + 500000));
});

it('refunds a declined or early-cancelled request and blocks double booking', function () {
    $owner = rentalOwner();
    $car = listing($owner, 'car');
    $first = passenger(700000);
    $second = passenger(700000);
    $a = rent($first, $car);
    $b = rent($second, $car, from: '2026-11-18 12:00', to: '2026-11-18 16:00'); // overlapping request is allowed until one is accepted

    api($owner)->postJson("/api/v1/rental-bookings/{$a->id}/accept")->assertOk();
    api($owner)->postJson("/api/v1/rental-bookings/{$b->id}/accept")->assertStatus(422);
    api($owner)->postJson("/api/v1/rental-bookings/{$b->id}/reject")->assertOk()->assertJsonPath('data.status', 'rejected');
    expect(balance($second))->toBe(700000);

    api(passenger(700000))->postJson("/api/v1/rental-listings/{$car->id}/bookings", ['mode' => 'with_driver', 'starts_at' => '2026-11-18 14:00', 'ends_at' => '2026-11-18 18:00'])->assertStatus(422);
    api($owner)->postJson("/api/v1/rental-listings/{$car->id}/bookings", ['mode' => 'with_driver', 'starts_at' => '2026-11-19 14:00', 'ends_at' => '2026-11-19 18:00'])->assertStatus(422); // own car

    // More than 24 hours ahead: everything back.
    api($first)->postJson("/api/v1/rental-bookings/{$a->id}/cancel")->assertOk()->assertJsonPath('data.status', 'cancelled');
    expect(balance($first))->toBe(700000)->and(balance($owner))->toBe(0);
});

it('keeps half the rent for the owner on a late cancellation', function () {
    $owner = rentalOwner();
    $car = listing($owner, 'car');
    $renter = passenger(700000);
    $booking = rent($renter, $car);
    api($owner)->postJson("/api/v1/rental-bookings/{$booking->id}/accept")->assertOk();

    $this->travelTo('2026-11-18 04:00:00'); // six hours before
    api($renter)->postJson("/api/v1/rental-bookings/{$booking->id}/cancel")->assertOk();

    // Renter: deposit + half of 1500. Owner: the other half less 12%.
    expect(balance($renter))->toBe(50000 + 500000 + 75000)->and(balance($owner))->toBe(66000);
});

it('charges a late return and an approved damage claim against the deposit', function () {
    $owner = rentalOwner();
    $car = listing($owner, 'car');
    $renter = passenger(700000);
    $booking = rent($renter, $car, 'with_driver');
    $service = app(RentalService::class);
    api($owner)->postJson("/api/v1/rental-bookings/{$booking->id}/accept");

    $this->travelTo('2026-11-18 10:00:00');
    api($owner)->postJson("/api/v1/rental-bookings/{$booking->id}/hand-over")->assertOk();

    // Two hours late: 2 x 300 x 1.5 = 900 taka.
    $this->travelTo('2026-11-18 17:00:00');
    api($owner)->postJson("/api/v1/rental-bookings/{$booking->id}/take-back", ['notes' => 'Scratch on left door'])->assertOk()->assertJsonPath('data.late_fee', 90000);

    api($renter)->postJson("/api/v1/rental-bookings/{$booking->id}/claim", ['amount_claimed' => 100000, 'description' => 'x'])->assertStatus(403);
    api($owner)->postJson("/api/v1/rental-bookings/{$booking->id}/claim", ['amount_claimed' => 900000, 'description' => 'Too much'])->assertStatus(422);
    api($owner)->postJson("/api/v1/rental-bookings/{$booking->id}/claim", ['amount_claimed' => 200000, 'description' => 'Scratch on left door'])->assertCreated();
    api($owner)->postJson("/api/v1/rental-bookings/{$booking->id}/claim", ['amount_claimed' => 1000, 'description' => 'Again'])->assertStatus(422);

    // The owner cannot settle while the claim is open; the admin decides.
    api($owner)->postJson("/api/v1/rental-bookings/{$booking->id}/close")->assertStatus(422);
    $service->resolveClaim($booking->damageClaim, null, 120000);

    $booking->refresh();
    expect($booking->status)->toBe('closed')->and($booking->damage_deduction)->toBe(120000)
        ->and(balance($renter))->toBe(50000 + 500000 - 90000 - 120000)
        ->and(balance($owner))->toBe(132000 + 90000 + 120000);
});

// ---- Wallet --------------------------------------------------------------

it('credits a top-up only when the payment provider confirms it, and only once', function () {
    $user = passenger();

    $response = api($user)->postJson('/api/v1/wallet/topup', ['amount' => 50000])->assertCreated()->assertJsonPath('data.status', 'pending');
    expect($response->json('data.redirect_url'))->toContain('/pay/fake/')->and(balance($user))->toBe(0);

    $payment = Payment::sole();
    $body = json_encode(['provider_ref' => $payment->provider_ref, 'status' => 'paid']);
    $send = fn (string $signature) => $this->call('POST', '/api/v1/webhooks/payment', [], [], [], [
        'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_X_SIGNATURE' => $signature,
    ], $body);

    $send('forged')->assertStatus(401);
    expect(balance($user))->toBe(0);

    $send(FakePaymentGateway::sign($body))->assertOk();
    $send(FakePaymentGateway::sign($body))->assertOk(); // provider retries
    expect(balance($user))->toBe(50000)->and($payment->fresh()->status)->toBe('paid');

    api($user)->getJson('/api/v1/wallet')->assertOk()->assertJsonPath('data.balance', 50000);
    api($user)->getJson('/api/v1/wallet/transactions')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.type', 'topup');
});

it('marks a failed payment and rejects bad top-up amounts', function () {
    $user = passenger();
    api($user)->postJson('/api/v1/wallet/topup', ['amount' => 5])->assertStatus(422);
    api($user)->postJson('/api/v1/wallet/topup', ['amount' => 20000])->assertCreated();

    $body = json_encode(['provider_ref' => Payment::sole()->provider_ref, 'status' => 'failed']);
    $this->call('POST', '/api/v1/webhooks/payment', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_SIGNATURE' => FakePaymentGateway::sign($body)], $body)->assertOk();

    expect(Payment::sole()->status)->toBe('failed')->and(balance($user))->toBe(0);
});

it('credits at once in development mode but never in production', function () {
    config(['rideme.payments.auto_capture' => true]);
    $user = passenger();

    api($user)->postJson('/api/v1/wallet/topup', ['amount' => 30000])->assertCreated()->assertJsonPath('data.status', 'paid');
    expect(balance($user))->toBe(30000);

    app()->detectEnvironment(fn () => 'production');
    api($user)->postJson('/api/v1/wallet/topup', ['amount' => 30000])->assertCreated()->assertJsonPath('data.status', 'pending');
    expect(balance($user))->toBe(30000);
});

it('pays out earnings: money leaves on request and returns if the payout is rejected', function () {
    [$driver] = driver();
    fund($driver, 100000);
    $payments = app(PaymentService::class);

    api($driver)->postJson('/api/v1/wallet/payouts', ['amount' => 500000, 'method' => 'bkash', 'account' => '01700000000'])->assertStatus(422)->assertJsonValidationErrors('wallet');
    api($driver)->postJson('/api/v1/wallet/payouts', ['amount' => 60000, 'method' => 'bkash', 'account' => '01700000000'])->assertCreated()->assertJsonPath('data.status', 'requested');
    api($driver)->postJson('/api/v1/wallet/payouts', ['amount' => 30000, 'method' => 'bank', 'account' => 'AC-1'])->assertCreated();
    expect(balance($driver))->toBe(10000);

    [$first, $second] = Payout::orderBy('id')->get();
    $payments->processPayout($first, null, true);
    $payments->processPayout($second, null, false);

    expect(balance($driver))->toBe(40000)->and($first->fresh()->status)->toBe('paid')->and($second->fresh()->status)->toBe('rejected');
    expect(fn () => $payments->processPayout($first->fresh(), null, false))->toThrow(ValidationException::class);
    api($driver)->getJson('/api/v1/wallet/payouts')->assertOk()->assertJsonCount(2, 'data');
});

it('keeps notifications and devices per user', function () {
    $user = passenger();
    Notifier::send($user, 'test', 'Hello', 'A message');

    api($user)->getJson('/api/v1/notifications')->assertOk()->assertJsonPath('unread', 1)->assertJsonPath('data.0.title', 'Hello');
    api($user)->postJson('/api/v1/notifications/read')->assertNoContent();
    api($user)->getJson('/api/v1/notifications')->assertJsonPath('unread', 0);
    api(passenger())->getJson('/api/v1/notifications')->assertJsonCount(0, 'data');

    api($user)->postJson('/api/v1/devices', ['platform' => 'android', 'push_token' => 'abc123'])->assertNoContent();
    api($user)->postJson('/api/v1/devices', ['platform' => 'android', 'push_token' => 'abc123'])->assertNoContent();
    expect(Device::count())->toBe(1);
});
