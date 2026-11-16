<?php

namespace App\Models;

use Database\Factories\RideOfferFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;

/** A ride shown to one nearby driver, who can accept it until it expires. */
class RideOffer extends BaseModel
{
    /** @use HasFactory<RideOfferFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'responded_at' => 'datetime', 'distance_km' => 'float'];
    }

    public function ride()
    {
        return $this->belongsTo(RideRequest::class, 'ride_request_id');
    }

    public function driver()
    {
        return $this->belongsTo(User::class, 'driver_id');
    }

    public function isPending(): bool
    {
        return $this->status === 'pending' && $this->expires_at->isFuture();
    }
}
