<?php

namespace App\Filament\Resources\DriverPresences;

use App\Filament\AdminResource;
use App\Filament\Resources\DriverPresences\Pages\CreateDriverPresence;
use App\Filament\Resources\DriverPresences\Pages\EditDriverPresence;
use App\Filament\Resources\DriverPresences\Pages\ListDriverPresences;
use App\Filament\Resources\DriverPresences\Schemas\DriverPresenceForm;
use App\Filament\Resources\DriverPresences\Tables\DriverPresencesTable;
use App\Models\DriverPresence;
use BackedEnum;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class DriverPresenceResource extends AdminResource
{
    protected static ?string $model = DriverPresence::class;

    protected static array $roles = ['operations', 'support'];

    protected static bool $readOnly = true;

    protected static ?string $group = 'On-demand';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    public static function form(Schema $schema): Schema
    {
        return DriverPresenceForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return DriverPresencesTable::configure($table);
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
            'index' => ListDriverPresences::route('/'),
            'create' => CreateDriverPresence::route('/create'),
            'edit' => EditDriverPresence::route('/{record}/edit'),
        ];
    }
}
