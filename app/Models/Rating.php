<?php

namespace App\Models;

class Rating extends BaseModel
{
    public function rateable()
    {
        return $this->morphTo();
    }

    public function fromUser()
    {
        return $this->belongsTo(User::class, 'from_user_id');
    }

    public function toUser()
    {
        return $this->belongsTo(User::class, 'to_user_id');
    }
}
