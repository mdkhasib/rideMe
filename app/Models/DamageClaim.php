<?php

namespace App\Models;

class DamageClaim extends BaseModel
{
    protected function casts(): array
    {
        return ['photos' => 'array', 'resolved_at' => 'datetime'];
    }

    public function rentalBooking()
    {
        return $this->belongsTo(RentalBooking::class);
    }
}
