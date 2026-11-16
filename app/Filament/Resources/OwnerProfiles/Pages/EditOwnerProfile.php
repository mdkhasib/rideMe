<?php

namespace App\Filament\Resources\OwnerProfiles\Pages;

use App\Filament\Resources\OwnerProfiles\OwnerProfileResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditOwnerProfile extends EditRecord
{
    protected static string $resource = OwnerProfileResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
