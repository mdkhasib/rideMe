<?php

namespace App\Filament\Resources\DriverProfiles\Tables;

use App\Filament\AdminActions;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class DriverProfilesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('user_id')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('driver_type')
                    ->searchable(),
                TextColumn::make('status')
                    ->searchable(),
                TextColumn::make('rejection_reason')
                    ->searchable(),
                TextColumn::make('punctuality_score')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('trips_completed')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('trips_on_time')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('cancellations')
                    ->numeric()
                    ->sortable(),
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
                ...AdminActions::driverProfile(),
            ])
            ->toolbarActions([
            ]);
    }
}
