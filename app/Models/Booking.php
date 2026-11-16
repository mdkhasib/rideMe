<?php

namespace App\Models;

class Booking extends BaseModel
{
    protected $hidden = ['boarding_code', 'ticket_code', 'share_token'];

    protected function casts(): array
    {
        return ['boarded_at' => 'datetime', 'cancelled_at' => 'datetime'];
    }

    public function trip()
    {
        return $this->belongsTo(Trip::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function subscription()
    {
        return $this->belongsTo(Subscription::class);
    }

    public function fromStop()
    {
        return $this->belongsTo(RouteStop::class, 'from_stop_id');
    }

    public function toStop()
    {
        return $this->belongsTo(RouteStop::class, 'to_stop_id');
    }

    public function seatsTaken()
    {
        return $this->hasMany(BookingSeat::class);
    }

    public function ratings()
    {
        return $this->morphMany(Rating::class, 'rateable');
    }
}
