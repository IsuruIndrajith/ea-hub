<?php

namespace App\Filament\Resources\Eas\Tables;

use App\Actions\AssignTaxonomy;
use App\Filament\Resources\Eas\Schemas\EaForm;
use App\Models\CurrencyPair;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Radio;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;

class EasTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('version')->searchable(),
                TextColumn::make('vendor_url')->label('Vendor')->limit(35)->url(fn ($state) => $state)->openUrlInNewTab(),
                IconColumn::make('checkout_product_id')
                    ->label('BFX')
                    ->tooltip(fn ($state) => $state ? 'Checkout ID set' : 'No checkout ID — cannot be sold')
                    ->icon(fn ($state) => $state ? Heroicon::OutlinedCheckCircle : Heroicon::OutlinedExclamationTriangle)
                    ->color(fn ($state) => $state ? 'success' : 'warning'),
                TextColumn::make('signals_count')->counts('signals')->label('Signals')->sortable(),
                // TODO(BFX-clicks): add click count column once ea-store exposes it via API (see docs/checkout/API_CONTRACT.md)
                TextColumn::make('creator.name')->label('Created by'),
                TextColumn::make('created_at')->dateTime()->sortable(),
            ])
            ->filters([
                TrashedFilter::make(),
                SelectFilter::make('platform')->options(['MT4' => 'MT4', 'MT5' => 'MT5', 'Both' => 'Both']),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkAction::make('assignTaxonomy')
                    ->label('Assign categories and pairs')
                    ->icon(Heroicon::OutlinedTag)
                    ->deselectRecordsAfterCompletion()
                    ->schema(fn () => [
                        ...EaForm::categoryFields(),
                        CheckboxList::make('tax_pairs')->label('Currency pairs')
                            ->options(CurrencyPair::where('is_active', true)->orderBy('sort_order')->pluck('symbol', 'id')->all())
                            ->columns(3),
                        Radio::make('mode')->options(['add' => 'Add to existing', 'replace' => 'Replace existing'])
                            ->default('add')->required()
                            ->helperText('Replace removes any category or pair on the selected EAs that is not ticked above.'),
                        Checkbox::make('update_store')->label('Also update the live store copy')->default(true),
                    ])
                    ->action(function (Collection $records, array $data): void {
                        $cats = [];
                        foreach ($data as $key => $value) {
                            if (str_starts_with($key, 'tax_group_')) {
                                $cats = array_merge($cats, array_map('intval', (array) $value));
                            }
                        }
                        $store = (bool) ($data['update_store'] ?? false);
                        $c = app(AssignTaxonomy::class)->run(
                            $records, $cats, array_map('intval', $data['tax_pairs'] ?? []), ($data['mode'] ?? 'add') === 'replace', $store);

                        $body = $store
                            ? "{$c['updated']} updated / {$c['not_in_store']} not in store / {$c['kept']} kept by editor / {$c['skipped_live']} skipped (live) / {$c['failed']} failed"
                            : "{$c['updated']} updated in ea-hub only (store not touched)";
                        $n = Notification::make()->title('Categories and pairs assigned')->body($body);
                        ($c['failed'] ? $n->warning() : $n->success())->send();
                    }),
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                    ForceDeleteBulkAction::make(),
                    RestoreBulkAction::make(),
                ]),
            ]);
    }
}
