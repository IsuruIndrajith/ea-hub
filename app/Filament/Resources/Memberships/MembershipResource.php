<?php

namespace App\Filament\Resources\Memberships;

use App\Filament\Resources\Bundles\BundleSupport;
use App\Filament\Resources\Memberships\Pages\CreateMembership;
use App\Filament\Resources\Memberships\Pages\EditMembership;
use App\Filament\Resources\Memberships\Pages\ListMemberships;
use App\Models\Bundle;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class MembershipResource extends Resource
{
    public const TYPE = Bundle::TYPE_MEMBERSHIP;

    protected static ?string $model = Bundle::class;

    protected static ?string $modelLabel = 'membership';

    protected static ?string $pluralModelLabel = 'Memberships';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedIdentification;

    protected static ?int $navigationSort = 41;

    protected static ?string $recordTitleAttribute = 'name';

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('type', self::TYPE);
    }

    public static function canDelete($record): bool
    {
        return BundleSupport::isAdmin();
    }

    public static function form(Schema $schema): Schema
    {
        return BundleSupport::form($schema, true);
    }

    public static function table(Table $table): Table
    {
        return BundleSupport::table($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListMemberships::route('/'),
            'create' => CreateMembership::route('/create'),
            'edit' => EditMembership::route('/{record}/edit'),
        ];
    }
}
