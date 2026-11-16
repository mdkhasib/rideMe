<?php

namespace App\Filament\Resources\RentalBookings\Schemas;

use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class RentalBookingForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('rental_listing_id')
                    ->required()
                    ->numeric(),
                TextInput::make('user_id')
                    ->required()
                    ->numeric(),
                TextInput::make('mode')
                    ->required(),
                DateTimePicker::make('starts_at')
                    ->required(),
                DateTimePicker::make('ends_at')
                    ->required(),
                TextInput::make('price')
                    ->required()
                    ->numeric()
                    ->prefix('$'),
                TextInput::make('deposit')
                    ->required()
                    ->numeric(),
                TextInput::make('commission')
                    ->required()
                    ->numeric(),
                TextInput::make('late_fee')
                    ->required()
                    ->numeric()
                    ->default(0),
                TextInput::make('damage_deduction')
                    ->required()
                    ->numeric()
                    ->default(0),
                TextInput::make('status')
                    ->required()
                    ->default('requested'),
                DateTimePicker::make('picked_up_at'),
                DateTimePicker::make('returned_at'),
            ]);
    }
}
