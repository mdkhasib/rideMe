<?php

namespace App\Filament\Resources\DemandAssignments;

use App\Filament\AdminResource;
use App\Filament\Resources\DemandAssignments\Pages\CreateDemandAssignment;
use App\Filament\Resources\DemandAssignments\Pages\EditDemandAssignment;
use App\Filament\Resources\DemandAssignments\Pages\ListDemandAssignments;
use App\Filament\Resources\DemandAssignments\Schemas\DemandAssignmentForm;
use App\Filament\Resources\DemandAssignments\Tables\DemandAssignmentsTable;
use App\Models\DemandAssignment;
use BackedEnum;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class DemandAssignmentResource extends AdminResource
{
    protected static ?string $model = DemandAssignment::class;

    protected static array $roles = ['operations', 'support'];

    protected static bool $readOnly = true;

    protected static ?string $group = 'On-demand';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    public static function form(Schema $schema): Schema
    {
        return DemandAssignmentForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return DemandAssignmentsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListDemandAssignments::route('/'),
            'create' => CreateDemandAssignment::route('/create'),
            'edit' => EditDemandAssignment::route('/{record}/edit'),
        ];
    }
}
