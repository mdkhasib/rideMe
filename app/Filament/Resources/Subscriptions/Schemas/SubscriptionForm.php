<?php

namespace App\Filament\Resources\Subscriptions\Schemas;

use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class SubscriptionForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('user_id')
                    ->required()
                    ->numeric(),
                TextInput::make('route_plan_id')
                    ->required()
                    ->numeric(),
                TextInput::make('from_stop_id')
                    ->required()
                    ->numeric(),
                TextInput::make('to_stop_id')
                    ->required()
                    ->numeric(),
                TextInput::make('period')
                    ->required(),
                DatePicker::make('starts_on')
                    ->required(),
                DatePicker::make('ends_on')
                    ->required(),
                TextInput::make('price')
                    ->required()
                    ->numeric()
                    ->prefix('$'),
                TextInput::make('per_trip_value')
                    ->required()
                    ->numeric(),
                TextInput::make('skips_used')
                    ->required()
                    ->numeric()
                    ->default(0),
                Toggle::make('auto_renew')
                    ->required(),
                TextInput::make('status')
                    ->required()
                    ->default('active'),
            ]);
    }
}
