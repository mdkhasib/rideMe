<?php

namespace App\Filament\Resources\RidePricings\Schemas;

use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class RidePricingForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('vehicle_category_id')
                    ->required()
                    ->numeric(),
                TextInput::make('base_fare')
                    ->required()
                    ->numeric(),
                TextInput::make('per_km')
                    ->required()
                    ->numeric(),
                TextInput::make('minimum_fare')
                    ->required()
                    ->numeric(),
                TextInput::make('cancellation_fee')
                    ->required()
                    ->numeric()
                    ->default(0),
                TextInput::make('surge_multiplier')
                    ->required()
                    ->numeric()
                    ->default(1.0),
                TextInput::make('search_radius_km')
                    ->required()
                    ->numeric()
                    ->default(5.0),
                TextInput::make('offer_seconds')
                    ->required()
                    ->numeric()
                    ->default(30),
                TextInput::make('search_seconds')
                    ->required()
                    ->numeric()
                    ->default(120),
                Toggle::make('is_active')
                    ->required(),
            ]);
    }
}
