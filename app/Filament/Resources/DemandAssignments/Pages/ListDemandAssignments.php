<?php

namespace App\Filament\Resources\DemandAssignments\Pages;

use App\Filament\Resources\DemandAssignments\DemandAssignmentResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListDemandAssignments extends ListRecords
{
    protected static string $resource = DemandAssignmentResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
