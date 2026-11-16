<?php

namespace App\Filament\Resources\ContactMessages\Tables;

use App\Models\ContactMessage;
use Filament\Actions\Action;
use Filament\Tables\Table;

class ContactMessagesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                //
            ])
            ->filters([
                //
            ])
            ->recordActions([
                Action::make('handled')->label('Mark handled')->color('success')
                    ->visible(fn (ContactMessage $record): bool => $record->status === 'new')
                    ->action(fn (ContactMessage $record) => $record->update(['status' => 'handled'])),
            ])
            ->toolbarActions([
            ]);
    }
}
