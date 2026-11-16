<?php

namespace App\Models;

class City extends BaseModel
{
    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function areas()
    {
        return $this->hasMany(Area::class);
    }
}
