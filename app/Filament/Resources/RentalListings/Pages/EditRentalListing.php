<?php

namespace App\Filament\Resources\RentalListings\Pages;

use App\Filament\Resources\RentalListings\RentalListingResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditRentalListing extends EditRecord
{
    protected static string $resource = RentalListingResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
