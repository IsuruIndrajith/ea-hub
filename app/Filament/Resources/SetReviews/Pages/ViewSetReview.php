<?php

namespace App\Filament\Resources\SetReviews\Pages;

use App\Filament\Resources\SetReviews\SetReviewResource;
use App\Jobs\SyncSetReviewToStore;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;

class ViewSetReview extends ViewRecord
{
    protected static string $resource = SetReviewResource::class;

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

            Action::make('publish_set_review')
                ->label('Publish Set Review')
                ->icon(Heroicon::OutlinedArrowUpTray)
                ->color('success')
                ->requiresConfirmation()
                ->visible(fn () => $isAdmin() && $this->record->status === 'in_review')
                ->action(function (): void {
                    $ea = $this->record->ea;
                    if (! $ea) {
                        Notification::make()->title('No EA linked')->danger()->send();

                        return;
                    }
                    SyncSetReviewToStore::dispatch($ea->id, $this->record->id, true);
                    Notification::make()->title('Queued for publishing')
                        ->body("Syncing \"{$ea->name}\" set review — refresh in a moment.")
                        ->info()->send();
                }),

            Action::make('unpublish')
                ->label('Unpublish')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('gray')
                ->requiresConfirmation()
                ->visible(fn () => $isAdmin() && $this->record->status === 'published')
                ->action(function (): void {
                    $ea = $this->record->ea;
                    if (! $ea) {
                        Notification::make()->title('No EA linked')->danger()->send();

                        return;
                    }
                    SyncSetReviewToStore::dispatch($ea->id, $this->record->id, false);
                    Notification::make()->title('Queued for unpublishing')
                        ->body("Will hide \"{$ea->name}\" set review — refresh in a moment.")
                        ->info()->send();
                }),
        ];
    }
}
