<?php

namespace App\Filament\Resources\DamageClaims\Pages;

use App\Filament\Resources\DamageClaims\DamageClaimResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditDamageClaim extends EditRecord
{
    protected static string $resource = DamageClaimResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
