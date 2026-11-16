<?php

namespace App\Filament\Resources\Vehicles\Tables;

use App\Filament\AdminActions;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class VehiclesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('owner_user_id')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('fleet_id')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('vehicle_category_id')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('vehicle_class_id')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('plate')
                    ->searchable(),
                TextColumn::make('model')
                    ->searchable(),
                TextColumn::make('colour')
                    ->searchable(),
                TextColumn::make('seats')
                    ->numeric()
                    ->sortable(),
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
                ...AdminActions::vehicle(),
            ])
            ->toolbarActions([
            ]);
    }
}
