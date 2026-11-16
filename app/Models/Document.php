<?php

namespace App\Models;

class Document extends BaseModel
{
    protected $hidden = ['file_path'];

    protected function casts(): array
    {
        return ['expires_on' => 'date:Y-m-d', 'reviewed_at' => 'datetime'];
    }

    public function documentable()
    {
        return $this->morphTo();
    }

    /** Approved and not past the expiry date. */
    public function isValid(): bool
    {
        return $this->status === 'approved'
            && (! $this->expires_on || $this->expires_on->copy()->endOfDay()->isFuture());
    }
}
