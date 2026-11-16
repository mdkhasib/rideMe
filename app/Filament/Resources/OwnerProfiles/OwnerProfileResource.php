<?php

namespace App\Filament\Resources\OwnerProfiles;

use App\Filament\AdminResource;
use App\Filament\Resources\OwnerProfiles\Pages\CreateOwnerProfile;
use App\Filament\Resources\OwnerProfiles\Pages\EditOwnerProfile;
use App\Filament\Resources\OwnerProfiles\Pages\ListOwnerProfiles;
use App\Filament\Resources\OwnerProfiles\Schemas\OwnerProfileForm;
use App\Filament\Resources\OwnerProfiles\Tables\OwnerProfilesTable;
use App\Models\OwnerProfile;
use BackedEnum;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class OwnerProfileResource extends AdminResource
{
    protected static ?string $model = OwnerProfile::class;

    protected static array $roles = ['verifier'];

    protected static bool $readOnly = true;

    protected static ?string $group = 'Verification';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    public static function form(Schema $schema): Schema
    {
        return OwnerProfileForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return OwnerProfilesTable::configure($table);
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
            'index' => ListOwnerProfiles::route('/'),
            'create' => CreateOwnerProfile::route('/create'),
            'edit' => EditOwnerProfile::route('/{record}/edit'),
        ];
    }
}
