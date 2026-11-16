<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * All RideME domain tables. Money columns are whole paisa (1 taka = 100 paisa).
 */
return new class extends Migration
{
    public function up(): void
    {
        // ---- Geography -------------------------------------------------
        Schema::create('cities', function (Blueprint $t) {
            $t->id();
            $t->string('name')->unique();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('areas', function (Blueprint $t) {
            $t->id();
            $t->foreignId('city_id')->constrained()->cascadeOnDelete();
            $t->string('name');
            $t->timestamps();
            $t->unique(['city_id', 'name']);
        });

        Schema::create('pickup_points', function (Blueprint $t) {
            $t->id();
            $t->foreignId('area_id')->constrained()->cascadeOnDelete();
            $t->string('name');
            $t->decimal('lat', 10, 7);
            $t->decimal('lng', 10, 7);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        // ---- Vehicles and fares ---------------------------------------
        Schema::create('vehicle_categories', function (Blueprint $t) {
            $t->id();
            $t->string('slug')->unique(); // car, bike, microbus, bus, cycle
            $t->string('name');
            $t->unsignedSmallInteger('default_seats')->default(1);
            $t->boolean('requires_licence')->default(true);
            $t->boolean('carries_passengers')->default(true);
            $t->boolean('seat_selection')->default(false);
            $t->timestamps();
        });

        Schema::create('vehicle_classes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('vehicle_category_id')->constrained()->cascadeOnDelete();
            $t->string('slug');
            $t->string('name');
            $t->timestamps();
            $t->unique(['vehicle_category_id', 'slug']);
        });

        Schema::create('fare_rules', function (Blueprint $t) {
            $t->id();
            $t->foreignId('vehicle_category_id')->constrained()->cascadeOnDelete();
            $t->foreignId('vehicle_class_id')->nullable()->constrained()->nullOnDelete();
            $t->string('service_type', 20); // commute, bus, intercity, rental
            $t->string('driver_type', 20)->nullable(); // null = any
            $t->unsignedBigInteger('min_per_km')->nullable();
            $t->unsignedBigInteger('max_per_km')->nullable();
            $t->unsignedBigInteger('min_per_hour')->nullable();
            $t->unsignedBigInteger('max_per_hour')->nullable();
            $t->unsignedBigInteger('min_per_day')->nullable();
            $t->unsignedBigInteger('max_per_day')->nullable();
            $t->date('effective_from');
            $t->timestamps();
            $t->index(['vehicle_category_id', 'service_type', 'effective_from']);
        });

        Schema::create('commission_rules', function (Blueprint $t) {
            $t->id();
            $t->string('service_type', 20)->unique();
            $t->decimal('percent', 5, 2);
            $t->timestamps();
        });

        // ---- Verification ----------------------------------------------
        Schema::create('driver_profiles', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $t->string('driver_type', 20); // professional, office_owner, biker, hired
            $t->string('status', 20)->default('pending')->index();
            $t->string('rejection_reason')->nullable();
            $t->decimal('punctuality_score', 5, 2)->default(100);
            $t->unsignedInteger('trips_completed')->default(0);
            $t->unsignedInteger('trips_on_time')->default(0);
            $t->unsignedInteger('cancellations')->default(0);
            $t->foreignId('reviewed_by_admin_id')->nullable();
            $t->timestamp('reviewed_at')->nullable();
            $t->timestamps();
        });

        Schema::create('owner_profiles', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('type', 20); // fleet, rental
            $t->string('business_name')->nullable();
            $t->string('status', 20)->default('pending')->index();
            $t->string('rejection_reason')->nullable();
            $t->foreignId('reviewed_by_admin_id')->nullable();
            $t->timestamp('reviewed_at')->nullable();
            $t->timestamps();
            $t->unique(['user_id', 'type']);
        });

        Schema::create('fleets', function (Blueprint $t) {
            $t->id();
            $t->foreignId('owner_user_id')->unique()->constrained('users')->cascadeOnDelete();
            $t->string('name');
            $t->timestamps();
        });

        Schema::create('fleet_drivers', function (Blueprint $t) {
            $t->id();
            $t->foreignId('fleet_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('status', 20)->default('active');
            $t->timestamps();
            $t->unique(['fleet_id', 'user_id']);
        });

        Schema::create('vehicles', function (Blueprint $t) {
            $t->id();
            $t->foreignId('owner_user_id')->constrained('users')->cascadeOnDelete();
            $t->foreignId('fleet_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('vehicle_category_id')->constrained();
            $t->foreignId('vehicle_class_id')->nullable()->constrained()->nullOnDelete();
            $t->string('plate', 40)->nullable()->unique();
            $t->string('model');
            $t->string('colour', 40)->nullable();
            $t->unsignedSmallInteger('seats')->default(1); // passenger seats
            $t->json('seat_labels')->nullable();
            $t->string('status', 20)->default('pending')->index();
            $t->string('rejection_reason')->nullable();
            $t->foreignId('reviewed_by_admin_id')->nullable();
            $t->timestamp('reviewed_at')->nullable();
            $t->timestamps();
        });

        Schema::create('documents', function (Blueprint $t) {
            $t->id();
            $t->morphs('documentable'); // User, DriverProfile, OwnerProfile, Vehicle
            $t->string('type', 30); // nid, passport, driving_licence, registration, fitness, tax_token, insurance, route_permit, ownership_proof
            $t->string('number')->nullable();
            $t->string('file_path');
            $t->date('expires_on')->nullable();
            $t->string('status', 20)->default('pending')->index();
            $t->string('rejection_reason')->nullable();
            $t->foreignId('reviewed_by_admin_id')->nullable();
            $t->timestamp('reviewed_at')->nullable();
            $t->timestamps();
        });

        // ---- Demand and supply -----------------------------------------
        Schema::create('commute_requests', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('origin_area_id')->constrained('areas');
            $t->foreignId('destination_area_id')->constrained('areas');
            $t->time('arrive_by');
            $t->json('days_of_week');
            $t->unsignedBigInteger('max_fare')->nullable();
            $t->boolean('women_only')->default(false);
            $t->string('status', 20)->default('open')->index();
            $t->timestamps();
        });

        Schema::create('route_plans', function (Blueprint $t) {
            $t->id();
            $t->foreignId('owner_user_id')->constrained('users')->cascadeOnDelete(); // who earns
            $t->foreignId('fleet_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('driver_user_id')->constrained('users');
            $t->foreignId('vehicle_id')->constrained();
            $t->string('service_type', 20)->index(); // commute, bus, intercity
            $t->string('driver_type', 20); // professional, office_owner, biker
            $t->string('title');
            $t->json('days_of_week');
            $t->date('start_date');
            $t->date('end_date')->nullable();
            $t->time('departure_time');
            $t->unsignedSmallInteger('arrival_window_minutes')->default(15);
            $t->decimal('distance_km', 8, 2);
            $t->unsignedSmallInteger('seats_offered');
            $t->unsignedBigInteger('fare_per_seat');
            $t->unsignedSmallInteger('min_seats_to_confirm')->default(1);
            $t->boolean('women_only')->default(false);
            $t->unsignedBigInteger('weekly_price')->nullable();
            $t->unsignedBigInteger('monthly_price')->nullable();
            $t->unsignedBigInteger('yearly_price')->nullable();
            $t->unsignedSmallInteger('luggage_kg_included')->default(0);
            $t->unsignedBigInteger('extra_luggage_fee_per_kg')->default(0);
            $t->string('status', 20)->default('active')->index();
            $t->timestamps();
        });

        Schema::create('route_stops', function (Blueprint $t) {
            $t->id();
            $t->foreignId('route_plan_id')->constrained()->cascadeOnDelete();
            $t->foreignId('pickup_point_id')->constrained();
            $t->unsignedSmallInteger('sequence');
            $t->unsignedSmallInteger('offset_minutes')->default(0);
            $t->decimal('distance_from_start_km', 8, 2)->default(0);
            $t->timestamps();
            $t->unique(['route_plan_id', 'sequence']);
        });

        Schema::create('trips', function (Blueprint $t) {
            $t->id();
            $t->foreignId('route_plan_id')->constrained()->cascadeOnDelete();
            $t->foreignId('driver_user_id')->constrained('users');
            $t->foreignId('vehicle_id')->constrained();
            $t->date('date');
            $t->dateTime('departure_at')->index();
            $t->string('status', 20)->default('scheduled')->index(); // scheduled, confirmed, in_progress, completed, cancelled
            $t->unsignedSmallInteger('seats_total');
            $t->unsignedSmallInteger('seats_booked')->default(0);
            $t->timestamp('started_at')->nullable();
            $t->timestamp('completed_at')->nullable();
            $t->boolean('arrived_on_time')->nullable();
            $t->string('cancel_reason')->nullable();
            $t->timestamps();
            $t->unique(['route_plan_id', 'date']);
        });

        Schema::create('trip_stop_arrivals', function (Blueprint $t) {
            $t->id();
            $t->foreignId('trip_id')->constrained()->cascadeOnDelete();
            $t->foreignId('route_stop_id')->constrained()->cascadeOnDelete();
            $t->timestamp('arrived_at');
            $t->unique(['trip_id', 'route_stop_id']);
        });

        Schema::create('trip_locations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('trip_id')->constrained()->cascadeOnDelete();
            $t->decimal('lat', 10, 7);
            $t->decimal('lng', 10, 7);
            $t->timestamp('recorded_at')->index();
        });

        // ---- Subscriptions and bookings --------------------------------
        Schema::create('subscriptions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('route_plan_id')->constrained();
            $t->foreignId('from_stop_id')->constrained('route_stops');
            $t->foreignId('to_stop_id')->constrained('route_stops');
            $t->string('period', 10); // weekly, monthly, yearly
            $t->date('starts_on');
            $t->date('ends_on');
            $t->unsignedBigInteger('price');
            $t->unsignedBigInteger('per_trip_value');
            $t->unsignedSmallInteger('skips_used')->default(0);
            $t->boolean('auto_renew')->default(false);
            $t->string('status', 20)->default('active')->index(); // active, cancelled, expired
            $t->timestamps();
        });

        Schema::create('bookings', function (Blueprint $t) {
            $t->id();
            $t->foreignId('trip_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained();
            $t->foreignId('subscription_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('from_stop_id')->constrained('route_stops');
            $t->foreignId('to_stop_id')->constrained('route_stops');
            $t->unsignedSmallInteger('seats')->default(1);
            $t->unsignedSmallInteger('luggage_kg')->default(0);
            $t->unsignedBigInteger('fare_total');
            $t->unsignedBigInteger('commission');
            $t->string('status', 20)->default('confirmed')->index(); // confirmed, boarded, completed, no_show, cancelled
            $t->string('cancelled_by', 20)->nullable(); // passenger, driver, system
            $t->string('payment_method', 20); // wallet, cash, subscription
            $t->string('payment_status', 20); // paid, due, refunded
            $t->unsignedBigInteger('refunded_amount')->default(0);
            $t->string('boarding_code', 6);
            $t->uuid('ticket_code')->unique();
            $t->string('share_token', 40)->nullable()->unique();
            $t->timestamp('boarded_at')->nullable();
            $t->timestamp('cancelled_at')->nullable();
            $t->timestamps();
            $t->index(['user_id', 'status']);
        });

        Schema::create('booking_seats', function (Blueprint $t) {
            $t->id();
            $t->foreignId('trip_id')->constrained()->cascadeOnDelete();
            $t->foreignId('booking_id')->constrained()->cascadeOnDelete();
            $t->string('seat_label', 10);
            // The database itself refuses to sell one seat twice.
            $t->unique(['trip_id', 'seat_label']);
        });

        // ---- Rental -----------------------------------------------------
        Schema::create('rental_listings', function (Blueprint $t) {
            $t->id();
            $t->foreignId('owner_user_id')->constrained('users')->cascadeOnDelete();
            $t->foreignId('vehicle_id')->unique()->constrained();
            $t->foreignId('city_id')->constrained();
            $t->string('mode', 20); // with_driver, self_drive, both
            $t->unsignedBigInteger('price_per_hour');
            $t->unsignedBigInteger('price_per_day');
            $t->unsignedBigInteger('deposit')->default(0);
            $t->string('pickup_address');
            $t->text('rules')->nullable();
            $t->string('status', 20)->default('active')->index();
            $t->timestamps();
        });

        Schema::create('rental_bookings', function (Blueprint $t) {
            $t->id();
            $t->foreignId('rental_listing_id')->constrained();
            $t->foreignId('user_id')->constrained();
            $t->string('mode', 20); // with_driver, self_drive
            $t->dateTime('starts_at');
            $t->dateTime('ends_at');
            $t->unsignedBigInteger('price');
            $t->unsignedBigInteger('deposit');
            $t->unsignedBigInteger('commission');
            $t->unsignedBigInteger('late_fee')->default(0);
            $t->unsignedBigInteger('damage_deduction')->default(0);
            // requested, accepted, rejected, active, returned, closed, cancelled
            $t->string('status', 20)->default('requested')->index();
            $t->timestamp('picked_up_at')->nullable();
            $t->timestamp('returned_at')->nullable();
            $t->timestamps();
        });

        Schema::create('rental_handovers', function (Blueprint $t) {
            $t->id();
            $t->foreignId('rental_booking_id')->constrained()->cascadeOnDelete();
            $t->string('type', 10); // pickup, return
            $t->unsignedInteger('odometer_km')->nullable();
            $t->unsignedTinyInteger('fuel_percent')->nullable();
            $t->text('notes')->nullable();
            $t->json('photos')->nullable();
            $t->foreignId('recorded_by_user_id')->constrained('users');
            $t->timestamps();
            $t->unique(['rental_booking_id', 'type']);
        });

        Schema::create('damage_claims', function (Blueprint $t) {
            $t->id();
            $t->foreignId('rental_booking_id')->unique()->constrained()->cascadeOnDelete();
            $t->unsignedBigInteger('amount_claimed');
            $t->unsignedBigInteger('amount_approved')->nullable();
            $t->text('description');
            $t->json('photos')->nullable();
            $t->string('status', 20)->default('open')->index(); // open, approved, rejected
            $t->foreignId('resolved_by_admin_id')->nullable();
            $t->timestamp('resolved_at')->nullable();
            $t->timestamps();
        });

        // ---- Money ------------------------------------------------------
        Schema::create('wallets', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $t->bigInteger('balance')->default(0); // may go negative for commission owed on cash trips
            $t->timestamps();
        });

        Schema::create('wallet_transactions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('wallet_id')->constrained()->cascadeOnDelete();
            $t->string('type', 30)->index();
            $t->bigInteger('amount'); // positive = credit, negative = debit
            $t->bigInteger('balance_after');
            $t->nullableMorphs('reference');
            $t->string('description')->nullable();
            $t->timestamps();
        });

        Schema::create('payments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained();
            $t->unsignedBigInteger('amount');
            $t->string('provider', 30);
            $t->string('provider_ref')->unique();
            $t->string('purpose', 20)->default('topup');
            $t->string('status', 20)->default('pending')->index(); // pending, paid, failed
            $t->timestamp('paid_at')->nullable();
            $t->timestamps();
        });

        Schema::create('payouts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained();
            $t->unsignedBigInteger('amount');
            $t->string('method', 20); // bkash, nagad, bank
            $t->string('account');
            $t->string('status', 20)->default('requested')->index(); // requested, paid, rejected
            $t->foreignId('processed_by_admin_id')->nullable();
            $t->timestamp('processed_at')->nullable();
            $t->timestamps();
        });

        // ---- Safety and system -----------------------------------------
        Schema::create('ratings', function (Blueprint $t) {
            $t->id();
            $t->morphs('rateable'); // Booking or RentalBooking
            $t->foreignId('from_user_id')->constrained('users');
            $t->foreignId('to_user_id')->constrained('users');
            $t->unsignedTinyInteger('stars');
            $t->text('comment')->nullable();
            $t->timestamps();
            $t->unique(['rateable_type', 'rateable_id', 'from_user_id']);
        });

        Schema::create('sos_alerts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained();
            $t->foreignId('trip_id')->nullable()->constrained()->nullOnDelete();
            $t->decimal('lat', 10, 7)->nullable();
            $t->decimal('lng', 10, 7)->nullable();
            $t->string('status', 20)->default('open')->index(); // open, resolved
            $t->text('note')->nullable();
            $t->timestamps();
        });

        Schema::create('reports', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained();
            $t->morphs('subject'); // Booking, RentalBooking, User
            $t->string('reason');
            $t->text('details')->nullable();
            $t->string('status', 20)->default('open')->index(); // open, resolved
            $t->text('resolution')->nullable();
            $t->timestamps();
        });

        Schema::create('devices', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('platform', 10); // android, ios, web
            $t->string('push_token', 512);
            $t->timestamps();
        });

        Schema::create('audit_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('admin_id')->nullable();
            $t->string('action');
            $t->nullableMorphs('subject');
            $t->json('meta')->nullable();
            $t->timestamps();
        });

        Schema::create('notifications', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->string('type');
            $t->morphs('notifiable');
            $t->text('data');
            $t->timestamp('read_at')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach ([
            'notifications', 'audit_logs', 'devices', 'reports', 'sos_alerts', 'ratings', 'payouts', 'payments',
            'wallet_transactions', 'wallets', 'damage_claims', 'rental_handovers', 'rental_bookings', 'rental_listings',
            'booking_seats', 'bookings', 'subscriptions', 'trip_locations', 'trip_stop_arrivals', 'trips', 'route_stops',
            'route_plans', 'commute_requests', 'documents', 'vehicles', 'fleet_drivers', 'fleets', 'owner_profiles',
            'driver_profiles', 'commission_rules', 'fare_rules', 'vehicle_classes', 'vehicle_categories',
            'pickup_points', 'areas', 'cities',
        ] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
