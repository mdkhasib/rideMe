<?php

namespace App\Filament\Resources\Trips\Schemas;

use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class TripForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('route_plan_id')
                    ->required()
                    ->numeric(),
                TextInput::make('driver_user_id')
                    ->required()
                    ->numeric(),
                TextInput::make('vehicle_id')
                    ->required()
                    ->numeric(),
                DatePicker::make('date')
                    ->required(),
                DateTimePicker::make('departure_at')
                    ->required(),
                TextInput::make('status')
                    ->required()
                    ->default('scheduled'),
                TextInput::make('seats_total')
                    ->required()
                    ->numeric(),
                TextInput::make('seats_booked')
                    ->required()
                    ->numeric()
                    ->default(0),
                DateTimePicker::make('started_at'),
                DateTimePicker::make('completed_at'),
                Toggle::make('arrived_on_time'),
                TextInput::make('cancel_reason'),
            ]);
    }
}
