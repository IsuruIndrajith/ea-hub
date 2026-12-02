<?php

namespace Tests\Feature;

use App\Actions\PublishToStore;
use App\Models\Ea;
use App\Services\CheckoutUrlBuilder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

class CheckoutFieldsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        if (! extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('The SQLite PDO driver is required for this test suite.');
        }
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    // ─── Migration ────────────────────────────────────────────────────────────

    public function test_checkout_columns_exist_on_eas_table(): void
    {
        $this->assertTrue(Schema::hasColumn('eas', 'checkout_product_id'));
        $this->assertTrue(Schema::hasColumn('eas', 'checkout_variation_id'));
        $this->assertTrue(Schema::hasColumn('eas', 'checkout_notes'));
    }

    // ─── CheckoutUrlBuilder ───────────────────────────────────────────────────

    public function test_builder_returns_correct_url_with_utm_params(): void
    {
        $url = app(CheckoutUrlBuilder::class)->build('1261', null, 'my-ea');

        $this->assertStringStartsWith('https://bestforextool.com/checkout/', $url);
        $this->assertStringContainsString('add-to-cart=1261', $url);
        $this->assertStringContainsString('utm_source=top10ea', $url);
        $this->assertStringContainsString('utm_medium=product_page', $url);
        $this->assertStringContainsString('utm_campaign=my-ea', $url);
        $this->assertStringNotContainsString('variation_id', $url);
    }

    public function test_builder_appends_variation_id_when_set(): void
    {
        $url = app(CheckoutUrlBuilder::class)->build('1261', '55', 'my-ea');

        $this->assertStringContainsString('variation_id=55', $url);
    }

    public function test_builder_returns_null_when_product_id_empty(): void
    {
        $this->assertNull(app(CheckoutUrlBuilder::class)->build('', null, 'ea'));
        $this->assertNull(app(CheckoutUrlBuilder::class)->build(null, null, 'ea'));
    }

    public function test_builder_returns_null_when_product_id_non_numeric(): void
    {
        $this->assertNull(app(CheckoutUrlBuilder::class)->build('abc', null, 'ea'));
        $this->assertNull(app(CheckoutUrlBuilder::class)->build('12x3', null, 'ea'));
    }

    public function test_builder_returns_null_when_base_url_host_wrong(): void
    {
        config(['checkout.base_url' => 'https://evil.com/checkout/']);

        $this->assertNull(app(CheckoutUrlBuilder::class)->build('1261', null, 'ea'));
    }

    public function test_builder_returns_null_when_checkout_disabled(): void
    {
        config(['checkout.enabled' => false]);

        $this->assertNull(app(CheckoutUrlBuilder::class)->build('1261', null, 'ea'));
    }

    public function test_builder_uses_listing_card_medium(): void
    {
        $url = app(CheckoutUrlBuilder::class)->build('1261', null, 'my-ea', 'listing_card');

        $this->assertStringContainsString('utm_medium=listing_card', $url);
    }

    // ─── Publish guard ────────────────────────────────────────────────────────

    public function test_publish_throws_when_checkout_product_id_missing(): void
    {
        $ea = Ea::factory()->create(['checkout_product_id' => null]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Checkout product ID is required');

        app(PublishToStore::class)->run($ea, [
            'price_cents' => 4999,
            'sale_price_cents' => 2999,
        ]);
    }

    public function test_publish_does_not_throw_guard_when_checkout_product_id_set(): void
    {
        Http::fake(['*' => Http::response(['data' => []], 200)]); // no real store call
        $ea = Ea::factory()->create(['checkout_product_id' => '1261']);

        $guardThrew = false;
        try {
            app(PublishToStore::class)->run($ea, [
                'price_cents' => 4999,
                'sale_price_cents' => 2999,
            ]);
        } catch (RuntimeException $e) {
            if (str_contains($e->getMessage(), 'Checkout product ID')) {
                $guardThrew = true;
            }
        }

        $this->assertFalse($guardThrew, 'Guard should not block an EA that has a checkout_product_id.');
    }

    // ─── Import guard (no import path exists) ─────────────────────────────────

    public function test_update_or_create_does_not_overwrite_checkout_fields(): void
    {
        $ea = Ea::factory()->create([
            'checkout_product_id' => '1261',
            'checkout_variation_id' => '55',
            'checkout_notes' => 'Important notes',
        ]);

        // Simulate an external sync that omits checkout fields (all_other_fields scenario).
        Ea::updateOrCreate(
            ['id' => $ea->id],
            ['name' => 'Updated Name', 'version' => '2.0']
        );

        $ea->refresh();
        $this->assertSame('1261', $ea->checkout_product_id);
        $this->assertSame('55', $ea->checkout_variation_id);
        $this->assertSame('Important notes', $ea->checkout_notes);
    }
}
