<?php

namespace App\Models;

class Payment extends BaseModel
{
    protected function casts(): array
    {
        return ['paid_at' => 'datetime'];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
