<?php

namespace App\Models;

class Vehicle extends BaseModel
{
    protected function casts(): array
    {
        return ['seat_labels' => 'array', 'reviewed_at' => 'datetime'];
    }

    public function owner()
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    public function fleet()
    {
        return $this->belongsTo(Fleet::class);
    }

    public function category()
    {
        return $this->belongsTo(VehicleCategory::class, 'vehicle_category_id');
    }

    public function vehicleClass()
    {
        return $this->belongsTo(VehicleClass::class, 'vehicle_class_id');
    }

    public function documents()
    {
        return $this->morphMany(Document::class, 'documentable');
    }

    public function rentalListing()
    {
        return $this->hasOne(RentalListing::class);
    }

    public function isApproved(): bool
    {
        return $this->status === 'approved';
    }

    public function isOwnedBy(User $user): bool
    {
        return $this->owner_user_id === $user->id;
    }

    /** Seat labels such as A1..A4, B1.. for vehicles where passengers pick a seat. */
    public static function generateSeatLabels(int $seats, int $perRow = 4): array
    {
        $labels = [];
        for ($i = 0; $i < $seats; $i++) {
            $row = intdiv($i, $perRow);
            $labels[] = ($row < 26 ? chr(65 + $row) : 'R'.($row + 1)).(($i % $perRow) + 1);
        }

        return $labels;
    }
}
