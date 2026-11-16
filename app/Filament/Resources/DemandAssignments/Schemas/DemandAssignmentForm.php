<?php

namespace App\Filament\Resources\DemandAssignments\Schemas;

use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class DemandAssignmentForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('commute_request_id')
                    ->required()
                    ->numeric(),
                TextInput::make('driver_user_id')
                    ->required()
                    ->numeric(),
                TextInput::make('assigned_by_admin_id')
                    ->numeric(),
                TextInput::make('status')
                    ->required()
                    ->default('offered'),
                TextInput::make('route_plan_id')
                    ->numeric(),
                Textarea::make('note')
                    ->columnSpanFull(),
            ]);
    }
}
