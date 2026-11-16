<?php

namespace App\Models;

class RentalBooking extends BaseModel
{
    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime', 'ends_at' => 'datetime',
            'picked_up_at' => 'datetime', 'returned_at' => 'datetime',
        ];
    }

    public function listing()
    {
        return $this->belongsTo(RentalListing::class, 'rental_listing_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function handovers()
    {
        return $this->hasMany(RentalHandover::class);
    }

    public function damageClaim()
    {
        return $this->hasOne(DamageClaim::class);
    }

    public function ratings()
    {
        return $this->morphMany(Rating::class, 'rateable');
    }
}
