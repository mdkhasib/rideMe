<?php

namespace App\Filament\Resources\Payouts\Schemas;

use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class PayoutForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('user_id')
                    ->required()
                    ->numeric(),
                TextInput::make('amount')
                    ->required()
                    ->numeric(),
                TextInput::make('method')
                    ->required(),
                TextInput::make('account')
                    ->required(),
                TextInput::make('status')
                    ->required()
                    ->default('requested'),
                TextInput::make('processed_by_admin_id')
                    ->numeric(),
                DateTimePicker::make('processed_at'),
            ]);
    }
}
