<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Domain models are filled only from validated data, so mass assignment is open. */
abstract class BaseModel extends Model
{
    protected $guarded = [];

    protected static function booted(): void
    {
        // Reload after insert so columns filled by database defaults (status, counters) are present.
        static::created(fn (Model $model) => $model->refresh());
    }
}
