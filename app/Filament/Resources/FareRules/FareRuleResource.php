<?php

namespace App\Filament\Resources\FareRules;

use App\Filament\AdminResource;
use App\Filament\Resources\FareRules\Pages\CreateFareRule;
use App\Filament\Resources\FareRules\Pages\EditFareRule;
use App\Filament\Resources\FareRules\Pages\ListFareRules;
use App\Filament\Resources\FareRules\Schemas\FareRuleForm;
use App\Filament\Resources\FareRules\Tables\FareRulesTable;
use App\Models\FareRule;
use BackedEnum;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class FareRuleResource extends AdminResource
{
    protected static ?string $model = FareRule::class;

    protected static array $roles = ['finance'];

    protected static bool $readOnly = false;

    protected static ?string $group = 'Fares';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    public static function form(Schema $schema): Schema
    {
        return FareRuleForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return FareRulesTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListFareRules::route('/'),
            'create' => CreateFareRule::route('/create'),
            'edit' => EditFareRule::route('/{record}/edit'),
        ];
    }
}
