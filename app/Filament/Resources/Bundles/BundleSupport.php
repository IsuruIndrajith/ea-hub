<?php

namespace App\Filament\Resources\Bundles;

use App\Actions\SyncBundleToStore;
use App\Filament\Resources\EaCategories\EaCategoryResource;
use App\Models\Bundle;
use App\Models\Ea;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\MarkdownEditor;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;

/** Shared form/table/page logic for the Memberships and EA Bundles resources. */
class BundleSupport
{
    public static function isAdmin(): bool
    {
        return auth()->user()?->hasRole('admin') ?? false;
    }

    /** Attachable EA = ProductPage.status published (spec P2.3). */
    public static function publishedEas(): Builder
    {
        return Ea::query()->whereHas('productPage', fn ($q) => $q->where('status', 'published'));
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->required()->maxLength(255),
            TextInput::make('slug')->required()->maxLength(255)->regex('/^[a-z0-9]+(-[a-z0-9]+)*$/')
                ->unique(ignoreRecord: true)->rules([fn () => EaCategoryResource::reservedRule()])
                ->helperText('URL slug. Changing it keeps the same store record.'),
            Textarea::make('short_description')->rows(3),
            MarkdownEditor::make('long_description')->helperText('Shown on the detail page.'),
            SpatieMediaLibraryFileUpload::make('image')->collection('image')->image()
                ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])->maxSize(5120),
            Select::make('status')->options(['draft' => 'Draft', 'published' => 'Published'])->default('draft')
                ->disabled(fn () => ! self::isAdmin())->dehydrated(fn () => self::isAdmin())
                ->helperText('Only admins can publish or unpublish.'),
            TextInput::make('meta_title')->maxLength(255),
            TextInput::make('meta_description')->maxLength(255),
            TextInput::make('price_cents')->label('Price (USD)')->numeric()->minValue(0)->prefix('$')
                ->formatStateUsing(fn ($state) => $state === null ? null : $state / 100)
                ->dehydrateStateUsing(fn ($state) => ($state === null || $state === '') ? null : (int) round($state * 100))
                ->helperText('Optional. Leave empty for no price.'),
            TextInput::make('checkout_product_id')->label('Checkout product ID')->regex('/^\d{1,20}$/')
                ->helperText('BestForexTool product ID, digits only.'),
            TextInput::make('checkout_variation_id')->label('Checkout variation ID')->regex('/^\d{1,20}$/'),
            Repeater::make('items')->label('Included EAs (drag to reorder)')->reorderable()->defaultItems(0)->addActionLabel('Add EA')
                ->schema([
                    Select::make('ea_id')->label('EA')->required()->searchable()->distinct()
                        ->getSearchResultsUsing(fn (string $search) => self::publishedEas()->where('name', 'like', "%{$search}%")->limit(50)->pluck('name', 'id'))
                        ->getOptionLabelUsing(fn ($value) => Ea::find($value)?->name)
                        ->rules([Rule::exists('product_pages', 'ea_id')->where('status', 'published')])
                        ->validationMessages(['exists' => 'Only EAs with a published product page can be attached.']),
                ])->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('name')->columns([
            TextColumn::make('name')->searchable(),
            TextColumn::make('slug'),
            TextColumn::make('status')->badge(),
            TextColumn::make('eas_count')->counts('eas')->label('EAs'),
        ])->recordActions([EditAction::make()]);
    }

    /** Load pivot rows into the repeater, in position order. */
    public static function fillItems(Bundle $record, array $data): array
    {
        $data['items'] = $record->eas()->get()->map(fn ($ea) => ['ea_id' => $ea->id])->all();

        return $data;
    }

    /** Repeater row order = position. */
    public static function saveItems(Bundle $record, array $data): void
    {
        $sync = [];
        foreach (array_values($data['items'] ?? []) as $i => $row) {
            $sync[$row['ea_id']] = ['position' => $i];
        }
        $record->eas()->sync($sync);
    }

    /** After a save: items, then store sync when the record is published. */
    public static function afterSave(Bundle $record, array $data): void
    {
        self::saveItems($record, $data);
        if ($record->status === 'published') {
            app(SyncBundleToStore::class)->run($record);
        }
    }

    public static function statusAction(string $name, string $label, string $status, string $color): Action
    {
        return Action::make($name)->label($label)->color($color)->requiresConfirmation()
            ->visible(fn ($livewire) => self::isAdmin() && $livewire->getRecord()->status !== $status)
            ->action(function ($livewire) use ($status) {
                $record = $livewire->getRecord();
                $record->update(['status' => $status]);
                $livewire->refreshFormData(['status']);
                app(SyncBundleToStore::class)->run($record);
            });
    }

    public static function deleteAction(): DeleteAction
    {
        return DeleteAction::make()->visible(fn () => self::isAdmin());
    }
}
