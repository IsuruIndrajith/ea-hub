<?php

namespace App\Actions;

use App\Models\Bundle;
use App\Services\EaStoreClient;
use Filament\Notifications\Notification;
use RuntimeException;

class SyncBundleToStore
{
    /** @return array<string, mixed> */
    public function payload(Bundle $bundle): array
    {
        $image = $bundle->getFirstMediaUrl('image');
        if ($image !== '' && ! preg_match('#^https?://#i', $image)) {
            $image = url($image);
        }

        $payload = [
            'hub_id' => $bundle->id,
            'type' => $bundle->type,
            'name' => $bundle->name,
            'slug' => $bundle->slug,
            'short_description' => $bundle->short_description,
            'long_description' => $bundle->long_description,
            'is_published' => $bundle->status === 'published',
            'meta_title' => $bundle->meta_title,
            'meta_description' => $bundle->meta_description,
            'price_cents' => $bundle->price_cents,
            'checkout_product_id' => $bundle->checkout_product_id,
            'checkout_variation_id' => $bundle->checkout_variation_id,
            'items' => $bundle->eas()->get()
                ->map(fn ($ea) => ['ea_slug' => $ea->slug, 'position' => (int) $ea->pivot->position])->values()->all(),
        ];
        if ($bundle->type === Bundle::TYPE_MEMBERSHIP) {
            $payload['plans'] = $bundle->plans ?: null;
        }
        if ($image !== '') {
            $payload['image_url'] = $image;
        }

        return $payload;
    }

    /** Sync inline (not queued) so skipped_items can be shown to the editor. */
    public function run(Bundle $bundle): ?array
    {
        try {
            $result = app(EaStoreClient::class)->syncBundle($this->payload($bundle));
        } catch (RuntimeException $e) {
            Notification::make()->title('Store sync failed')->body($e->getMessage())->danger()->send();

            return null;
        }

        $skipped = (array) ($result['skipped_items'] ?? []);
        $kept = (array) ($result['skipped_locked'] ?? []);
        $lines = array_filter([
            $skipped ? 'Skipped (unknown in store): '.implode(', ', $skipped) : null,
            $kept ? 'Kept by store editor: '.implode(', ', $kept) : null,
        ]);
        $n = Notification::make()->title('Synced to store');
        $lines ? $n->body(implode("\n", $lines))->warning() : $n->success();
        $n->send();

        return $result;
    }
}
