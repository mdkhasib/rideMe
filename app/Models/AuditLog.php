<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AuditLog extends BaseModel
{
    protected function casts(): array
    {
        return ['meta' => 'array'];
    }

    public static function record(?Admin $admin, string $action, ?Model $subject = null, array $meta = []): void
    {
        static::create([
            'admin_id' => $admin?->id,
            'action' => $action,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'meta' => $meta ?: null,
        ]);
    }
}
