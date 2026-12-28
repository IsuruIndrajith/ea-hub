<?php

namespace App\Filament\Resources\Eas\Pages;

use App\Actions\PublishSetReviewToStore;
use App\Actions\PublishToStore;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Validation\ValidationException;

/** The two synchronous "send to Top10EA" header actions, shared by the EA View and Edit pages. */
trait SendsToStore
{
    private const REPLACES = 'If a draft is already waiting there, this replaces its text, including edits made in Top10EA. Pictures added there are kept.';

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
                ->modalDescription('Sends the product page (content, SEO title, meta description, images and suggested slug) to Top10EA as a draft. It is reviewed and published there. '.self::REPLACES)
                ->fillForm(fn () => [
                    'price_cents' => $this->record->productPage?->last_send_price_cents,
                    'sale_price_cents' => $this->record->productPage?->last_send_sale_price_cents,
                ])
                ->form([
                    self::price('price_cents', 'Original price (USD)'),
                    self::price('sale_price_cents', 'Sale price (USD)'),
                ])
                ->action(function (array $data): void {
                    $overrides = [
                        'price_cents' => (int) $data['price_cents'],
                        'sale_price_cents' => (int) $data['sale_price_cents'],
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
                ->modalDescription('Sends the set review with its set files and profiles to Top10EA as a draft. It is reviewed and published there. '.self::REPLACES)
                ->action(fn () => $this->sendToStore(
                    'Set review',
                    $this->record->setReview,
                    fn () => app(PublishSetReviewToStore::class)->run($this->record),
                    'set-reviews',
                    ['status' => 'sent'], // only on success
                )),
        ];
    }

    /** Typed in dollars, stored and sent in cents (same as the bundle form). */
    private static function price(string $name, string $label): TextInput
    {
        return TextInput::make($name)->label($label)->prefix('$')->numeric()->required()->minValue(0)->maxValue(999999.99)
            ->formatStateUsing(fn ($state) => $state === null ? null : $state / 100)
            ->dehydrateStateUsing(fn ($state) => (int) round($state * 100));
    }

    /** Hook: the Edit page saves the form first (a validation error stops the send). */
    protected function beforeSend(): void {}

    /** @param  array<string, mixed>  $onSuccess  extra columns written only when the store accepted the send */
    private function sendToStore(string $label, ?Model $row, \Closure $send, string $adminPath, array $onSuccess = []): void
    {
        $this->beforeSend();
        set_time_limit(300); // the store downloads images during the sync
        $before = $row?->updated_at;

        try {
            $result = $send();

            $pending = ! empty($result['pending_draft']);
            $failedImages = (int) ($result['images']['failed'] ?? 0);
            $notes = [];
            if ($failedImages > 0) {
                $notes[] = "Sent, but {$failedImages} image(s) could not be copied to Top10EA. The store still links to the hub copy. Top10EA will not publish until each one is replaced there, or fixed here and resent.";
            }
            if (! empty($result['ignored_fields'])) {
                $notes[] = 'Ignored fields: '.implode(', ', (array) $result['ignored_fields']).'.';
            }

            // Status becomes sent only if nobody edited the row while the send was running.
            $edited = $row && $row->newQuery()->whereKey($row->getKey())->value('updated_at') != $before;
            $row?->forceFill([
                'last_sent_at' => now(),
                'last_send_ok' => true,
                'last_send_message' => mb_substr(implode(' ', $notes), 0, 500) ?: null,
            ] + ($edited ? [] : $onSuccess))->saveQuietly();

            $notification = Notification::make()
                ->title($pending ? 'Sent as a new draft in the content editor' : ($failedImages > 0 ? "{$label} sent with a problem" : "{$label} sent to Top10EA"))
                ->body($notes ? implode("\n", $notes) : null)
                ->{$notes ? 'warning' : 'success'}()->persistent();
            if ($id = (int) ($result['data']['id'] ?? 0)) {
                $url = rtrim((string) config('services.ea_store.url'), '/')."/admin/{$adminPath}/{$id}/edit";
                $notification->actions([Action::make('open')->label('Open in Top10EA admin')->url($url)->openUrlInNewTab()]);
            }
            $notification->send();
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            report($e);
            $message = $this->withHints($e);
            try {
                // saveQuietly: the "edited a sent page -> generated" model hook must not fire for bookkeeping.
                $row?->forceFill([
                    'last_sent_at' => now(), 'last_send_ok' => false, 'last_send_message' => mb_substr($message, 0, 500),
                ])->saveQuietly();
            } catch (\Throwable $inner) {
                report($inner);
            }
            Notification::make()->title("{$label} send failed")->body($message)->danger()->persistent()->send();
        }
        $this->record->unsetRelations();
    }

    private function withHints(\Throwable $e): string
    {
        $m = $e->getMessage();
        $timeout = (bool) preg_match('/timed out|timeout|cURL error 28|Maximum execution time|HTTP 50[234]/i', $m);
        if ($e instanceof ConnectionException || $timeout) {
            $m .= ' The store may still have saved it; it is safe to resend.';
        }
        if ($timeout) {
            $m .= " Running locally? Serve the hub's /storage on a second server; see docs/LOCAL_SETUP.md";
        }

        return $m;
    }
}
