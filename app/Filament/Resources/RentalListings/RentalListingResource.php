<?php

namespace App\Filament\Resources\RentalListings;

use App\Filament\AdminResource;
use App\Filament\Resources\RentalListings\Pages\CreateRentalListing;
use App\Filament\Resources\RentalListings\Pages\EditRentalListing;
use App\Filament\Resources\RentalListings\Pages\ListRentalListings;
use App\Filament\Resources\RentalListings\Schemas\RentalListingForm;
use App\Filament\Resources\RentalListings\Tables\RentalListingsTable;
use App\Models\RentalListing;
use BackedEnum;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class RentalListingResource extends AdminResource
{
    protected static ?string $model = RentalListing::class;

    protected static array $roles = ['operations', 'support'];

    protected static bool $readOnly = true;

    protected static ?string $group = 'Rental';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    public static function form(Schema $schema): Schema
    {
        return RentalListingForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return RentalListingsTable::configure($table);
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
            'index' => ListRentalListings::route('/'),
            'create' => CreateRentalListing::route('/create'),
            'edit' => EditRentalListing::route('/{record}/edit'),
        ];
    }
}
