<?php

namespace App\Models;

class DriverProfile extends BaseModel
{
    protected function casts(): array
    {
        return ['reviewed_at' => 'datetime', 'punctuality_score' => 'float'];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function documents()
    {
        return $this->morphMany(Document::class, 'documentable');
    }

    public function isApproved(): bool
    {
        return $this->status === 'approved';
    }
}
