<?php

namespace App\Filament\Resources\Documents\Schemas;

use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class DocumentForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('documentable_type')
                    ->required(),
                TextInput::make('documentable_id')
                    ->required()
                    ->numeric(),
                TextInput::make('type')
                    ->required(),
                TextInput::make('number'),
                TextInput::make('file_path')
                    ->required(),
                DatePicker::make('expires_on'),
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
