<?php

namespace App\Filament\Resources\ProductPages\Pages;

use App\Filament\Resources\ProductPages\ProductPageResource;
use App\Jobs\SyncProductToStore;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;

class ViewProductPage extends ViewRecord
{
    protected static string $resource = ProductPageResource::class;

    protected function getHeaderActions(): array
    {
        $isAdmin = fn () => auth()->user()?->hasRole('admin');

        return [
            EditAction::make(),

            Action::make('submit_for_review')
                ->label('Submit for Review')
                ->icon(Heroicon::OutlinedArrowRight)
                ->color('info')
                ->requiresConfirmation()
                ->visible(fn () => in_array($this->record->status, ['draft', 'generated']))
                ->action(function (): void {
                    $this->record->update(['status' => 'in_review']);
                    $this->refreshFormData(['status']);
                    Notification::make()->title('Submitted for review')->success()->send();
                }),

            Action::make('reject')
                ->label('Reject')
                ->icon(Heroicon::OutlinedXCircle)
                ->color('danger')
                ->requiresConfirmation()
                ->visible(fn () => $isAdmin() && $this->record->status === 'in_review')
                ->action(function (): void {
                    $this->record->update(['status' => 'generated']);
                    $this->refreshFormData(['status']);
                    Notification::make()->title('Sent back for editing')->warning()->send();
                }),

            Action::make('publish_to_store')
                ->label('Publish to Store')
                ->icon(Heroicon::OutlinedArrowUpTray)
                ->color('success')
                ->visible(fn () => $isAdmin() && $this->record->status === 'in_review')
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
                    Toggle::make('is_active')->label('List as active / visible')->default(true),
                ])
                ->action(function (array $data): void {
                    $ea = $this->record->ea;
                    if (! $ea) {
                        Notification::make()->title('No EA linked')->danger()->send();
                        return;
                    }
                    SyncProductToStore::dispatch($ea->id, $this->record->id, [
                        'price_cents'      => (int) $data['price_cents'],
                        'sale_price_cents' => (int) $data['sale_price_cents'],
                        'hue'              => (int) $data['hue'],
                        'is_active'        => (bool) $data['is_active'],
                    ]);
                    Notification::make()->title('Queued for publishing')
                        ->body("Syncing \"{$ea->name}\" to the store — refresh in a moment.")
                        ->info()->send();
                }),

            Action::make('unpublish')
                ->label('Unpublish')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('gray')
                ->requiresConfirmation()
                ->visible(fn () => $isAdmin() && $this->record->status === 'published')
                ->action(function (): void {
                    // shortcut: only marks local status; re-publish with is_active=false to sync the store
                    $this->record->update(['status' => 'draft']);
                    $this->refreshFormData(['status']);
                    Notification::make()->title('Unpublished locally')
                        ->body('Re-publish with is_active=false to hide from the store.')
                        ->warning()->send();
                }),
        ];
    }
}
