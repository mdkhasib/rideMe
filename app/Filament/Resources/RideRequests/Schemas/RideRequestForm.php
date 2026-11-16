<?php

namespace App\Filament\Resources\RideRequests\Schemas;

use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class RideRequestForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('passenger_id')
                    ->required()
                    ->numeric(),
                TextInput::make('vehicle_category_id')
                    ->required()
                    ->numeric(),
                TextInput::make('driver_id')
                    ->numeric(),
                TextInput::make('vehicle_id')
                    ->numeric(),
                TextInput::make('pickup_label'),
                TextInput::make('pickup_lat')
                    ->required()
                    ->numeric(),
                TextInput::make('pickup_lng')
                    ->required()
                    ->numeric(),
                TextInput::make('dropoff_label'),
                TextInput::make('dropoff_lat')
                    ->required()
                    ->numeric(),
                TextInput::make('dropoff_lng')
                    ->required()
                    ->numeric(),
                TextInput::make('distance_km')
                    ->required()
                    ->numeric(),
                TextInput::make('fare_estimate')
                    ->required()
                    ->numeric(),
                TextInput::make('fare_final')
                    ->numeric(),
                TextInput::make('commission')
                    ->required()
                    ->numeric()
                    ->default(0),
                TextInput::make('surge_multiplier')
                    ->required()
                    ->numeric()
                    ->default(1.0),
                TextInput::make('payment_method')
                    ->required(),
                TextInput::make('payment_status')
                    ->required()
                    ->default('due'),
                TextInput::make('status')
                    ->required()
                    ->default('searching'),
                TextInput::make('start_code')
                    ->required(),
                DateTimePicker::make('search_expires_at'),
                DateTimePicker::make('accepted_at'),
                DateTimePicker::make('arrived_at'),
                DateTimePicker::make('started_at'),
                DateTimePicker::make('completed_at'),
                DateTimePicker::make('cancelled_at'),
                TextInput::make('cancelled_by'),
                TextInput::make('cancel_reason'),
                TextInput::make('cancellation_fee')
                    ->required()
                    ->numeric()
                    ->default(0),
                TextInput::make('refunded_amount')
                    ->required()
                    ->numeric()
                    ->default(0),
            ]);
    }
}
