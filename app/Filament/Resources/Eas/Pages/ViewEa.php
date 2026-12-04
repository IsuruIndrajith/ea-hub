<?php

namespace App\Filament\Resources\Eas\Pages;

use App\Actions\GenerateEaContent;
use App\Actions\PublishSetReviewToStore;
use App\Filament\Resources\Eas\EaResource;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;

class ViewEa extends ViewRecord
{
    protected static string $resource = EaResource::class;

    protected function getHeaderActions(): array
    {
        return [
            EditAction::make(),

            Action::make('generate_content')
                ->label('Generate Content')
                ->icon(Heroicon::OutlinedSparkles)
                ->color('success')
                ->form([
                    Select::make('type')
                        ->label('Content type')
                        ->options([
                            'product_page' => 'Product Page',
                            'set_review' => 'Set Review',
                        ])
                        ->required(),
                ])
                ->action(function (array $data): void {
                    try {
                        app(GenerateEaContent::class)->run($this->record, $data['type']);
                        Notification::make()->title('Content generated successfully.')->success()->send();
                    } catch (\Throwable $e) {
                        Notification::make()->title('Generation failed')->body($e->getMessage())->danger()->send();
                    }
                }),

            Action::make('publish_set_review')
                ->label('Send Set Review to Top10EA')
                ->icon(Heroicon::OutlinedDocumentText)
                ->color('info')
                ->requiresConfirmation(true)
                ->modalHeading('Send Set Review to Top10EA')
                ->modalDescription('This will sync the set review blog post to the EA Store. You can publish or un-publish it in the EA Store Filament admin afterward.')
                ->action(function (): void {
                    try {
                        $result = app(PublishSetReviewToStore::class)->run($this->record);

                        $storeUrl = rtrim((string) config('services.ea_store.url', ''), '/');
                        $slug = $result['data']['slug'] ?? null;
                        $blogUrl = $slug ? "{$storeUrl}/blog/{$slug}" : null;

                        Notification::make()
                            ->title('Set Review Sent')
                            ->body($blogUrl
                                ? "Saved to EA Store. <a href=\"{$blogUrl}\" target=\"_blank\" class=\"underline\">View /blog/{$slug}</a>. Toggle \"Published\" in EA Store admin to make it live."
                                : 'Set review saved to EA Store as a draft. Toggle "Published" in EA Store admin to make it live.'
                            )
                            ->success()
                            ->send();
                    } catch (\Throwable $e) {
                        Notification::make()
                            ->title('Set Review Send Failed')
                            ->body($e->getMessage())
                            ->danger()
                            ->send();
                    }
                }),

            Action::make('preview_in_store')
                ->label('Preview in Store')
                ->icon(Heroicon::OutlinedEye)
                ->color('gray')
                ->url(function (): string {
                    $storeUrl = rtrim((string) config('services.ea_store.url', ''), '/');
                    $token = (string) config('services.ea_store.preview_token', '');

                    return "{$storeUrl}/product/{$this->record->slug}?preview_token={$token}";
                })
                ->openUrlInNewTab(),
        ];
    }
}
