<?php

namespace App\Models;

use Database\Factories\RideRequestFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;

/** One on-demand ride, from the passenger asking to the driver finishing. */
class RideRequest extends BaseModel
{
    /** @use HasFactory<RideRequestFactory> */
    use HasFactory;

    /** Statuses in which a driver is committed to the ride. */
    public const ACTIVE_STATUSES = ['accepted', 'arrived', 'in_progress'];

    protected $hidden = ['start_code'];

    protected function casts(): array
    {
        return [
            'pickup_lat' => 'float', 'pickup_lng' => 'float', 'dropoff_lat' => 'float', 'dropoff_lng' => 'float',
            'distance_km' => 'float', 'surge_multiplier' => 'float',
            'search_expires_at' => 'datetime', 'accepted_at' => 'datetime', 'arrived_at' => 'datetime',
            'started_at' => 'datetime', 'completed_at' => 'datetime', 'cancelled_at' => 'datetime',
        ];
    }

    public function passenger()
    {
        return $this->belongsTo(User::class, 'passenger_id');
    }

    public function driver()
    {
        return $this->belongsTo(User::class, 'driver_id');
    }

    public function vehicle()
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function category()
    {
        return $this->belongsTo(VehicleCategory::class, 'vehicle_category_id');
    }

    public function offers()
    {
        return $this->hasMany(RideOffer::class);
    }

    public function ratings()
    {
        return $this->morphMany(Rating::class, 'rateable');
    }

    public function isActive(): bool
    {
        return in_array($this->status, self::ACTIVE_STATUSES, true);
    }

    /** Still going: looking for a driver or with one. */
    public function isOpen(): bool
    {
        return $this->status === 'searching' || $this->isActive();
    }
}
