<?php

namespace App\Models;

class FleetDriver extends BaseModel
{
    public function fleet()
    {
        return $this->belongsTo(Fleet::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
