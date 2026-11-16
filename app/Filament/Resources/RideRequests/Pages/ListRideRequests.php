<?php

namespace App\Filament\Resources\RideRequests\Pages;

use App\Filament\Resources\RideRequests\RideRequestResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListRideRequests extends ListRecords
{
    protected static string $resource = RideRequestResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
