<?php

namespace App\Filament\Resources\CommuteRequests\Tables;

use App\Filament\AdminActions;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class CommuteRequestsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('purpose')->badge()->sortable(),
                TextColumn::make('origin_label')->label('Start')->placeholder('—')->limit(30),
                TextColumn::make('destination_label')->label('Destination')->placeholder('—')->limit(30),
                TextColumn::make('user_id')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('origin_area_id')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('destination_area_id')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('arrive_by')
                    ->time()
                    ->sortable(),
                TextColumn::make('max_fare')
                    ->numeric()
                    ->sortable(),
                IconColumn::make('women_only')
                    ->boolean(),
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
                ...AdminActions::commuteRequest(),
            ])
            ->toolbarActions([
            ]);
    }
}
