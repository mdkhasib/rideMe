<?php

namespace App\Models;

class Subscription extends BaseModel
{
    protected function casts(): array
    {
        return ['starts_on' => 'date:Y-m-d', 'ends_on' => 'date:Y-m-d', 'auto_renew' => 'boolean'];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function routePlan()
    {
        return $this->belongsTo(RoutePlan::class);
    }

    public function fromStop()
    {
        return $this->belongsTo(RouteStop::class, 'from_stop_id');
    }

    public function toStop()
    {
        return $this->belongsTo(RouteStop::class, 'to_stop_id');
    }

    public function bookings()
    {
        return $this->hasMany(Booking::class);
    }
}
