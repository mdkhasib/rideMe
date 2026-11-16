<?php

namespace App\Filament\Resources\RideRequests\Tables;

use App\Filament\AdminActions;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class RideRequestsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('passenger_id')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('vehicle_category_id')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('driver_id')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('vehicle_id')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('pickup_label')
                    ->searchable(),
                TextColumn::make('pickup_lat')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('pickup_lng')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('dropoff_label')
                    ->searchable(),
                TextColumn::make('dropoff_lat')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('dropoff_lng')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('distance_km')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('fare_estimate')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('fare_final')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('commission')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('surge_multiplier')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('payment_method')
                    ->searchable(),
                TextColumn::make('payment_status')
                    ->searchable(),
                TextColumn::make('status')
                    ->searchable(),
                TextColumn::make('start_code')
                    ->searchable(),
                TextColumn::make('search_expires_at')
                    ->dateTime()
                    ->sortable(),
                TextColumn::make('accepted_at')
                    ->dateTime()
                    ->sortable(),
                TextColumn::make('arrived_at')
                    ->dateTime()
                    ->sortable(),
                TextColumn::make('started_at')
                    ->dateTime()
                    ->sortable(),
                TextColumn::make('completed_at')
                    ->dateTime()
                    ->sortable(),
                TextColumn::make('cancelled_at')
                    ->dateTime()
                    ->sortable(),
                TextColumn::make('cancelled_by')
                    ->searchable(),
                TextColumn::make('cancel_reason')
                    ->searchable(),
                TextColumn::make('cancellation_fee')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('refunded_amount')
                    ->numeric()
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
                ...AdminActions::rideRequest(),
            ])
            ->toolbarActions([
            ]);
    }
}
