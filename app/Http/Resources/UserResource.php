<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin User */
class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'phone' => $this->phone,
            'name' => $this->name,
            'email' => $this->email,
            'gender' => $this->gender,
            'locale' => $this->locale,
            'status' => $this->status,
            'roles' => $this->getRoleNames(),
            'emergency_contact' => [
                'name' => $this->emergency_contact_name,
                'phone' => $this->emergency_contact_phone,
            ],
            'rating' => [
                'average' => (float) $this->rating_avg,
                'count' => $this->rating_count,
            ],
            'profile_complete' => filled($this->name) && filled($this->gender),
            'created_at' => $this->created_at,
        ];
    }
}
