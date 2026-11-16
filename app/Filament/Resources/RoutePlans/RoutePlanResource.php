<?php

namespace App\Filament\Resources\RoutePlans;

use App\Filament\AdminResource;
use App\Filament\Resources\RoutePlans\Pages\CreateRoutePlan;
use App\Filament\Resources\RoutePlans\Pages\EditRoutePlan;
use App\Filament\Resources\RoutePlans\Pages\ListRoutePlans;
use App\Filament\Resources\RoutePlans\Schemas\RoutePlanForm;
use App\Filament\Resources\RoutePlans\Tables\RoutePlansTable;
use App\Models\RoutePlan;
use BackedEnum;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class RoutePlanResource extends AdminResource
{
    protected static ?string $model = RoutePlan::class;

    protected static array $roles = ['operations', 'support'];

    protected static bool $readOnly = true;

    protected static ?string $group = 'Operations';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    public static function form(Schema $schema): Schema
    {
        return RoutePlanForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return RoutePlansTable::configure($table);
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
            'index' => ListRoutePlans::route('/'),
            'create' => CreateRoutePlan::route('/create'),
            'edit' => EditRoutePlan::route('/{record}/edit'),
        ];
    }
}
