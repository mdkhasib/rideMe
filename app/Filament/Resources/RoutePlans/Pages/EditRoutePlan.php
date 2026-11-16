<?php

namespace App\Filament\Resources\RoutePlans\Pages;

use App\Filament\Resources\RoutePlans\RoutePlanResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditRoutePlan extends EditRecord
{
    protected static string $resource = RoutePlanResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
