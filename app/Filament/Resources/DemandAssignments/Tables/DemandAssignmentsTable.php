<?php

namespace App\Filament\Resources\DemandAssignments\Tables;

use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class DemandAssignmentsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('commute_request_id')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('driver_user_id')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('assigned_by_admin_id')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('status')
                    ->searchable(),
                TextColumn::make('route_plan_id')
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
            ])
            ->toolbarActions([
            ]);
    }
}
