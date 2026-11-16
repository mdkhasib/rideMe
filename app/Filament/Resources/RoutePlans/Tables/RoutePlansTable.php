<?php

namespace App\Filament\Resources\RoutePlans\Tables;

use App\Filament\AdminActions;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class RoutePlansTable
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
                TextColumn::make('driver_user_id')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('vehicle_id')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('service_type')
                    ->searchable(),
                TextColumn::make('driver_type')
                    ->searchable(),
                TextColumn::make('title')
                    ->searchable(),
                TextColumn::make('start_date')
                    ->date()
                    ->sortable(),
                TextColumn::make('end_date')
                    ->date()
                    ->sortable(),
                TextColumn::make('departure_time')
                    ->time()
                    ->sortable(),
                TextColumn::make('arrival_window_minutes')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('distance_km')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('seats_offered')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('fare_per_seat')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('min_seats_to_confirm')
                    ->numeric()
                    ->sortable(),
                IconColumn::make('women_only')
                    ->boolean(),
                TextColumn::make('weekly_price')
                    ->money()
                    ->sortable(),
                TextColumn::make('monthly_price')
                    ->money()
                    ->sortable(),
                TextColumn::make('yearly_price')
                    ->money()
                    ->sortable(),
                TextColumn::make('luggage_kg_included')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('extra_luggage_fee_per_kg')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('status')
                    ->searchable(),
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
                ...AdminActions::routePlan(),
            ])
            ->toolbarActions([
            ]);
    }
}
