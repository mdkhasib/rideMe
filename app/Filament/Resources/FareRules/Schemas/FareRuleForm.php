<?php

namespace App\Filament\Resources\FareRules\Schemas;

use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class FareRuleForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('vehicle_category_id')
                    ->required()
                    ->numeric(),
                TextInput::make('vehicle_class_id')
                    ->numeric(),
                TextInput::make('service_type')
                    ->required(),
                TextInput::make('driver_type'),
                TextInput::make('min_per_km')
                    ->numeric(),
                TextInput::make('max_per_km')
                    ->numeric(),
                TextInput::make('min_per_hour')
                    ->numeric(),
                TextInput::make('max_per_hour')
                    ->numeric(),
                TextInput::make('min_per_day')
                    ->numeric(),
                TextInput::make('max_per_day')
                    ->numeric(),
                DatePicker::make('effective_from')
                    ->required(),
            ]);
    }
}
