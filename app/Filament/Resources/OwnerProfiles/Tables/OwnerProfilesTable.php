<?php

namespace App\Filament\Resources\OwnerProfiles\Tables;

use App\Filament\AdminActions;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class OwnerProfilesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('user_id')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('type')
                    ->searchable(),
                TextColumn::make('business_name')
                    ->searchable(),
                TextColumn::make('status')
                    ->searchable(),
                TextColumn::make('rejection_reason')
                    ->searchable(),
                TextColumn::make('reviewed_by_admin_id')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('reviewed_at')
                    ->dateTime()
                    ->sortable(),
                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('updated_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                //
            ])
            ->recordActions([
                ...AdminActions::ownerProfile(),
            ])
            ->toolbarActions([
            ]);
    }
}
