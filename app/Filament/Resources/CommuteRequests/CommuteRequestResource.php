<?php

namespace App\Filament\Resources\CommuteRequests;

use App\Filament\AdminResource;
use App\Filament\Resources\CommuteRequests\Pages\CreateCommuteRequest;
use App\Filament\Resources\CommuteRequests\Pages\EditCommuteRequest;
use App\Filament\Resources\CommuteRequests\Pages\ListCommuteRequests;
use App\Filament\Resources\CommuteRequests\Schemas\CommuteRequestForm;
use App\Filament\Resources\CommuteRequests\Tables\CommuteRequestsTable;
use App\Models\CommuteRequest;
use BackedEnum;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class CommuteRequestResource extends AdminResource
{
    protected static ?string $model = CommuteRequest::class;

    protected static array $roles = ['operations', 'support'];

    protected static bool $readOnly = true;

    protected static ?string $group = 'Operations';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    public static function form(Schema $schema): Schema
    {
        return CommuteRequestForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return CommuteRequestsTable::configure($table);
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
            'index' => ListCommuteRequests::route('/'),
            'create' => CreateCommuteRequest::route('/create'),
            'edit' => EditCommuteRequest::route('/{record}/edit'),
        ];
    }
}
