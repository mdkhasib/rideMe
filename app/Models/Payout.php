<?php

namespace App\Models;

class Payout extends BaseModel
{
    protected function casts(): array
    {
        return ['processed_at' => 'datetime'];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
