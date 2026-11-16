<?php

namespace App\Filament\Resources\CommuteRequests\Schemas;

use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class CommuteRequestForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('user_id')
                    ->required()
                    ->numeric(),
                TextInput::make('origin_area_id')
                    ->required()
                    ->numeric(),
                TextInput::make('destination_area_id')
                    ->required()
                    ->numeric(),
                TimePicker::make('arrive_by')
                    ->required(),
                TextInput::make('days_of_week')
                    ->required(),
                TextInput::make('max_fare')
                    ->numeric(),
                Toggle::make('women_only')
                    ->required(),
                TextInput::make('status')
                    ->required()
                    ->default('open'),
            ]);
    }
}
