<?php

namespace App\Filament\Resources\ProductPages\Pages;

use App\Filament\Resources\ProductPages\ProductPageResource;
use App\Jobs\SyncProductToStore;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;

class ViewProductPage extends ViewRecord
{
    protected static string $resource = ProductPageResource::class;

    /** The hub only drafts and sends. Review and publishing happen in the Top10EA backend. */
    protected function getHeaderActions(): array
    {
        return [
            EditAction::make(),

            Action::make('send_to_top10ea')
                ->label('Send to Top10EA')
                ->icon(Heroicon::OutlinedArrowUpTray)
                ->color('success')
                ->modalDescription('Sends the draft (content, SEO title, meta description and suggested slug) to Top10EA as a draft. It is reviewed and published there.')
                ->visible(fn () => in_array($this->record->status, ['generated', 'sent'], true))
                ->form([
                    TextInput::make('price_cents')
                        ->label('Original price (cents)')
                        ->helperText('e.g. 84900 = $849.00')
                        ->numeric()->required()->minValue(0),
                    TextInput::make('sale_price_cents')
                        ->label('Sale price (cents)')
                        ->helperText('e.g. 4999 = $49.99')
                        ->numeric()->required()->minValue(0),
                    TextInput::make('hue')
                        ->label('Card colour hue (0–360)')
                        ->numeric()->minValue(0)->maxValue(360)->default(60),
                ])
                ->action(function (array $data): void {
                    $ea = $this->record->ea;
                    if (! $ea) {
                        Notification::make()->title('No EA linked')->danger()->send();

                        return;
                    }
                    SyncProductToStore::dispatch($ea->id, $this->record->id, [
                        'price_cents' => (int) $data['price_cents'],
                        'sale_price_cents' => (int) $data['sale_price_cents'],
                        'hue' => (int) $data['hue'],
                    ]);
                    Notification::make()->title('Queued for sending')
                        ->body("Sending \"{$ea->name}\" to Top10EA as a draft. Refresh in a moment.")
                        ->info()->send();
                }),
        ];
    }
}
