<?php

namespace App\Filament\Resources\DemandAssignments\Pages;

use App\Filament\Resources\DemandAssignments\DemandAssignmentResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditDemandAssignment extends EditRecord
{
    protected static string $resource = DemandAssignmentResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
