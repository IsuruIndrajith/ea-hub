<?php

namespace App\Filament\Resources\Bundles;

use App\Actions\SyncBundleToStore;
use App\Filament\Resources\EaCategories\EaCategoryResource;
use App\Models\Bundle;
use App\Models\Ea;
use App\Services\CheckoutUrlBuilder;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\MarkdownEditor;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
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

    public static function eaLabel(Ea $ea): string
    {
        return $ea->name.($ea->platform ? " ({$ea->platform})" : '');
    }

    public static function form(Schema $schema, bool $membership = false): Schema
    {
        $kind = $membership ? 'membership' : 'bundle';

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
            TextInput::make('checkout_product_id')->label('bestforextool product ID')->regex('/^\d{1,20}$/')
                ->helperText('The product ID of this bundle/membership on bestforextool.com. In wp-admin go to Products, hover the product and read the ID.'),
            TextInput::make('checkout_variation_id')->label('bestforextool variation ID (optional)')->regex('/^\d{1,20}$/')
                ->helperText("Only for products with options, such as a 1-month / 1-year membership. Leave empty for simple products. Find it under the product's Variations tab in wp-admin."),
            ...($membership ? [self::plansField()] : []),
            Actions::make([
                Action::make('test_checkout_link')->label('Test checkout link')
                    ->icon(Heroicon::OutlinedArrowTopRightOnSquare)->color('gray')->openUrlInNewTab()
                    ->url(fn (Get $get, ?Model $record) => self::testUrl($get('checkout_product_id'), $get('checkout_variation_id'), $get('plans'), $record?->slug ?? 'preview', $membership))
                    ->hidden(fn (Get $get, ?Model $record) => self::testUrl($get('checkout_product_id'), $get('checkout_variation_id'), $get('plans'), $record?->slug ?? 'preview', $membership) === null),
            ])->columnSpanFull(),
            Repeater::make('items')->label('Included EAs')
                ->helperText("Pick the EAs that come with this {$kind}.")
                ->reorderable()->defaultItems(0)->addActionLabel('Add EA')
                ->schema([
                    Select::make('ea_id')->label('EA')->required()->searchable()->distinct()
                        ->getSearchResultsUsing(fn (string $search) => self::publishedEas()->where('name', 'like', "%{$search}%")->limit(50)->get()->mapWithKeys(fn ($e) => [$e->id => self::eaLabel($e)]))
                        ->getOptionLabelUsing(fn ($value) => ($e = Ea::find($value)) ? self::eaLabel($e) : null)
                        ->rules([Rule::exists('product_pages', 'ea_id')->where('status', 'published')])
                        ->validationMessages(['exists' => 'Only EAs with a published product page can be attached.']),
                ])->columnSpanFull(),
        ]);
    }

    private static function plansField(): Repeater
    {
        return Repeater::make('plans')->label('Plans')
            ->helperText('One row per option the buyer can choose, for example 1 month and 1 year. The first plan is selected by default.')
            ->reorderable()->defaultItems(0)->maxItems(6)->addActionLabel('Add plan')->columnSpanFull()->columns(3)
            ->schema([
                TextInput::make('label')->label('Plan name')->helperText('Shown to buyers, for example "1 month".')
                    ->required()->maxLength(40)->distinct(),
                TextInput::make('variation_id')->label('bestforextool variation ID')->required()->rules(['digits_between:1,20']),
                TextInput::make('price_cents')->label('Price (USD, optional)')->numeric()->minValue(0)->prefix('$')
                    ->formatStateUsing(fn ($state) => $state === null ? null : $state / 100)
                    ->dehydrateStateUsing(fn ($state) => ($state === null || $state === '') ? null : (int) round($state * 100)),
            ]);
    }

    /** Hub CheckoutUrlBuilder output; the first plan's variation wins when plans exist. */
    public static function testUrl(?string $product, ?string $variation, ?array $plans, string $slug, bool $membership): ?string
    {
        $first = collect($plans ?? [])->first();
        if ($membership && $first) {
            $variation = $first['variation_id'] ?? null;
        }

        return app(CheckoutUrlBuilder::class)->build($product, $variation, $slug, $membership ? 'membership_page' : 'bundle_page');
    }

    /** Shared publish guard: error message or null. */
    public static function publishError(?string $productId, int $eaCount): ?string
    {
        if (config('checkout.enabled') && empty($productId)) {
            return 'Add a bestforextool product ID before publishing.';
        }

        return $eaCount === 0 ? 'Add at least one EA before publishing.' : null;
    }

    public static function notifyBlocked(string $message): void
    {
        Notification::make()->title('Cannot publish')->body($message)->danger()->send();
    }

    /** Edit-page beforeSave: returns false (and notifies) when a published record would lose its ID or EAs. */
    public static function saveAllowed(Bundle $record, array $data): bool
    {
        if ($record->status !== 'published') {
            return true;
        }
        $error = self::publishError($data['checkout_product_id'] ?? null, count($data['items'] ?? []));
        $error && self::notifyBlocked($error);

        return $error === null;
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('name')->columns([
            TextColumn::make('name')->searchable(),
            TextColumn::make('slug'),
            TextColumn::make('status')->badge(),
            TextColumn::make('eas_count')->counts('eas')->label('EAs'),
            TextColumn::make('no_product_id')->label('')->badge()->color('warning')
                ->state(fn ($record) => config('checkout.enabled') && empty($record->checkout_product_id) ? 'No product ID' : null)
                ->tooltip('Add the bestforextool product ID before publishing.'),
            TextColumn::make('no_eas')->label('')->badge()->color('warning')
                ->state(fn ($record) => $record->eas()->doesntExist() ? 'No EAs' : null)
                ->tooltip('Add at least one EA before publishing.'),
            TextColumn::make('all_unpublished')->label('')->badge()->color('warning')
                ->state(fn ($record) => $record->eas()->exists() && ! $record->eas()->whereHas('productPage', fn ($q) => $q->where('status', 'published'))->exists() ? 'All EAs unpublished' : null)
                ->tooltip('None of the included EAs is published, so visitors will see no EAs. Publishing is still allowed.'),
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
                if ($status === 'published' && ($error = self::publishError($record->checkout_product_id, $record->eas()->count()))) {
                    self::notifyBlocked($error);

                    return;
                }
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
