<?php

namespace App\Filament\Resources\Bookings\Schemas;

use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class BookingForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('trip_id')
                    ->required()
                    ->numeric(),
                TextInput::make('user_id')
                    ->required()
                    ->numeric(),
                TextInput::make('subscription_id')
                    ->numeric(),
                TextInput::make('from_stop_id')
                    ->required()
                    ->numeric(),
                TextInput::make('to_stop_id')
                    ->required()
                    ->numeric(),
                TextInput::make('seats')
                    ->required()
                    ->numeric()
                    ->default(1),
                TextInput::make('luggage_kg')
                    ->required()
                    ->numeric()
                    ->default(0),
                TextInput::make('fare_total')
                    ->required()
                    ->numeric(),
                TextInput::make('commission')
                    ->required()
                    ->numeric(),
                TextInput::make('status')
                    ->required()
                    ->default('confirmed'),
                TextInput::make('cancelled_by'),
                TextInput::make('payment_method')
                    ->required(),
                TextInput::make('payment_status')
                    ->required(),
                TextInput::make('refunded_amount')
                    ->required()
                    ->numeric()
                    ->default(0),
                TextInput::make('boarding_code')
                    ->required(),
                TextInput::make('ticket_code')
                    ->required(),
                DateTimePicker::make('boarded_at'),
                DateTimePicker::make('cancelled_at'),
            ]);
    }
}
