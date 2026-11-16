<?php

namespace App\Filament\Resources\RidePricings;

use App\Filament\AdminResource;
use App\Filament\Resources\RidePricings\Pages\CreateRidePricing;
use App\Filament\Resources\RidePricings\Pages\EditRidePricing;
use App\Filament\Resources\RidePricings\Pages\ListRidePricings;
use App\Filament\Resources\RidePricings\Schemas\RidePricingForm;
use App\Filament\Resources\RidePricings\Tables\RidePricingsTable;
use App\Models\RidePricing;
use BackedEnum;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class RidePricingResource extends AdminResource
{
    protected static ?string $model = RidePricing::class;

    protected static array $roles = ['finance', 'operations'];

    protected static bool $readOnly = false;

    protected static ?string $group = 'On-demand';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    public static function form(Schema $schema): Schema
    {
        return RidePricingForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return RidePricingsTable::configure($table);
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
            'index' => ListRidePricings::route('/'),
            'create' => CreateRidePricing::route('/create'),
            'edit' => EditRidePricing::route('/{record}/edit'),
        ];
    }
}
