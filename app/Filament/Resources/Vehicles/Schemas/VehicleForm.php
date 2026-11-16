<?php

namespace App\Filament\Resources\Vehicles\Schemas;

use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class VehicleForm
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
                TextInput::make('vehicle_category_id')
                    ->required()
                    ->numeric(),
                TextInput::make('vehicle_class_id')
                    ->numeric(),
                TextInput::make('plate'),
                TextInput::make('model')
                    ->required(),
                TextInput::make('colour'),
                TextInput::make('seats')
                    ->required()
                    ->numeric()
                    ->default(1),
                TextInput::make('seat_labels'),
                TextInput::make('status')
                    ->required()
                    ->default('pending'),
                TextInput::make('rejection_reason'),
                TextInput::make('reviewed_by_admin_id')
                    ->numeric(),
                DateTimePicker::make('reviewed_at'),
            ]);
    }
}
