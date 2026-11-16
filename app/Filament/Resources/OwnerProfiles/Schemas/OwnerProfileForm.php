<?php

namespace App\Filament\Resources\OwnerProfiles\Schemas;

use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class OwnerProfileForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('user_id')
                    ->required()
                    ->numeric(),
                TextInput::make('type')
                    ->required(),
                TextInput::make('business_name'),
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
