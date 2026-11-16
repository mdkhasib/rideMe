<?php

namespace App\Filament\Resources\PickupPoints;

use App\Filament\AdminResource;
use App\Filament\Resources\PickupPoints\Pages\CreatePickupPoint;
use App\Filament\Resources\PickupPoints\Pages\EditPickupPoint;
use App\Filament\Resources\PickupPoints\Pages\ListPickupPoints;
use App\Filament\Resources\PickupPoints\Schemas\PickupPointForm;
use App\Filament\Resources\PickupPoints\Tables\PickupPointsTable;
use App\Models\PickupPoint;
use BackedEnum;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class PickupPointResource extends AdminResource
{
    protected static ?string $model = PickupPoint::class;

    protected static array $roles = ['operations'];

    protected static bool $readOnly = false;

    protected static ?string $group = 'Geography';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    public static function form(Schema $schema): Schema
    {
        return PickupPointForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return PickupPointsTable::configure($table);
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
            'index' => ListPickupPoints::route('/'),
            'create' => CreatePickupPoint::route('/create'),
            'edit' => EditPickupPoint::route('/{record}/edit'),
        ];
    }
}
