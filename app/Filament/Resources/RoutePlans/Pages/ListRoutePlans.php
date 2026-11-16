<?php

namespace App\Filament\Resources\RoutePlans\Pages;

use App\Filament\Resources\RoutePlans\RoutePlanResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListRoutePlans extends ListRecords
{
    protected static string $resource = RoutePlanResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
