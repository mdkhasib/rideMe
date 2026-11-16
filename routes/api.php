<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\BookingController;
use App\Http\Controllers\Api\V1\CommuteRequestController;
use App\Http\Controllers\Api\V1\DriverRideController;
use App\Http\Controllers\Api\V1\DriverTripController;
use App\Http\Controllers\Api\V1\FleetController;
use App\Http\Controllers\Api\V1\KycController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\ProfileController;
use App\Http\Controllers\Api\V1\ReferenceController;
use App\Http\Controllers\Api\V1\RentalBookingController;
use App\Http\Controllers\Api\V1\RentalListingController;
use App\Http\Controllers\Api\V1\RideController;
use App\Http\Controllers\Api\V1\RoutePlanController;
use App\Http\Controllers\Api\V1\SafetyController;
use App\Http\Controllers\Api\V1\SearchController;
use App\Http\Controllers\Api\V1\SubscriptionController;
use App\Http\Controllers\Api\V1\TripController;
use App\Http\Controllers\Api\V1\VehicleController;
use App\Http\Controllers\Api\V1\WalletController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {

    // ---- Public --------------------------------------------------------
    Route::prefix('auth/otp')->middleware('throttle:otp')->group(function () {
        Route::post('request', [AuthController::class, 'requestOtp']);
        Route::post('verify', [AuthController::class, 'verifyOtp']);
    });

    Route::post('webhooks/payment', [WalletController::class, 'webhook']);
    Route::get('track/{token}', [SafetyController::class, 'sharedTrip'])->middleware('throttle:60,1');

    // ---- Signed-in, active users --------------------------------------
    Route::middleware(['auth:sanctum', 'active', 'throttle:api'])->group(function () {
        Route::post('auth/logout', [AuthController::class, 'logout']);
        Route::post('auth/logout-all', [AuthController::class, 'logoutAll']);
        Route::get('me', [ProfileController::class, 'show']);
        Route::patch('me', [ProfileController::class, 'update']);

        // Reference data
        Route::get('cities', [ReferenceController::class, 'cities']);
        Route::get('pickup-points', [ReferenceController::class, 'pickupPoints']);
        Route::get('vehicle-categories', [ReferenceController::class, 'vehicleCategories']);
        Route::get('fare-rules', [ReferenceController::class, 'fareRules']);

        // Verification and vehicles (anyone may apply)
        Route::get('kyc', [KycController::class, 'status']);
        Route::post('kyc/driver-profile', [KycController::class, 'storeDriverProfile']);
        Route::post('kyc/owner-profile', [KycController::class, 'storeOwnerProfile']);
        Route::post('kyc/documents', [KycController::class, 'storeDocument']);
        Route::apiResource('vehicles', VehicleController::class)->only(['index', 'store', 'show', 'destroy']);

        // Passenger: demand, search, trips, bookings, subscriptions
        Route::get('commute-requests', [CommuteRequestController::class, 'index']);
        Route::post('commute-requests', [CommuteRequestController::class, 'store']);
        Route::delete('commute-requests/{commuteRequest}', [CommuteRequestController::class, 'destroy']);
        Route::get('commute-requests/{commuteRequest}/matches', [CommuteRequestController::class, 'matches']);

        Route::get('search/trips', [SearchController::class, 'trips']);
        Route::get('search/rentals', [SearchController::class, 'rentals']);

        Route::get('trips/{trip}', [TripController::class, 'show']);
        Route::get('trips/{trip}/track', [TripController::class, 'track']);
        Route::post('trips/{trip}/bookings', [BookingController::class, 'store']);

        Route::get('bookings', [BookingController::class, 'index']);
        Route::get('bookings/{booking}', [BookingController::class, 'show']);
        Route::post('bookings/{booking}/cancel', [BookingController::class, 'cancel']);
        Route::post('bookings/{booking}/share', [BookingController::class, 'share']);
        Route::post('bookings/{booking}/rating', [SafetyController::class, 'rateBooking']);

        Route::get('subscriptions', [SubscriptionController::class, 'index']);
        Route::post('subscriptions', [SubscriptionController::class, 'store']);
        Route::get('subscriptions/{subscription}', [SubscriptionController::class, 'show']);
        Route::post('subscriptions/{subscription}/bookings/{booking}/skip', [SubscriptionController::class, 'skip']);
        Route::post('subscriptions/{subscription}/cancel', [SubscriptionController::class, 'cancel']);

        // Rental
        Route::get('rental-listings/{rentalListing}', [RentalListingController::class, 'show']);
        Route::post('rental-listings/{rentalListing}/bookings', [RentalBookingController::class, 'store']);
        Route::get('rental-bookings', [RentalBookingController::class, 'index']);
        Route::get('rental-bookings/{rentalBooking}', [RentalBookingController::class, 'show']);
        Route::post('rental-bookings/{rentalBooking}/cancel', [RentalBookingController::class, 'cancel']);
        Route::post('rental-bookings/{rentalBooking}/accept', [RentalBookingController::class, 'accept']);
        Route::post('rental-bookings/{rentalBooking}/reject', [RentalBookingController::class, 'reject']);
        Route::post('rental-bookings/{rentalBooking}/hand-over', [RentalBookingController::class, 'handOver']);
        Route::post('rental-bookings/{rentalBooking}/take-back', [RentalBookingController::class, 'takeBack']);
        Route::post('rental-bookings/{rentalBooking}/claim', [RentalBookingController::class, 'claim']);
        Route::post('rental-bookings/{rentalBooking}/close', [RentalBookingController::class, 'close']);
        Route::post('rental-bookings/{rentalBooking}/rating', [SafetyController::class, 'rateRental']);

        Route::middleware('role:rental_owner')->group(function () {
            Route::get('my/rental-listings', [RentalListingController::class, 'index']);
            Route::post('rental-listings', [RentalListingController::class, 'store']);
            Route::patch('rental-listings/{rentalListing}', [RentalListingController::class, 'update']);
        });

        // On-demand rides: ask for a bike or car now
        Route::post('rides/estimate', [RideController::class, 'estimate']);
        Route::get('rides/current', [RideController::class, 'current']);
        Route::get('rides', [RideController::class, 'index']);
        Route::post('rides', [RideController::class, 'store']);
        Route::get('rides/{ride}', [RideController::class, 'show']);
        Route::post('rides/{ride}/cancel', [RideController::class, 'cancel']);
        Route::post('rides/{ride}/rating', [RideController::class, 'rate']);

        // Pins for the map: posted routes, passenger demand, drivers online
        Route::get('map', [RideController::class, 'map']);

        // Wallet
        Route::get('wallet', [WalletController::class, 'show']);
        Route::get('wallet/transactions', [WalletController::class, 'transactions']);
        Route::post('wallet/topup', [WalletController::class, 'topup']);
        Route::get('wallet/payouts', [WalletController::class, 'payouts']);
        Route::post('wallet/payouts', [WalletController::class, 'requestPayout']);

        // Safety and notifications
        Route::post('sos', [SafetyController::class, 'sos']);
        Route::post('reports', [SafetyController::class, 'report']);
        Route::get('notifications', [NotificationController::class, 'index']);
        Route::post('notifications/read', [NotificationController::class, 'markRead']);
        Route::post('devices', [NotificationController::class, 'registerDevice']);

        // ---- People who post routes: independent drivers and fleet owners
        Route::middleware('role:driver|fleet_owner')->group(function () {
            Route::get('demand', [CommuteRequestController::class, 'demand']);
            Route::get('route-plans', [RoutePlanController::class, 'index']);
            Route::post('route-plans', [RoutePlanController::class, 'store']);
            Route::get('route-plans/{routePlan}', [RoutePlanController::class, 'show']);
            Route::post('route-plans/{routePlan}/pause', [RoutePlanController::class, 'pause']);
            Route::post('route-plans/{routePlan}/resume', [RoutePlanController::class, 'resume']);
        });

        // ---- Independent drivers: on-demand rides and route requests ---
        Route::middleware('role:driver')->prefix('driver')->group(function () {
            Route::get('ride-state', [DriverRideController::class, 'state']);
            Route::post('online', [DriverRideController::class, 'online']);
            Route::post('offline', [DriverRideController::class, 'offline']);
            Route::post('location', [DriverRideController::class, 'location']);
            Route::post('offers/{offer}/accept', [DriverRideController::class, 'accept']);
            Route::post('offers/{offer}/decline', [DriverRideController::class, 'decline']);
            Route::get('rides', [DriverRideController::class, 'history']);
            Route::post('rides/{ride}/arrive', [DriverRideController::class, 'arrive']);
            Route::post('rides/{ride}/start', [DriverRideController::class, 'start']);
            Route::post('rides/{ride}/complete', [DriverRideController::class, 'complete']);
            Route::post('rides/{ride}/cancel', [DriverRideController::class, 'cancel']);
            Route::get('assignments', [DriverRideController::class, 'assignments']);
            Route::post('assignments/{assignment}/decline', [DriverRideController::class, 'declineAssignment']);
        });

        // ---- People who drive: independent and hired drivers ----------
        Route::middleware('role:driver|hired_driver')->prefix('driver')->group(function () {
            Route::get('trips', [DriverTripController::class, 'index']);
            Route::get('trips/{trip}', [DriverTripController::class, 'show']);
            Route::post('trips/{trip}/start', [DriverTripController::class, 'start']);
            Route::post('trips/{trip}/stops/{stop}/arrive', [DriverTripController::class, 'arrive']);
            Route::post('trips/{trip}/bookings/{booking}/board', [DriverTripController::class, 'board']);
            Route::post('trips/{trip}/bookings/{booking}/no-show', [DriverTripController::class, 'noShow']);
            Route::post('trips/{trip}/location', [DriverTripController::class, 'location']);
            Route::post('trips/{trip}/complete', [DriverTripController::class, 'complete']);
            Route::post('trips/{trip}/cancel', [DriverTripController::class, 'cancel']);
        });

        // ---- Fleet owners ---------------------------------------------
        Route::middleware('role:fleet_owner')->prefix('fleet')->group(function () {
            Route::get('/', [FleetController::class, 'show']);
            Route::post('drivers', [FleetController::class, 'addDriver']);
            Route::delete('drivers/{driver}', [FleetController::class, 'removeDriver']);
            Route::get('operations', [FleetController::class, 'operations']);
            Route::get('earnings', [FleetController::class, 'earnings']);
        });
    });
});
