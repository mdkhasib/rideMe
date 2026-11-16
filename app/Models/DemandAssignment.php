<?php

namespace App\Models;

use Database\Factories\DemandAssignmentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;

/** An admin asking a driver to serve a passenger's route request. */
class DemandAssignment extends BaseModel
{
    /** @use HasFactory<DemandAssignmentFactory> */
    use HasFactory;

    public function commuteRequest()
    {
        return $this->belongsTo(CommuteRequest::class);
    }

    public function driver()
    {
        return $this->belongsTo(User::class, 'driver_user_id');
    }

    public function routePlan()
    {
        return $this->belongsTo(RoutePlan::class);
    }
}
