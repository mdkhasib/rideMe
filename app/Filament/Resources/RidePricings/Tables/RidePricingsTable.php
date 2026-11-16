<?php

namespace App\Filament\Resources\RidePricings\Tables;

use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class RidePricingsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('vehicle_category_id')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('base_fare')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('per_km')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('minimum_fare')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('cancellation_fee')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('surge_multiplier')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('search_radius_km')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('offer_seconds')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('search_seconds')
                    ->numeric()
                    ->sortable(),
                IconColumn::make('is_active')
                    ->boolean(),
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
                EditAction::make(),
            ])
            ->toolbarActions([
            ]);
    }
}
