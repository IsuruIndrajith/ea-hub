<?php

namespace App\Filament\Resources\Eas\Schemas;

use App\Models\CurrencyPair;
use App\Models\Ea;
use App\Models\EaCategory;
use App\Models\EaSignal;
use App\Services\CheckoutUrlBuilder;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

class EaForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('EA details')
                    ->description('Only the EA name is required. Add the other details when they are available.')
                    ->columns(2)
                    ->schema([
                        TextInput::make('name')->required()->maxLength(255)->live(onBlur: true)
                            ->rules(function (Get $get, ?Model $record): array {
                                $rule = Rule::unique('eas', 'name')->where('version', $get('version'));

                                return [$record ? $rule->ignore($record->getKey()) : $rule, function (string $attribute, $value, \Closure $fail) use ($get, $record) {
                                    if ($record && $record->name === $value) {
                                        return; // unchanged name: the slug is not recomputed
                                    }
                                    if ($message = Ea::slugConflict((string) $value, $get('platform'), $record?->getKey())) {
                                        $fail($message);
                                    }
                                }];
                            }),
                        TextInput::make('version')->nullable()->maxLength(255)->live(onBlur: true),
                        TextInput::make('vendor_url')->label('Vendor site URL')->nullable()->url()->maxLength(255),
                        TextInput::make('platform')->placeholder('MT4, MT5, or Both'),
                        TextInput::make('strategy_type')->placeholder('Breakout, grid, trend following...')
                            ->helperText('Used by the AI in the page title. Write what the EA really does.')->maxLength(255),
                        TextInput::make('product_page_url')->url(),
                        TextInput::make('developer_name'),
                        TextInput::make('developer_profile_link')->label('Developer profile URL')->nullable()->url()->maxLength(255),
                        TagsInput::make('primary_keywords')->nullable()->rules(['nullable', 'array'])->columnSpanFull(),
                        TagsInput::make('secondary_keywords')->columnSpanFull(),
                        Textarea::make('vendor_description')->label('Vendor description (paste from vendor page)')
                            ->helperText('Required to generate the product page. The AI uses only what is written here.')
                            ->rows(8)->nullable()->columnSpanFull(),
                        Textarea::make('review_notes')->label('Top10EA review notes: own backtest/demo observations, verdict')
                            ->helperText('Optional. Passed to the AI as our own findings.')
                            ->rows(5)->nullable()->columnSpanFull(),
                    ]),
                Section::make('Categories and pairs')
                    ->description('Tick every category and currency pair this EA belongs to. These are sent to Top10EA when you send the EA.')
                    ->schema([
                        ...self::categoryFields(),
                        CheckboxList::make('tax_pairs')->label('Currency pairs')
                            ->options(fn () => CurrencyPair::where('is_active', true)->orderBy('sort_order')->pluck('symbol', 'id')->all())
                            ->columns(3)->columnSpanFull(),
                    ]),
                Section::make('Signals')->schema([
                    Repeater::make('signals')->relationship()->defaultItems(0)->deletable(fn () => auth()->user()?->hasRole('admin') ?? false)->schema([
                        Select::make('type')->options(['mql5' => 'MQL5', 'myfxbook' => 'MyFxBook'])->required(),
                        TextInput::make('url')->url()->required()->rules([
                            function (Get $get) {
                                return function (string $attribute, mixed $value, $fail) use ($get): void {
                                    $host = strtolower((string) parse_url((string) $value, PHP_URL_HOST));
                                    $domain = $get('type') === EaSignal::TYPE_MQL5 ? 'mql5.com' : 'myfxbook.com';
                                    if ($host !== $domain && ! str_ends_with($host, '.'.$domain)) {
                                        $fail('The URL must belong to '.$domain.'.');
                                    }
                                };
                            },
                        ])->columnSpanFull(),
                        Textarea::make('notes')->rows(2)->columnSpanFull(),
                    ])->columns(2)->columnSpanFull(),
                ]),
                Section::make('Signal evidence')->columns(2)->schema([
                    SpatieMediaLibraryFileUpload::make('live_signal_images')->collection('live_signal_images')->multiple()->reorderable()->deletable(fn () => auth()->user()?->hasRole('admin') ?? false)->image()->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])->maxSize(5120),
                    SpatieMediaLibraryFileUpload::make('myfxbook_review_images')->collection('myfxbook_review_images')->multiple()->reorderable()->deletable(fn () => auth()->user()?->hasRole('admin') ?? false)->image()->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])->maxSize(5120),
                    SpatieMediaLibraryFileUpload::make('other_result_images')->collection('other_result_images')->label('Other result images')->multiple()->reorderable()->deletable(fn () => auth()->user()?->hasRole('admin') ?? false)->image()->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])->maxSize(5120)->columnSpanFull(),
                ]),
                Section::make('Checkout (BestForexTool)')
                    ->description('Required before sending to Top10EA. Product IDs are numeric WooCommerce IDs.')
                    ->columns(2)
                    ->schema([
                        TextInput::make('checkout_product_id')
                            ->label('BestForexTool Product ID')
                            ->helperText('Find it in WooCommerce → Products → Edit Product → URL (the numeric ID in the address bar). Example: 1261')
                            ->nullable()
                            ->rules(['nullable', 'digits_between:1,20']),
                        TextInput::make('checkout_variation_id')
                            ->label('Variation ID (optional)')
                            ->helperText('Only needed for variable products. Leave blank for simple products.')
                            ->nullable()
                            ->rules(['nullable', 'digits_between:1,20']),
                        Textarea::make('checkout_notes')
                            ->label('Internal notes')
                            ->helperText('Not shown to customers. Use for tracking which EA maps to which BFX product.')
                            ->nullable()
                            ->columnSpanFull(),
                        Actions::make([
                            Action::make('test_checkout_link')
                                ->label('Test checkout link')
                                ->icon(Heroicon::OutlinedArrowTopRightOnSquare)
                                ->url(function (Get $get, ?Model $record): ?string {
                                    return app(CheckoutUrlBuilder::class)->build(
                                        $get('checkout_product_id'),
                                        $get('checkout_variation_id'),
                                        $record?->slug ?? 'preview',
                                    );
                                })
                                ->openUrlInNewTab()
                                ->color('gray'),
                        ])->columnSpanFull(),
                    ]),
                Section::make('SET file images')
                    ->description('Screenshots of the EA input parameters panel used by the set review content generator.')
                    ->schema([
                        SpatieMediaLibraryFileUpload::make('set_file_images')->collection('set_file_images')->label('SET file screenshots')->multiple()->reorderable()->deletable(fn () => auth()->user()?->hasRole('admin') ?? false)->image()->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])->maxSize(5120)->columnSpanFull(),
                    ]),
            ]);
    }

    /** @return array<int, CheckboxList> */
    public static function categoryFields(): array
    {
        $top = EaCategory::with(['children' => fn ($q) => $q->where('is_active', true)->orderBy('sort_order')])
            ->whereNull('parent_id')->where('is_active', true)->orderBy('sort_order')->get();

        $fields = [];
        foreach ($top->filter(fn ($c) => $c->children->isNotEmpty()) as $group) {
            $fields[] = CheckboxList::make('tax_group_'.$group->id)->label($group->name)
                ->options($group->children->pluck('name', 'id')->all())->columns(2);
        }
        $other = $top->filter(fn ($c) => $c->children->isEmpty());
        if ($other->isNotEmpty()) {
            $fields[] = CheckboxList::make('tax_group_other')->label('Other')
                ->options($other->pluck('name', 'id')->all())->columns(2);
        }

        return $fields;
    }

    /** Ids of the assignable options per tax_* field (what the form currently offers). */
    private static function optionIds(): array
    {
        $ids = [];
        foreach (self::categoryFields() as $field) {
            $ids[$field->getName()] = array_keys($field->getOptions());
        }

        return $ids;
    }

    /** Form state for the virtual checkbox fields of an existing EA. */
    public static function taxonomyState(Ea $ea): array
    {
        $selected = $ea->eaCategories()->pluck('ea_categories.id')->all();
        $state = ['tax_pairs' => $ea->currencyPairs()->pluck('currency_pairs.id')->map(fn ($i) => (string) $i)->all()];
        foreach (self::optionIds() as $name => $ids) {
            $state[$name] = array_map('strval', array_values(array_intersect($ids, $selected)));
        }

        return $state;
    }

    /** Persist the ticked boxes; rows not offered by the form (inactive) keep their attachment. */
    public static function saveTaxonomy(Ea $ea, array $input): void
    {
        $offered = array_merge([], ...array_values(self::optionIds()));
        $picked = array_map('intval', array_merge([], ...array_map(fn ($k) => $input[$k] ?? [], array_keys(self::optionIds()))));
        $kept = array_diff($ea->eaCategories()->pluck('ea_categories.id')->all(), $offered);
        $ea->eaCategories()->sync(array_values(array_unique(array_merge($kept, $picked))));

        $pairOffered = CurrencyPair::where('is_active', true)->pluck('id')->all();
        $pairKept = array_diff($ea->currencyPairs()->pluck('currency_pairs.id')->all(), $pairOffered);
        $ea->currencyPairs()->sync(array_values(array_unique(array_merge($pairKept, array_map('intval', $input['tax_pairs'] ?? [])))));
    }
}
