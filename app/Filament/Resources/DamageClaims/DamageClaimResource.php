<?php

namespace App\Filament\Resources\DamageClaims;

use App\Filament\AdminResource;
use App\Filament\Resources\DamageClaims\Pages\CreateDamageClaim;
use App\Filament\Resources\DamageClaims\Pages\EditDamageClaim;
use App\Filament\Resources\DamageClaims\Pages\ListDamageClaims;
use App\Filament\Resources\DamageClaims\Schemas\DamageClaimForm;
use App\Filament\Resources\DamageClaims\Tables\DamageClaimsTable;
use App\Models\DamageClaim;
use BackedEnum;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class DamageClaimResource extends AdminResource
{
    protected static ?string $model = DamageClaim::class;

    protected static array $roles = ['operations', 'support'];

    protected static bool $readOnly = true;

    protected static ?string $group = 'Rental';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    public static function form(Schema $schema): Schema
    {
        return DamageClaimForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return DamageClaimsTable::configure($table);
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
            'index' => ListDamageClaims::route('/'),
            'create' => CreateDamageClaim::route('/create'),
            'edit' => EditDamageClaim::route('/{record}/edit'),
        ];
    }
}
