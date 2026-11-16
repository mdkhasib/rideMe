<?php

use App\Models\ContactMessage;
use App\Services\BookingService;

it('serves every public page', function (string $path, string $text) {
    $this->get($path)->assertOk()->assertSee($text);
})->with([
    ['/', 'Your seat, your time,'],
    ['/services', 'Fare limits per kilometre'],
    ['/features', 'For passengers'],
    ['/about', 'A marketplace for fixed routes'],
    ['/contact', 'Send us a message'],
    ['/login', 'Sign in'],
    ['/register', 'Create your account'],
]);

it('shows live numbers and the fare estimator on the home page', function () {
    [$driver, $car] = driver();
    plan($driver, $car);

    $this->get('/')->assertOk()
        ->assertSee('Routes running')
        ->assertSee('counter(1)', false)          // one active route
        ->assertSee('Fare estimator')
        ->assertSee('Car — city commute')
        ->assertSee('Bashundhara, Dhaka');         // search box lists real areas
});

it('sends a guest who searches from the home page to sign in, then on to the results', function () {
    $from = point('Bashundhara Gate')->area_id;
    $to = point('Gulshan 1 Circle')->area_id;
    $url = "/app/rides?date=2026-11-16&from_area_id={$from}&to_area_id={$to}";

    $this->get($url)->assertRedirect('/login');

    $user = passenger();
    $this->post('/login', ['phone' => $user->phone, 'password' => 'password'])->assertRedirect($url);
});

it('stores a contact message and rejects an empty one', function () {
    $this->post('/contact', ['name' => 'Rafi', 'phone' => '01711111111', 'topic' => 'fleet', 'message' => 'I run twelve buses and want to join.'])
        ->assertRedirect()->assertSessionHas('success');

    expect(ContactMessage::sole())->topic->toBe('fleet')->status->toBe('new');

    $this->post('/contact', ['name' => 'Rafi', 'phone' => '017', 'topic' => 'nonsense', 'message' => 'short'])
        ->assertSessionHasErrors(['topic', 'message']);
    expect(ContactMessage::count())->toBe(1);
});

it('shows a shared trip to anyone with the link, without the driver phone number', function () {
    [$driver, $car] = driver();
    $plan = plan($driver, $car);
    $rider = passenger(10000, ['name' => 'Ayesha']);
    $booking = app(BookingService::class)->book($rider, tripOf($plan), stopIds($plan)[0], stopIds($plan)[2]);

    $location = web($rider)->post("/app/bookings/{$booking->id}/share")->assertSessionHas('share_url');
    $url = session('share_url');
    $this->app['auth']->forgetGuards();

    $this->get(parse_url($url, PHP_URL_PATH))->assertOk()
        ->assertSee('Ayesha is travelling on')->assertSee($car->plate)->assertDontSee($driver->phone);
    $this->get('/t/wrong-token')->assertNotFound();
});
