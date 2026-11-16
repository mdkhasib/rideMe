<?php

namespace App\Filament\Resources\RidePricings\Pages;

use App\Filament\Resources\RidePricings\RidePricingResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditRidePricing extends EditRecord
{
    protected static string $resource = RidePricingResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
