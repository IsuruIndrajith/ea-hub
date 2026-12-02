<?php

namespace App\Filament\Resources\EaCategories;

use App\Filament\Resources\EaCategories\Pages\CreateEaCategory;
use App\Filament\Resources\EaCategories\Pages\EditEaCategory;
use App\Filament\Resources\EaCategories\Pages\ListEaCategories;
use App\Models\EaCategory;
use App\Support\ReservedSegments;
use BackedEnum;
use Closure;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class EaCategoryResource extends Resource
{
    protected static ?string $model = EaCategory::class;

    protected static ?string $modelLabel = 'EA category';

    protected static ?string $pluralModelLabel = 'EA Categories';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTag;

    protected static \UnitEnum|string|null $navigationGroup = 'Administration';

    protected static ?int $navigationSort = 50;

    protected static ?string $recordTitleAttribute = 'name';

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

    /** Blocked while any EA still uses the category. */
    public static function canDelete($record): bool
    {
        return self::isAdmin() && ! $record->eas()->exists();
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    /** Fails when the value, or its first path segment, is a reserved URL segment. */
    public static function reservedRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $first = explode('/', trim((string) $value, '/'))[0];
            if (ReservedSegments::isReserved($first)) {
                $fail('"'.$first.'" is a reserved URL segment and cannot be used.');
            }
        };
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->required()->maxLength(255)->helperText('Menu label.'),
            Select::make('parent_id')->label('Parent group')
                ->options(fn (?EaCategory $record) => EaCategory::whereNull('parent_id')
                    ->when($record, fn ($q) => $q->whereKeyNot($record->id))->pluck('name', 'id'))
                ->placeholder('None (top level)')->helperText('Leave empty for a top-level category.'),
            TextInput::make('slug')->required()->maxLength(255)->regex('/^[a-z0-9]+(-[a-z0-9]+)*$/')
                ->unique(ignoreRecord: true)->rules([fn () => self::reservedRule()])
                ->helperText('Key sent to the store. Do not change it unless the store row is changed too.'),
            TextInput::make('path')->required()->maxLength(255)->regex('/^[a-z0-9-]+(\/[a-z0-9-]+)*$/')
                ->unique(ignoreRecord: true)->rules([fn () => self::reservedRule()])
                ->helperText('URL path without leading slash, e.g. forex-ea/mt5.'),
            TextInput::make('sort_order')->numeric()->minValue(0)->maxValue(65535)->default(0)->required(),
            Toggle::make('is_active')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('sort_order')
            ->columns([
                TextColumn::make('name')->searchable(),
                TextColumn::make('slug')->searchable(),
                TextColumn::make('parent.name')->label('Parent'),
                TextColumn::make('eas_count')->counts('eas')->label('EAs'),
                IconColumn::make('is_active')->boolean(),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()->visible(fn ($record) => self::canDelete($record))]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListEaCategories::route('/'),
            'create' => CreateEaCategory::route('/create'),
            'edit' => EditEaCategory::route('/{record}/edit'),
        ];
    }
}
