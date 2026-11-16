<?php

namespace App\Filament\Resources\DriverPresences\Pages;

use App\Filament\Resources\DriverPresences\DriverPresenceResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListDriverPresences extends ListRecords
{
    protected static string $resource = DriverPresenceResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
