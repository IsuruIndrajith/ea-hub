<?php

namespace App\Filament\Resources\CurrencyPairs;

use App\Filament\Resources\CurrencyPairs\Pages\CreateCurrencyPair;
use App\Filament\Resources\CurrencyPairs\Pages\EditCurrencyPair;
use App\Filament\Resources\CurrencyPairs\Pages\ListCurrencyPairs;
use App\Filament\Resources\EaCategories\EaCategoryResource;
use App\Models\CurrencyPair;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class CurrencyPairResource extends Resource
{
    protected static ?string $model = CurrencyPair::class;

    protected static ?string $modelLabel = 'currency pair';

    protected static ?string $pluralModelLabel = 'Currency Pairs';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCurrencyDollar;

    protected static \UnitEnum|string|null $navigationGroup = 'Administration';

    protected static ?int $navigationSort = 51;

    protected static ?string $recordTitleAttribute = 'symbol';

    private static function isAdmin(): bool
    {
        return auth()->user()?->hasRole('admin') ?? false;
    }

    public static function canViewAny(): bool
    {
        return self::isAdmin();
    }

    public static function canCreate(): bool
    {
        return self::isAdmin();
    }

    public static function canEdit($record): bool
    {
        return self::isAdmin();
    }

    /** Blocked while any EA still uses the pair. */
    public static function canDelete($record): bool
    {
        return self::isAdmin() && ! $record->eas()->exists();
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('symbol')->required()->maxLength(32)->regex('/^[A-Z0-9]+$/')
                ->unique(ignoreRecord: true)->helperText('Uppercase, e.g. XAUUSD.'),
            TextInput::make('slug')->required()->maxLength(64)->regex('/^[a-z0-9]+(-[a-z0-9]+)*$/')
                ->unique(ignoreRecord: true)->rules([fn () => EaCategoryResource::reservedRule()])
                ->helperText('Lowercase key sent to the store, e.g. xauusd.'),
            TextInput::make('sort_order')->numeric()->minValue(0)->maxValue(65535)->default(0)->required(),
            Toggle::make('is_active')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('sort_order')
            ->columns([
                TextColumn::make('symbol')->searchable(),
                TextColumn::make('slug')->searchable(),
                TextColumn::make('eas_count')->counts('eas')->label('EAs'),
                IconColumn::make('is_active')->boolean(),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()->visible(fn ($record) => self::canDelete($record))]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCurrencyPairs::route('/'),
            'create' => CreateCurrencyPair::route('/create'),
            'edit' => EditCurrencyPair::route('/{record}/edit'),
        ];
    }
}
