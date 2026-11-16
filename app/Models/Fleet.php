<?php

namespace App\Models;

class Fleet extends BaseModel
{
    public function owner()
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    public function vehicles()
    {
        return $this->hasMany(Vehicle::class);
    }

    public function drivers()
    {
        return $this->hasMany(FleetDriver::class);
    }

    public function routePlans()
    {
        return $this->hasMany(RoutePlan::class);
    }

    public function hasActiveDriver(int $userId): bool
    {
        return $this->drivers()->where('user_id', $userId)->where('status', 'active')->exists();
    }
}
