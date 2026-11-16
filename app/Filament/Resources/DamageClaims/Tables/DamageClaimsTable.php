<?php

namespace App\Filament\Resources\DamageClaims\Tables;

use App\Filament\AdminActions;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class DamageClaimsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('rental_booking_id')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('amount_claimed')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('amount_approved')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('status')
                    ->searchable(),
                TextColumn::make('resolved_by_admin_id')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('resolved_at')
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
                ...AdminActions::damageClaim(),
            ])
            ->toolbarActions([
            ]);
    }
}
