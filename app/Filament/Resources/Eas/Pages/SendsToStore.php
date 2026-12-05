<?php

namespace App\Filament\Resources\Eas\Pages;

use App\Actions\PublishSetReviewToStore;
use App\Actions\PublishToStore;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;

/** The two synchronous "send to Top10EA" header actions, shared by the EA View and Edit pages. */
trait SendsToStore
{
    /** @return array<int, Action> */
    protected function sendActions(): array
    {
        $noPage = fn () => ! in_array($this->record->productPage?->status, ['generated', 'sent'], true);
        $noReview = fn () => ! $this->record->setReview;

        return [
            Action::make('send_product_page')
                ->label('Send Product Page to Top10EA')
                ->icon(Heroicon::OutlinedArrowUpTray)
                ->color('success')
                ->disabled($noPage)
                ->tooltip(fn () => $noPage() ? 'Generate the product page first' : null)
                ->modalDescription('Sends the product page (content, SEO title, meta description, images and suggested slug) to Top10EA as a draft. It is reviewed and published there.')
                ->fillForm(fn () => [
                    'price_cents' => $this->record->productPage?->last_send_price_cents,
                    'sale_price_cents' => $this->record->productPage?->last_send_sale_price_cents,
                    'hue' => $this->record->productPage?->last_send_hue ?? 60,
                ])
                ->form([
                    TextInput::make('price_cents')->label('Original price (cents)')
                        ->helperText('e.g. 84900 = $849.00')->numeric()->required()->minValue(0),
                    TextInput::make('sale_price_cents')->label('Sale price (cents)')
                        ->helperText('e.g. 4999 = $49.99')->numeric()->required()->minValue(0),
                    TextInput::make('hue')->label('Card colour hue (0–360)')
                        ->numeric()->minValue(0)->maxValue(360)->default(60),
                ])
                ->action(function (array $data): void {
                    $overrides = [
                        'price_cents' => (int) $data['price_cents'],
                        'sale_price_cents' => (int) $data['sale_price_cents'],
                        'hue' => (int) $data['hue'],
                    ];
                    $this->sendToStore(
                        'Product page',
                        $this->record->productPage,
                        fn () => app(PublishToStore::class)->run($this->record, $overrides),
                        'products',
                        [
                            'status' => 'sent', // only on success
                            'last_send_price_cents' => $overrides['price_cents'],
                            'last_send_sale_price_cents' => $overrides['sale_price_cents'],
                            'last_send_hue' => $overrides['hue'],
                        ],
                    );
                }),

            Action::make('send_set_review')
                ->label('Send Set Review to Top10EA')
                ->icon(Heroicon::OutlinedDocumentText)
                ->color('info')
                ->disabled($noReview)
                ->tooltip(fn () => $noReview() ? 'Generate the set review first' : null)
                ->requiresConfirmation()
                ->modalDescription('Sends the set review with its set files and profiles to Top10EA as a draft. It is reviewed and published there.')
                ->action(fn () => $this->sendToStore(
                    'Set review',
                    $this->record->setReview,
                    fn () => app(PublishSetReviewToStore::class)->run($this->record),
                    'set-reviews',
                )),
        ];
    }

    /** @param  array<string, mixed>  $onSuccess  extra columns written only when the store accepted the send */
    private function sendToStore(string $label, ?Model $row, \Closure $send, string $adminPath, array $onSuccess = []): void
    {
        set_time_limit(300); // the store downloads images during the sync

        try {
            $result = $send();
        } catch (\Throwable $e) {
            report($e);
            // saveQuietly: the "edited a sent page -> generated" model hook must not fire for bookkeeping.
            $row?->forceFill([
                'last_sent_at' => now(), 'last_send_ok' => false, 'last_send_message' => mb_substr($e->getMessage(), 0, 500),
            ])->saveQuietly();
            Notification::make()->title("{$label} send failed")->body($e->getMessage())->danger()->persistent()->send();
            $this->refreshRecord();

            return;
        }

        $notes = [];
        if (! empty($result['frozen'])) {
            $notes[] = 'The store did not change it because it is already in review or published there.';
        }
        if (! empty($result['ignored_fields'])) {
            $notes[] = 'Ignored fields: '.implode(', ', (array) $result['ignored_fields']).'.';
        }
        $row?->forceFill([
            'last_sent_at' => now(), 'last_send_ok' => true,
            'last_send_message' => mb_substr(implode(' ', $notes), 0, 500) ?: null,
        ] + $onSuccess)->saveQuietly();

        $notification = Notification::make()->title("{$label} sent to Top10EA")
            ->body($notes ? implode("\n", $notes) : null)
            ->{$notes ? 'warning' : 'success'}()->persistent();
        if ($id = $result['data']['id'] ?? null) {
            $url = rtrim((string) config('services.ea_store.url'), '/')."/admin/{$adminPath}/{$id}/edit";
            $notification->actions([Action::make('open')->label('Open in Top10EA admin')->url($url)->openUrlInNewTab()]);
        }
        $notification->send();
        $this->refreshRecord();
    }

    private function refreshRecord(): void
    {
        $this->record->unsetRelations();
    }
}
