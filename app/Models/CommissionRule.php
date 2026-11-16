<?php

namespace App\Models;

class CommissionRule extends BaseModel
{
    protected function casts(): array
    {
        return ['percent' => 'float'];
    }
}
