<?php

namespace App\Filament\Resources\RideRequests;

use App\Filament\AdminResource;
use App\Filament\Resources\RideRequests\Pages\CreateRideRequest;
use App\Filament\Resources\RideRequests\Pages\EditRideRequest;
use App\Filament\Resources\RideRequests\Pages\ListRideRequests;
use App\Filament\Resources\RideRequests\Schemas\RideRequestForm;
use App\Filament\Resources\RideRequests\Tables\RideRequestsTable;
use App\Models\RideRequest;
use BackedEnum;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class RideRequestResource extends AdminResource
{
    protected static ?string $model = RideRequest::class;

    protected static array $roles = ['operations', 'support'];

    protected static bool $readOnly = true;

    protected static ?string $group = 'On-demand';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    public static function form(Schema $schema): Schema
    {
        return RideRequestForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return RideRequestsTable::configure($table);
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
            'index' => ListRideRequests::route('/'),
            'create' => CreateRideRequest::route('/create'),
            'edit' => EditRideRequest::route('/{record}/edit'),
        ];
    }
}
