<?php

namespace Tests\Feature;

use App\Actions\PublishToStore;
use App\Models\Ea;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PublishSignalsTest extends TestCase
{
    use RefreshDatabase;

    public function test_payload_has_deduped_mql5_signal_ids(): void
    {
        config(['services.ea_store.url' => 'https://store.test', 'services.ea_store.token' => 't', 'checkout.enabled' => false]);
        Http::fake(['*' => Http::response(['data' => ['id' => 1]], 201)]);
        $ea = Ea::factory()->create();
        $ea->signals()->create(['type' => 'mql5', 'url' => 'https://www.mql5.com/de/signals/2395236?source=x']);
        $ea->signals()->create(['type' => 'mql5', 'url' => 'https://www.mql5.com/en/signals/2395236']);
        $ea->signals()->create(['type' => 'mql5', 'url' => 'https://www.mql5.com/en/signals/2351091']);
        $ea->signals()->create(['type' => 'myfxbook', 'url' => 'https://www.myfxbook.com/members/a/b/123']);

        app(PublishToStore::class)->run($ea, ['price_cents' => 100, 'sale_price_cents' => 100]);

        Http::assertSent(fn ($r) => $r['signals'] === [['mql5_signal_id' => 2395236], ['mql5_signal_id' => 2351091]]);
    }

    public function test_unparseable_urls_give_empty_signals(): void
    {
        config(['services.ea_store.url' => 'https://store.test', 'services.ea_store.token' => 't', 'checkout.enabled' => false]);
        Http::fake(['*' => Http::response(['data' => ['id' => 1]], 201)]);
        $ea = Ea::factory()->create();
        $ea->signals()->create(['type' => 'mql5', 'url' => 'https://www.mql5.com/en/users/someone']);
        $ea->signals()->create(['type' => 'mql5', 'url' => 'https://www.mql5.com/en/signals/12345678901234567890']);

        app(PublishToStore::class)->run($ea, ['price_cents' => 100, 'sale_price_cents' => 100]);

        Http::assertSent(fn ($r) => $r['signals'] === []);
    }
}
