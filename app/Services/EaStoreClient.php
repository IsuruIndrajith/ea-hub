<?php

namespace App\Services;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class EaStoreClient
{
    private string $baseUrl;

    private string $token;

    public function __construct()
    {
        $this->baseUrl = rtrim(config('services.ea_store.url', ''), '/');
        $this->token = config('services.ea_store.token', '');

        if (! $this->baseUrl) {
            throw new RuntimeException('STORE_API_URL is not configured.');
        }
        if (! $this->token) {
            throw new RuntimeException('STORE_API_TOKEN is not configured.');
        }
    }

    /**
     * Push a product payload to the EA Store sync endpoint.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     *
     * @throws RuntimeException
     */
    public function syncProduct(array $payload): array
    {
        $response = Http::withToken($this->token)
            ->timeout(120) // the store downloads the images during sync
            ->acceptJson()
            ->post("{$this->baseUrl}/api/internal/products/sync", $payload);

        if ($response->failed()) {
            $message = $response->json('message') ?? "HTTP {$response->status()} from EA Store.";
            throw new RuntimeException($message);
        }

        return $response->json();
    }

    /**
     * Taxonomy-only update. Returns the raw response so callers can classify 404 / skipped_locked.
     *
     * @param  array<int, string>  $categories
     * @param  array<int, string>  $pairs
     */
    public function syncTaxonomy(string $slug, array $categories, array $pairs, ?string $externalId = null): Response
    {
        return Http::withToken($this->token)
            ->acceptJson()
            ->post("{$this->baseUrl}/api/internal/products/".rawurlencode($slug).'/taxonomy', [
                'external_id' => $externalId,
                'ea_categories' => array_values($categories),
                'currency_pairs' => array_values($pairs),
            ]);
    }

    /**
     * Push a membership/bundle payload. Returns { data, skipped_items }.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     *
     * @throws RuntimeException
     */
    public function syncBundle(array $payload): array
    {
        $response = Http::withToken($this->token)
            ->acceptJson()
            ->post("{$this->baseUrl}/api/internal/bundles/sync", $payload);

        if ($response->failed()) {
            throw new RuntimeException($response->json('message') ?? "HTTP {$response->status()} from EA Store.");
        }

        return $response->json();
    }

    /**
     * Push a set review payload to the EA Store set-review sync endpoint.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     *
     * @throws RuntimeException
     */
    public function syncSetReview(array $payload): array
    {
        $response = Http::withToken($this->token)
            ->timeout(120) // the store downloads the images during sync
            ->acceptJson()
            ->post("{$this->baseUrl}/api/internal/set-reviews/sync", $payload);

        if ($response->failed()) {
            $message = $response->json('message') ?? "HTTP {$response->status()} from EA Store.";
            throw new RuntimeException($message);
        }

        return $response->json();
    }
}
