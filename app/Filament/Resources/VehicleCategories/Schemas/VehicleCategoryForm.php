<?php

namespace App\Filament\Resources\VehicleCategories\Schemas;

use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class VehicleCategoryForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('slug')
                    ->required(),
                TextInput::make('name')
                    ->required(),
                TextInput::make('default_seats')
                    ->required()
                    ->numeric()
                    ->default(1),
                Toggle::make('requires_licence')
                    ->required(),
                Toggle::make('carries_passengers')
                    ->required(),
                Toggle::make('seat_selection')
                    ->required(),
            ]);
    }
}
