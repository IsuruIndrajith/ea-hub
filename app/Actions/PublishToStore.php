<?php

namespace App\Actions;

use App\Models\Ea;
use App\Models\ProductPage;
use App\Services\EaStoreClient;
use App\Support\DraftImages;
use RuntimeException;

class PublishToStore
{
    public function __construct(private readonly EaStoreClient $client) {}

    /**
     * Build the sync payload from the EA's edited ProductPage record and push it to the store.
     * ProductPage is the source of truth; GeneratedContent is kept only as a FAQ fallback
     * when no FAQ relation records exist yet.
     *
     * @param  array{price_cents: int, sale_price_cents: int}  $overrides
     * @return array<string, mixed> The store's response data.
     *
     * @throws RuntimeException
     */
    public function run(Ea $ea, array $overrides): array
    {
        if (config('checkout.enabled') && empty($ea->checkout_product_id)) {
            throw new RuntimeException('Checkout product ID is required before sending.');
        }

        $ea->loadMissing([
            'productPage.images',
            'productPage.faqs',
            'eaCategories',
            'currencyPairs',
            'generatedProductPage', // fallback for FAQs before any are manually added
        ]);

        $productPage = $ea->productPage
            ?? ProductPage::firstOrCreate(['ea_id' => $ea->id]);
        $ea->setRelation('productPage', $productPage);

        $payload = [
            'external_id' => 'ea-hub:ea:'.$ea->id, // stable key; the backend decides status, never the hub
            'slug' => $ea->slug,
            'name' => $ea->name,
            'version' => $ea->version ?? 'v1.0',
            'platform' => $ea->platform ?? 'MT5',
            'market' => $this->resolveMarket($ea),
            'categories' => $this->resolveCategories($ea),
            'ea_categories' => $ea->eaCategories->where('is_active', true)->sortBy('sort_order')->pluck('slug')->values()->all(),
            'currency_pairs' => $ea->currencyPairs->where('is_active', true)->sortBy('sort_order')->pluck('slug')->values()->all(),
            'price_cents' => $overrides['price_cents'],
            'sale_price_cents' => $overrides['sale_price_cents'],
            'growth' => $this->parseGrowth($ea->myfxbook_gain),
            'drawdown' => 0,
            'description' => $productPage->short_description ?? '',
            'meta_title' => $productPage->meta_title_1 ?? $ea->name,
            'meta_description' => $productPage->meta_description ?? '',
            'features' => array_values(array_filter((array) ($productPage->key_features ?? []))),
            'vendor_url' => $ea->vendor_url ?? '',
            'myfxbook_link' => $ea->myfxbook_link ?? '',
            'checkout_product_id' => $ea->checkout_product_id,
            'checkout_variation_id' => $ea->checkout_variation_id,
            'signals' => $this->mql5Signals($ea),
            'extended' => $this->buildExtended($productPage, $ea),
        ];

        return $this->client->syncProduct($payload);
    }

    // ─── Helpers ───────────────────────────────────────────────────────────────

    private function buildExtended(ProductPage $productPage, Ea $ea): array
    {
        $pageImages = $productPage->images
            ->map(fn ($i) => [
                'url' => $i->url,
                'alt_text' => $i->alt_text,
                'caption' => $i->caption,
                'section' => $i->section,
            ])->all();

        $media = $ea->getMedia('live_signal_images')
            ->merge($ea->getMedia('myfxbook_review_images'))
            ->merge($ea->getMedia('other_result_images'));
        // A picture already in the text is not repeated in the gallery.
        $mediaImages = $media->whereNotIn('id', DraftImages::ids($productPage->intro))
            ->map(fn ($m) => [
                'url' => Ea::storeUrl($m),
                'alt_text' => $m->name,
                'caption' => null,
                'section' => 'overview',
            ])->values()->all();

        // Use relation records if any have been added; fall back to AI draft FAQs.
        $faqs = $productPage->faqs->isNotEmpty()
            ? $productPage->faqs
                ->map(fn ($f) => ['question' => $f->question, 'answer' => $f->answer])
                ->all()
            : $this->normalizeFaqs(($ea->generatedProductPage?->content ?? [])['faq'] ?? []);

        return [
            'description_md' => DraftImages::fix($productPage->intro, $media),
            'short_description' => $productPage->short_description ?? null,
            'faqs' => $faqs,
            'telegram_support_line' => $productPage->telegram_support_line ?? null,
            'images' => array_merge($pageImages, $mediaImages),
        ];
    }

    private function mql5Signals(Ea $ea): array
    {
        return $ea->signals()->where('type', 'mql5')->pluck('url')
            ->map(fn ($u) => preg_match('#/signals/(\d{1,12})(?!\d)#', (string) $u, $m) ? (int) $m[1] : null)
            ->filter()->unique()->map(fn ($id) => ['mql5_signal_id' => $id])->values()->all();
    }

    private function resolveMarket(Ea $ea): string
    {
        return $ea->pairSymbols()[0] ?? 'All pairs';
    }

    private function resolveCategories(Ea $ea): array
    {
        $cats = [];
        $pairs = array_map('strtoupper', $ea->pairSymbols());

        if (array_intersect($pairs, ['XAUUSD', 'GOLD'])) {
            $cats[] = 'gold-ea';
        }
        if ($ea->platform && str_contains(strtoupper($ea->platform), 'MT')) {
            $cats[] = 'forex-ea';
        }

        return array_values(array_unique($cats)) ?: ['forex-ea'];
    }

    private function parseGrowth(?string $gain): float
    {
        if (! $gain) {
            return 0.0;
        }

        return (float) str_replace(['%', ','], ['', '.'], $gain);
    }

    private function normalizeFaqs(array $faqs): array
    {
        return collect($faqs)
            ->map(fn ($f) => [
                'question' => $f['question'] ?? '',
                'answer' => $f['answer'] ?? '',
            ])
            ->filter(fn ($f) => ! empty($f['question']))
            ->values()
            ->all();
    }
}
