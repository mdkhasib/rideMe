<?php

namespace App\Filament\Resources\DamageClaims\Schemas;

use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class DamageClaimForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('rental_booking_id')
                    ->required()
                    ->numeric(),
                TextInput::make('amount_claimed')
                    ->required()
                    ->numeric(),
                TextInput::make('amount_approved')
                    ->numeric(),
                Textarea::make('description')
                    ->required()
                    ->columnSpanFull(),
                TextInput::make('photos'),
                TextInput::make('status')
                    ->required()
                    ->default('open'),
                TextInput::make('resolved_by_admin_id')
                    ->numeric(),
                DateTimePicker::make('resolved_at'),
            ]);
    }
}
