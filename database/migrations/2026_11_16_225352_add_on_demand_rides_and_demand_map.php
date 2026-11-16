<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * On-demand rides (book a bike or car now), live driver presence, and map-based
 * route demand (passengers pin where they travel; admin can hand demand to drivers).
 * Money columns are whole paisa.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ride_pricings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vehicle_category_id')->unique()->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('base_fare');
            $table->unsignedBigInteger('per_km');
            $table->unsignedBigInteger('minimum_fare');
            $table->unsignedBigInteger('cancellation_fee')->default(0);
            $table->decimal('surge_multiplier', 4, 2)->default(1);
            $table->decimal('search_radius_km', 5, 1)->default(5);
            $table->unsignedSmallInteger('offer_seconds')->default(30);
            $table->unsignedSmallInteger('search_seconds')->default(120);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('driver_presences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('vehicle_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('is_online')->default(false)->index();
            $table->decimal('lat', 10, 7)->nullable();
            $table->decimal('lng', 10, 7)->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamps();
        });

        Schema::create('ride_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('passenger_id')->constrained('users');
            $table->foreignId('vehicle_category_id')->constrained();
            $table->foreignId('driver_id')->nullable()->constrained('users');
            $table->foreignId('vehicle_id')->nullable()->constrained();

            $table->string('pickup_label')->nullable();
            $table->decimal('pickup_lat', 10, 7);
            $table->decimal('pickup_lng', 10, 7);
            $table->string('dropoff_label')->nullable();
            $table->decimal('dropoff_lat', 10, 7);
            $table->decimal('dropoff_lng', 10, 7);
            $table->decimal('distance_km', 8, 2);

            $table->unsignedBigInteger('fare_estimate');
            $table->unsignedBigInteger('fare_final')->nullable();
            $table->unsignedBigInteger('commission')->default(0);
            $table->decimal('surge_multiplier', 4, 2)->default(1);
            $table->string('payment_method', 20);
            $table->string('payment_status', 20)->default('due');

            // searching, no_driver, accepted, arrived, in_progress, completed, cancelled
            $table->string('status', 20)->default('searching')->index();
            $table->string('start_code', 4);
            $table->timestamp('search_expires_at')->nullable();
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('arrived_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancelled_by', 20)->nullable();
            $table->string('cancel_reason')->nullable();
            $table->unsignedBigInteger('cancellation_fee')->default(0);
            $table->unsignedBigInteger('refunded_amount')->default(0);
            $table->timestamps();

            $table->index(['passenger_id', 'status']);
            $table->index(['driver_id', 'status']);
        });

        Schema::create('ride_offers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ride_request_id')->constrained()->cascadeOnDelete();
            $table->foreignId('driver_id')->constrained('users');
            $table->string('status', 20)->default('pending')->index(); // pending, accepted, declined, expired, taken
            $table->decimal('distance_km', 6, 2);
            $table->timestamp('expires_at');
            $table->timestamp('responded_at')->nullable();
            $table->timestamps();

            $table->unique(['ride_request_id', 'driver_id']);
        });

        Schema::table('commute_requests', function (Blueprint $table) {
            $table->string('purpose', 20)->default('office')->after('user_id'); // office, school, university, other
            $table->string('origin_label')->nullable()->after('destination_area_id');
            $table->decimal('origin_lat', 10, 7)->nullable()->after('origin_label');
            $table->decimal('origin_lng', 10, 7)->nullable()->after('origin_lat');
            $table->string('destination_label')->nullable()->after('origin_lng');
            $table->decimal('destination_lat', 10, 7)->nullable()->after('destination_label');
            $table->decimal('destination_lng', 10, 7)->nullable()->after('destination_lat');
        });

        Schema::create('demand_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('commute_request_id')->constrained()->cascadeOnDelete();
            $table->foreignId('driver_user_id')->constrained('users');
            $table->foreignId('assigned_by_admin_id')->nullable();
            $table->string('status', 20)->default('offered')->index(); // offered, fulfilled, declined
            $table->foreignId('route_plan_id')->nullable()->constrained()->nullOnDelete();
            $table->text('note')->nullable();
            $table->timestamps();

            $table->unique(['commute_request_id', 'driver_user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('demand_assignments');

        Schema::table('commute_requests', function (Blueprint $table) {
            $table->dropColumn(['purpose', 'origin_label', 'origin_lat', 'origin_lng', 'destination_label', 'destination_lat', 'destination_lng']);
        });

        Schema::dropIfExists('ride_offers');
        Schema::dropIfExists('ride_requests');
        Schema::dropIfExists('driver_presences');
        Schema::dropIfExists('ride_pricings');
    }
};
