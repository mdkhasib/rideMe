<?php

namespace App\Filament\Resources\RoutePlans\Schemas;

use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class RoutePlanForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('owner_user_id')
                    ->required()
                    ->numeric(),
                TextInput::make('fleet_id')
                    ->numeric(),
                TextInput::make('driver_user_id')
                    ->required()
                    ->numeric(),
                TextInput::make('vehicle_id')
                    ->required()
                    ->numeric(),
                TextInput::make('service_type')
                    ->required(),
                TextInput::make('driver_type')
                    ->required(),
                TextInput::make('title')
                    ->required(),
                TextInput::make('days_of_week')
                    ->required(),
                DatePicker::make('start_date')
                    ->required(),
                DatePicker::make('end_date'),
                TimePicker::make('departure_time')
                    ->required(),
                TextInput::make('arrival_window_minutes')
                    ->required()
                    ->numeric()
                    ->default(15),
                TextInput::make('distance_km')
                    ->required()
                    ->numeric(),
                TextInput::make('seats_offered')
                    ->required()
                    ->numeric(),
                TextInput::make('fare_per_seat')
                    ->required()
                    ->numeric(),
                TextInput::make('min_seats_to_confirm')
                    ->required()
                    ->numeric()
                    ->default(1),
                Toggle::make('women_only')
                    ->required(),
                TextInput::make('weekly_price')
                    ->numeric()
                    ->prefix('$'),
                TextInput::make('monthly_price')
                    ->numeric()
                    ->prefix('$'),
                TextInput::make('yearly_price')
                    ->numeric()
                    ->prefix('$'),
                TextInput::make('luggage_kg_included')
                    ->required()
                    ->numeric()
                    ->default(0),
                TextInput::make('extra_luggage_fee_per_kg')
                    ->required()
                    ->numeric()
                    ->default(0),
                TextInput::make('status')
                    ->required()
                    ->default('active'),
            ]);
    }
}
