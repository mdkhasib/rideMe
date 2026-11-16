<?php

namespace App\Filament\Resources\RentalListings\Pages;

use App\Filament\Resources\RentalListings\RentalListingResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListRentalListings extends ListRecords
{
    protected static string $resource = RentalListingResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
