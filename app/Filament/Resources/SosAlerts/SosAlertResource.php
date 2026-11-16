<?php

namespace App\Filament\Resources\SosAlerts;

use App\Filament\AdminResource;
use App\Filament\Resources\SosAlerts\Pages\CreateSosAlert;
use App\Filament\Resources\SosAlerts\Pages\EditSosAlert;
use App\Filament\Resources\SosAlerts\Pages\ListSosAlerts;
use App\Filament\Resources\SosAlerts\Schemas\SosAlertForm;
use App\Filament\Resources\SosAlerts\Tables\SosAlertsTable;
use App\Models\SosAlert;
use BackedEnum;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class SosAlertResource extends AdminResource
{
    protected static ?string $model = SosAlert::class;

    protected static array $roles = ['support', 'operations'];

    protected static bool $readOnly = true;

    protected static ?string $group = 'Safety';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    public static function form(Schema $schema): Schema
    {
        return SosAlertForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return SosAlertsTable::configure($table);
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
            'index' => ListSosAlerts::route('/'),
            'create' => CreateSosAlert::route('/create'),
            'edit' => EditSosAlert::route('/{record}/edit'),
        ];
    }
}
