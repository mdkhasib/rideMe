<?php

/*
| Business settings for RideME. Values that admins must change at runtime
| (fares, commission) will move to database tables; these are the defaults.
*/

return [

    'otp' => [
        'length' => 6,
        'ttl_minutes' => (int) env('OTP_TTL_MINUTES', 5),
        'max_attempts' => 5,
        // Sending limits per phone number. SMS costs money, so these also cap spend.
        'resend_seconds' => 60,
        'max_per_hour' => 5,
        // Return the code in the API response. Never honoured in production.
        'expose_code' => (bool) env('OTP_EXPOSE_CODE', false),
    ],

    'token' => [
        'ttl_days' => (int) env('API_TOKEN_TTL_DAYS', 60),
    ],

    'sms' => [
        // log = write the message to the log file (local development and tests).
        'driver' => env('SMS_DRIVER', 'log'),
    ],

    'admin' => [
        'email' => env('ADMIN_EMAIL'),
        'password' => env('ADMIN_PASSWORD'),
    ],

    // Password given to the sample accounts created by DemoSeeder (development only).
    'demo_password' => env('DEMO_PASSWORD'),

    'roles' => [
        // Guard "web": people who use the mobile app.
        'user' => ['passenger', 'driver', 'hired_driver', 'fleet_owner', 'rental_owner'],
        // Guard "admin": staff who use /admin.
        'admin' => ['super_admin', 'verifier', 'operations', 'finance', 'support'],
    ],

    'booking' => [
        'pickup_wait_minutes' => 3,
        'seat_hold_minutes' => 5,
        'cash_allowed' => (bool) env('RIDEME_CASH_ALLOWED', true),
    ],

    'commission' => [
        // Used when no commission rule exists for a service.
        'default_percent' => (float) env('RIDEME_COMMISSION_PERCENT', 10),
    ],

    // On-demand rides. Prices live in the admin-edited ride_pricings table.
    'ride' => [
        'min_distance_km' => 0.3,
        'max_distance_km' => 60,
        'offers_per_round' => 5,        // how many nearest drivers see a ride at once
        'cancel_grace_seconds' => 120,  // free cancellation after a driver accepts
    ],

    'trips' => [
        'horizon_days' => 30,          // how far ahead trips are put on sale
        'confirm_cutoff_hours' => 12,  // when a trip below its minimum seats is cancelled
        'road_factor' => 1.3,          // straight-line distance x this = estimated road distance
    ],

    // Extra limits by driver type. Fleet and professional drivers have none.
    'driver_rules' => [
        'office_owner' => ['max_seats' => 3, 'max_active_plans' => 2],
        'biker' => ['max_seats' => 1],
    ],

    // Largest discount a plan may give against paying day by day, in percent.
    'plan_max_discount' => ['weekly' => 15, 'monthly' => 25, 'yearly' => 35],
    'plan_days' => ['weekly' => 7, 'monthly' => 30, 'yearly' => 365],

    // Passenger cancellation: [hours before departure, refund percent], first match wins.
    'cancellation' => [
        'commute' => [[2, 100], [0, 0]],
        'bus' => [[2, 100], [0, 0]],
        'intercity' => [[24, 100], [6, 50], [0, 0]],
    ],

    'subscription' => [
        'skip_cutoff_hours' => 2,
        'max_skips' => ['weekly' => 1, 'monthly' => 4, 'yearly' => 48],
        'cancel_fee_percent' => 10,
    ],

    'rental' => [
        'late_fee_multiplier' => 1.5,
        'cancel_free_hours' => 24,
        'late_cancel_refund_percent' => 50,
    ],

    'payments' => [
        'driver' => env('PAYMENT_DRIVER', 'fake'),
        'webhook_secret' => env('PAYMENT_WEBHOOK_SECRET', 'change-me'),
        // Development only: top-ups are credited at once without waiting for the provider.
        'auto_capture' => (bool) env('PAYMENT_AUTO_CAPTURE', false),
    ],

    'maps' => [
        'driver' => env('MAPS_DRIVER', 'haversine'),
    ],

];
