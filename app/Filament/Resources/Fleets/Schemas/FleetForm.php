<?php

namespace App\Filament\Resources\Fleets\Schemas;

use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class FleetForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('owner_user_id')
                    ->required()
                    ->numeric(),
                TextInput::make('name')
                    ->required(),
            ]);
    }
}
