<?php

namespace App\Filament\Resources\RidePricings\Pages;

use App\Filament\Resources\RidePricings\RidePricingResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListRidePricings extends ListRecords
{
    protected static string $resource = RidePricingResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
