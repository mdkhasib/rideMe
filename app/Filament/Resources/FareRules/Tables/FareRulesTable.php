<?php

namespace App\Filament\Resources\FareRules\Tables;

use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class FareRulesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('vehicle_category_id')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('vehicle_class_id')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('service_type')
                    ->searchable(),
                TextColumn::make('driver_type')
                    ->searchable(),
                TextColumn::make('min_per_km')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('max_per_km')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('min_per_hour')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('max_per_hour')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('min_per_day')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('max_per_day')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('effective_from')
                    ->date()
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
                EditAction::make(),
            ])
            ->toolbarActions([
            ]);
    }
}
