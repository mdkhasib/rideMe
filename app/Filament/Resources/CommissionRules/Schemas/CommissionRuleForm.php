<?php

namespace App\Filament\Resources\CommissionRules\Schemas;

use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class CommissionRuleForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('service_type')
                    ->required(),
                TextInput::make('percent')
                    ->required()
                    ->numeric(),
            ]);
    }
}
