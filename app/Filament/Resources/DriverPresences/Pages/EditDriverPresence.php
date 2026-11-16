<?php

namespace App\Filament\Resources\DriverPresences\Pages;

use App\Filament\Resources\DriverPresences\DriverPresenceResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditDriverPresence extends EditRecord
{
    protected static string $resource = DriverPresenceResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
