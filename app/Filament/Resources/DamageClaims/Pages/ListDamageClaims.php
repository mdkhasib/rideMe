<?php

namespace App\Filament\Resources\DamageClaims\Pages;

use App\Filament\Resources\DamageClaims\DamageClaimResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListDamageClaims extends ListRecords
{
    protected static string $resource = DamageClaimResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
