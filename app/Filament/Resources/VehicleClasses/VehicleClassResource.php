<?php

namespace App\Filament\Resources\VehicleClasses;

use App\Filament\AdminResource;
use App\Filament\Resources\VehicleClasses\Pages\CreateVehicleClass;
use App\Filament\Resources\VehicleClasses\Pages\EditVehicleClass;
use App\Filament\Resources\VehicleClasses\Pages\ListVehicleClasses;
use App\Filament\Resources\VehicleClasses\Schemas\VehicleClassForm;
use App\Filament\Resources\VehicleClasses\Tables\VehicleClassesTable;
use App\Models\VehicleClass;
use BackedEnum;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class VehicleClassResource extends AdminResource
{
    protected static ?string $model = VehicleClass::class;

    protected static array $roles = ['finance'];

    protected static bool $readOnly = false;

    protected static ?string $group = 'Fares';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    public static function form(Schema $schema): Schema
    {
        return VehicleClassForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return VehicleClassesTable::configure($table);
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
            'index' => ListVehicleClasses::route('/'),
            'create' => CreateVehicleClass::route('/create'),
            'edit' => EditVehicleClass::route('/{record}/edit'),
        ];
    }
}
