<?php

namespace App\Actions;

use App\Models\Ea;
use App\Services\EaStoreClient;
use Illuminate\Support\Collection;
use Throwable;

class AssignTaxonomy
{
    /**
     * @param  Collection<int, Ea>  $eas
     * @param  array<int, int|string>  $categoryIds
     * @param  array<int, int|string>  $pairIds
     * @return array{updated: int, not_in_store: int, kept: int, skipped_live: int, failed: int}
     */
    public function run(Collection $eas, array $categoryIds, array $pairIds, bool $replace, bool $updateStore): array
    {
        $counts = ['updated' => 0, 'not_in_store' => 0, 'kept' => 0, 'skipped_live' => 0, 'failed' => 0];
        $client = null;

        foreach ($eas as $ea) {
            $replace
                ? $ea->eaCategories()->sync($categoryIds)
                : $ea->eaCategories()->syncWithoutDetaching($categoryIds);
            $replace
                ? $ea->currencyPairs()->sync($pairIds)
                : $ea->currencyPairs()->syncWithoutDetaching($pairIds);

            if (! $updateStore) {
                $counts['updated']++;

                continue;
            }

            try {
                $client ??= app(EaStoreClient::class);
                // Same active-only slug lists and $ea->slug that PublishToStore sends.
                $cats = $ea->eaCategories()->where('is_active', true)->orderBy('sort_order')->pluck('slug')->all();
                $pairs = $ea->currencyPairs()->where('is_active', true)->orderBy('sort_order')->pluck('slug')->all();
                $response = $client->syncTaxonomy($ea->slug, $cats, $pairs, 'ea-hub:ea:'.$ea->id);

                if ($response->status() === 404) {
                    $counts['not_in_store']++;
                } elseif ($response->successful() && $response->json('frozen')) {
                    $counts['skipped_live']++;
                } elseif ($response->successful()) {
                    $response->json('skipped_locked') ? $counts['kept']++ : $counts['updated']++;
                } else {
                    $counts['failed']++;
                }
            } catch (Throwable $e) {
                report($e);
                $counts['failed']++;
            }
        }

        return $counts;
    }
}
