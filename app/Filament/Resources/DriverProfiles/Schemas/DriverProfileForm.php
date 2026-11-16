<?php

namespace App\Filament\Resources\DriverProfiles\Schemas;

use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class DriverProfileForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('user_id')
                    ->required()
                    ->numeric(),
                TextInput::make('driver_type')
                    ->required(),
                TextInput::make('status')
                    ->required()
                    ->default('pending'),
                TextInput::make('rejection_reason'),
                TextInput::make('punctuality_score')
                    ->required()
                    ->numeric()
                    ->default(100.0),
                TextInput::make('trips_completed')
                    ->required()
                    ->numeric()
                    ->default(0),
                TextInput::make('trips_on_time')
                    ->required()
                    ->numeric()
                    ->default(0),
                TextInput::make('cancellations')
                    ->required()
                    ->numeric()
                    ->default(0),
                TextInput::make('reviewed_by_admin_id')
                    ->numeric(),
                DateTimePicker::make('reviewed_at'),
            ]);
    }
}
