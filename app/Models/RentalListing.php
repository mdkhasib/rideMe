<?php

namespace App\Models;

class RentalListing extends BaseModel
{
    public function owner()
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    public function vehicle()
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function city()
    {
        return $this->belongsTo(City::class);
    }

    public function bookings()
    {
        return $this->hasMany(RentalBooking::class);
    }

    public function allows(string $mode): bool
    {
        return $this->mode === 'both' || $this->mode === $mode;
    }
}
