<?php

namespace App\Models;

class Trip extends BaseModel
{
    protected function casts(): array
    {
        return [
            'date' => 'date:Y-m-d', 'departure_at' => 'datetime', 'started_at' => 'datetime',
            'completed_at' => 'datetime', 'arrived_on_time' => 'boolean',
        ];
    }

    public function routePlan()
    {
        return $this->belongsTo(RoutePlan::class);
    }

    public function driver()
    {
        return $this->belongsTo(User::class, 'driver_user_id');
    }

    public function vehicle()
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function bookings()
    {
        return $this->hasMany(Booking::class);
    }

    public function bookingSeats()
    {
        return $this->hasMany(BookingSeat::class);
    }

    public function arrivals()
    {
        return $this->hasMany(TripStopArrival::class);
    }

    public function locations()
    {
        return $this->hasMany(TripLocation::class);
    }

    public function isOpenForBooking(): bool
    {
        return in_array($this->status, ['scheduled', 'confirmed'], true) && $this->departure_at->isFuture();
    }

    public function seatsLeft(): int
    {
        return max(0, $this->seats_total - $this->seats_booked);
    }
}
