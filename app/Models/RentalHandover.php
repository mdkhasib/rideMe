<?php

namespace App\Models;

class RentalHandover extends BaseModel
{
    protected function casts(): array
    {
        return ['photos' => 'array'];
    }
}
