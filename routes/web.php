<?php

use App\Http\Controllers\Api\V1\DriverRideController as DriverRideApi;
use App\Http\Controllers\Api\V1\RideController as RideApi;
use App\Http\Controllers\Api\V1\SafetyController;
use App\Http\Controllers\Web\AccountController;
use App\Http\Controllers\Web\AuthController;
use App\Http\Controllers\Web\BookingController;
use App\Http\Controllers\Web\CommuteController;
use App\Http\Controllers\Web\DashboardController;
use App\Http\Controllers\Web\DriverConsoleController;
use App\Http\Controllers\Web\DriverController;
use App\Http\Controllers\Web\FleetController;
use App\Http\Controllers\Web\MapController;
use App\Http\Controllers\Web\OnDemandController;
use App\Http\Controllers\Web\PageController;
use App\Http\Controllers\Web\PlanController;
use App\Http\Controllers\Web\RentalController;
use App\Http\Controllers\Web\RideController;
use App\Http\Controllers\Web\RouteController;
use App\Http\Controllers\Web\WalletController;
use App\Models\AuditLog;
use App\Models\Document;
use App\Services\MapDataService;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

// ---- Public website ------------------------------------------------------
Route::get('/', [PageController::class, 'home'])->name('home');
Route::get('/features', [PageController::class, 'features'])->name('features');
Route::get('/services', [PageController::class, 'services'])->name('services');
Route::get('/about', [PageController::class, 'about'])->name('about');
Route::get('/contact', [PageController::class, 'contact'])->name('contact');
Route::post('/contact', [PageController::class, 'sendContact'])->middleware('throttle:5,1')->name('contact.send');

// Family follow-a-trip link; shows no personal details of other passengers.
Route::get('/t/{token}', fn (string $token, SafetyController $api) => view('pages.shared-trip', ['trip' => $api->sharedTrip($token)['data']]))
    ->middleware('throttle:60,1')->name('shared-trip');

// ---- Sign up and sign in -------------------------------------------------
Route::middleware('guest')->group(function () {
    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:10,1');
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::get('/verify-phone', [AuthController::class, 'showVerify'])->name('verify.show');
    Route::post('/verify-phone', [AuthController::class, 'verify'])->middleware('throttle:10,1')->name('verify.check');
    Route::post('/verify-phone/resend', [AuthController::class, 'resend'])->name('verify.resend');
});

// ---- Signed-in area ------------------------------------------------------
Route::middleware(['auth', 'active', 'phone.verified'])->prefix('app')->name('app.')->group(function () {
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');

    // On-demand rides: book a bike or car now
    Route::get('/ride', [OnDemandController::class, 'index'])->name('ride');
    Route::post('/ride', [OnDemandController::class, 'store'])->name('ride.store');
    Route::get('/ride-history', [OnDemandController::class, 'history'])->name('ride.history');
    Route::get('/ride/{ride}', [OnDemandController::class, 'show'])->name('ride.show');

    // Posted driver routes and passenger demand on a map
    Route::get('/map', [MapController::class, 'index'])->name('map');

    // JSON for the live pages. These are the same controllers the mobile app calls under /api/v1.
    Route::prefix('live')->name('live.')->group(function () {
        Route::post('rides/estimate', [RideApi::class, 'estimate'])->name('estimate');
        Route::get('map', [RideApi::class, 'map'])->name('map');
        Route::get('rides/{ride}', [RideApi::class, 'show'])->name('rides.show');
        Route::post('rides/{ride}/cancel', [RideApi::class, 'cancel'])->name('rides.cancel');
        Route::post('rides/{ride}/rating', [RideApi::class, 'rate'])->name('rides.rate');

        Route::middleware('role:driver')->prefix('driver')->name('driver.')->group(function () {
            Route::get('state', [DriverRideApi::class, 'state'])->name('state');
            Route::post('online', [DriverRideApi::class, 'online'])->name('online');
            Route::post('offline', [DriverRideApi::class, 'offline'])->name('offline');
            Route::post('location', [DriverRideApi::class, 'location'])->name('location');
            Route::post('offers/{offer}/accept', [DriverRideApi::class, 'accept'])->name('accept');
            Route::post('offers/{offer}/decline', [DriverRideApi::class, 'decline'])->name('decline');
            Route::post('rides/{ride}/arrive', [DriverRideApi::class, 'arrive'])->name('arrive');
            Route::post('rides/{ride}/start', [DriverRideApi::class, 'start'])->name('start');
            Route::post('rides/{ride}/complete', [DriverRideApi::class, 'complete'])->name('complete');
            Route::post('rides/{ride}/cancel', [DriverRideApi::class, 'cancel'])->name('cancel');
            Route::post('assignments/{assignment}/decline', [DriverRideApi::class, 'declineAssignment'])->name('assignment.decline');
        });
    });

    // Rides
    Route::get('/rides', [RideController::class, 'search'])->name('rides.search');
    Route::get('/trips/{trip}', [RideController::class, 'trip'])->name('rides.trip');
    Route::post('/trips/{trip}/book', [RideController::class, 'book'])->name('rides.book');

    Route::get('/bookings', [BookingController::class, 'index'])->name('bookings.index');
    Route::get('/bookings/{booking}', [BookingController::class, 'show'])->name('bookings.show');
    Route::post('/bookings/{booking}/cancel', [BookingController::class, 'cancel'])->name('bookings.cancel');
    Route::post('/bookings/{booking}/share', [BookingController::class, 'share'])->name('bookings.share');
    Route::post('/bookings/{booking}/rate', [BookingController::class, 'rate'])->name('bookings.rate');

    Route::get('/plans', [PlanController::class, 'index'])->name('plans.index');
    Route::post('/plans', [PlanController::class, 'store'])->name('plans.store');
    Route::post('/plans/{subscription}/skip/{booking}', [PlanController::class, 'skip'])->name('plans.skip');
    Route::post('/plans/{subscription}/cancel', [PlanController::class, 'cancel'])->name('plans.cancel');

    Route::get('/commute', [CommuteController::class, 'index'])->name('commute.index');
    Route::post('/commute', [CommuteController::class, 'store'])->name('commute.store');
    Route::delete('/commute/{commuteRequest}', [CommuteController::class, 'destroy'])->name('commute.destroy');

    // Rentals (renter side)
    Route::get('/rentals', [RentalController::class, 'search'])->name('rentals.search');
    Route::get('/rentals/{rentalListing}', [RentalController::class, 'show'])->name('rentals.show');
    Route::post('/rentals/{rentalListing}/request', [RentalController::class, 'request'])->name('rentals.request');
    Route::get('/my-rentals', [RentalController::class, 'mine'])->name('rentals.mine');
    Route::post('/rental-bookings/{rentalBooking}/{action}', [RentalController::class, 'act'])
        ->whereIn('action', ['cancel', 'accept', 'reject', 'hand-over', 'take-back', 'close', 'claim', 'rate'])->name('rentals.act');

    // Money, account, safety
    Route::get('/wallet', [WalletController::class, 'index'])->name('wallet');
    Route::post('/wallet/topup', [WalletController::class, 'topup'])->name('wallet.topup');
    Route::post('/wallet/payout', [WalletController::class, 'payout'])->name('wallet.payout');

    Route::get('/account', [AccountController::class, 'edit'])->name('account');
    Route::patch('/account', [AccountController::class, 'update'])->name('account.update');
    Route::get('/notifications', [AccountController::class, 'notifications'])->name('notifications');
    Route::post('/sos', [AccountController::class, 'sos'])->name('sos');

    // Applying to drive or to list vehicles
    Route::get('/verification', [AccountController::class, 'verification'])->name('verification');
    Route::post('/verification/driver', [AccountController::class, 'storeDriverProfile'])->name('verification.driver');
    Route::post('/verification/owner', [AccountController::class, 'storeOwnerProfile'])->name('verification.owner');
    Route::post('/verification/documents', [AccountController::class, 'storeDocument'])->name('verification.documents');
    Route::post('/verification/vehicles', [AccountController::class, 'storeVehicle'])->name('verification.vehicles');

    // Independent drivers: the on-demand console
    Route::get('/driver/console', [DriverConsoleController::class, 'index'])->middleware('role:driver')->name('driver.console');

    // People who drive
    Route::middleware('role:driver|hired_driver')->prefix('driver')->name('driver.')->group(function () {
        Route::get('/trips', [DriverController::class, 'trips'])->name('trips');
        Route::get('/trips/{trip}', [DriverController::class, 'trip'])->name('trip');
        Route::post('/trips/{trip}/stops/{stop}/arrive', [DriverController::class, 'arrive'])->name('arrive');
        Route::post('/trips/{trip}/bookings/{booking}/board', [DriverController::class, 'board'])->name('board');
        Route::post('/trips/{trip}/bookings/{booking}/no-show', [DriverController::class, 'noShow'])->name('no-show');
        Route::post('/trips/{trip}/{action}', [DriverController::class, 'act'])->whereIn('action', ['start', 'complete', 'cancel', 'location'])->name('act');
    });

    // People who post routes
    Route::middleware('role:driver|fleet_owner')->group(function () {
        Route::get('/routes', [RouteController::class, 'index'])->name('routes.index');
        Route::get('/routes/create', [RouteController::class, 'create'])->name('routes.create');
        Route::post('/routes', [RouteController::class, 'store'])->name('routes.store');
        Route::post('/routes/{routePlan}/toggle', [RouteController::class, 'toggle'])->name('routes.toggle');
        Route::get('/demand', [RouteController::class, 'demand'])->name('demand');
    });

    Route::middleware('role:fleet_owner')->group(function () {
        Route::get('/fleet', [FleetController::class, 'index'])->name('fleet');
        Route::post('/fleet/drivers', [FleetController::class, 'addDriver'])->name('fleet.drivers.add');
        Route::delete('/fleet/drivers/{driver}', [FleetController::class, 'removeDriver'])->name('fleet.drivers.remove');
    });

    Route::middleware('role:rental_owner')->group(function () {
        Route::get('/listings', [RentalController::class, 'listings'])->name('listings');
        Route::post('/listings', [RentalController::class, 'storeListing'])->name('listings.store');
        Route::post('/listings/{rentalListing}/toggle', [RentalController::class, 'toggleListing'])->name('listings.toggle');
        Route::get('/rental-requests', [RentalController::class, 'requests'])->name('rental-requests');
    });
});

// ---- Admin: private documents -------------------------------------------
// Only a signed-in verifier can open an identity document, and each view is logged.
Route::get('/admin/documents/{document}/file', function (Document $document) {
    $admin = auth('admin')->user();
    abort_unless($admin?->hasAnyRole(['super_admin', 'verifier']), 403);
    abort_unless(Storage::disk('local')->exists($document->file_path), 404);

    AuditLog::record($admin, 'document.viewed', $document);

    return Storage::disk('local')->response($document->file_path);
})->middleware('auth:admin')->name('admin.documents.file');

// ---- Admin: live map data ------------------------------------------------
Route::get('/admin/live-map/data', function (MapDataService $map) {
    abort_unless(auth('admin')->user()->hasAnyRole(['super_admin', 'operations', 'support']), 403);

    return response()->json($map->adminData());
})->middleware('auth:admin')->name('admin.live-map.data');
