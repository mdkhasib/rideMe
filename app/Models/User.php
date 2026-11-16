<?php

namespace App\Models;

use App\Enums\UserStatus;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

#[Fillable(['phone', 'name', 'email', 'gender', 'photo_path', 'locale', 'emergency_contact_name', 'emergency_contact_phone'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasRoles, Notifiable;

    /** Roles for app users live on the "web" guard, whichever guard authenticated the request. */
    protected string $guard_name = 'web';

    /** Mirrors the database defaults so a freshly created model is correct before it is reloaded. */
    protected $attributes = [
        'status' => 'active',
        'locale' => 'bn',
    ];

    protected function casts(): array
    {
        return [
            'phone_verified_at' => 'datetime',
            'password' => 'hashed',
            'status' => UserStatus::class,
            'rating_avg' => 'decimal:2',
        ];
    }

    public function driverProfile()
    {
        return $this->hasOne(DriverProfile::class);
    }

    public function driverPresence()
    {
        return $this->hasOne(DriverPresence::class);
    }

    public function ownerProfiles()
    {
        return $this->hasMany(OwnerProfile::class);
    }

    /** Identity documents held by the person (used for self-drive rental). */
    public function documents()
    {
        return $this->morphMany(Document::class, 'documentable');
    }

    public function vehicles()
    {
        return $this->hasMany(Vehicle::class, 'owner_user_id');
    }

    public function fleet()
    {
        return $this->hasOne(Fleet::class, 'owner_user_id');
    }

    public function wallet()
    {
        return $this->hasOne(Wallet::class);
    }

    public function isActive(): bool
    {
        return $this->status === UserStatus::Active;
    }

    /** Suspend the account and sign it out of every device. */
    public function suspend(): void
    {
        $this->status = UserStatus::Suspended;
        $this->save();
        $this->tokens()->delete();
    }

    public function reinstate(): void
    {
        $this->status = UserStatus::Active;
        $this->save();
    }

    /** SMS notifications go to the phone number. */
    public function routeNotificationForSms(): string
    {
        return $this->phone;
    }
}
