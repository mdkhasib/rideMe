<?php

namespace App\Filament\Resources\CommuteRequests\Pages;

use App\Filament\Resources\CommuteRequests\CommuteRequestResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditCommuteRequest extends EditRecord
{
    protected static string $resource = CommuteRequestResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
