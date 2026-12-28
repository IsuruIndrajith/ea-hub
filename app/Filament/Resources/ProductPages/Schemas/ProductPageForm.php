<?php

namespace App\Filament\Resources\ProductPages\Schemas;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class ProductPageForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                // Only what is sent to Top10EA. The old columns stay in the database, unused.
                Section::make('SEO')->columns(2)->schema([
                    Select::make('ea_id')->relationship('ea', 'name')->searchable()->preload()->required()->unique(ignoreRecord: true),
                    TextInput::make('meta_title_1')->label('SEO title'),
                    Textarea::make('meta_description'), Textarea::make('short_description'),
                ]),
                Section::make('Product description')->schema([
                    Textarea::make('intro')->label('Description (Markdown)')->rows(20),
                    Textarea::make('key_features')->formatStateUsing(fn ($state) => is_array($state) ? json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) : $state)->dehydrateStateUsing(fn ($state) => $state ? json_decode($state, true, 512, JSON_THROW_ON_ERROR) : null)->rules(['nullable', 'json']),
                    Textarea::make('telegram_support_line'),
                ]),
            ]);
    }
}
