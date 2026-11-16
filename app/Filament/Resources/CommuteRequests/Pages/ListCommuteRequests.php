<?php

namespace App\Filament\Resources\CommuteRequests\Pages;

use App\Filament\Resources\CommuteRequests\CommuteRequestResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListCommuteRequests extends ListRecords
{
    protected static string $resource = CommuteRequestResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
