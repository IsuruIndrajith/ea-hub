<?php

namespace Tests\Feature;

use App\Actions\SyncBundleToStore;
use App\Filament\Resources\Bundles\BundleResource;
use App\Filament\Resources\Bundles\Pages\CreateBundle;
use App\Filament\Resources\Bundles\Pages\EditBundle;
use App\Filament\Resources\Bundles\Pages\ListBundles;
use App\Filament\Resources\Memberships\Pages\ListMemberships;
use App\Models\Bundle;
use App\Models\Ea;
use App\Models\ProductPage;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class BundlesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        config(['services.ea_store.url' => 'https://store.test', 'services.ea_store.token' => 't']);
        Http::fake(['*' => Http::response(['data' => ['id' => 1], 'skipped_items' => ['ghost']], 200)]);
    }

    private function login(string $role = 'admin'): void
    {
        $u = User::factory()->create(['is_active' => true]);
        $u->assignRole($role);
        $this->actingAs($u);
    }

    private function ea(string $status = 'published'): Ea
    {
        $ea = Ea::factory()->create();
        ProductPage::create(['ea_id' => $ea->id, 'status' => $status]);

        return $ea;
    }

    public function test_p2_ac1_resources_list_only_their_own_type(): void
    {
        $this->login();
        $b = Bundle::factory()->create(['type' => 'bundle']);
        $m = Bundle::factory()->create(['type' => 'membership']);

        Livewire::test(ListBundles::class)->assertCanSeeTableRecords([$b])->assertCanNotSeeTableRecords([$m]);
        Livewire::test(ListMemberships::class)->assertCanSeeTableRecords([$m])->assertCanNotSeeTableRecords([$b]);
    }

    public function test_p2_ac1_create_stores_type_and_null_price_by_default(): void
    {
        $this->login();
        Livewire::test(CreateBundle::class)
            ->fillForm(['name' => 'Pack', 'slug' => 'pack', 'checkout_product_id' => '1261'])
            ->call('create')->assertHasNoFormErrors();
        $b = Bundle::firstWhere('slug', 'pack');
        $this->assertSame('bundle', $b->type);
        $this->assertNull($b->price_cents);
    }

    public function test_price_dollars_stored_as_cents_and_bad_checkout_id_rejected(): void
    {
        $this->login();
        Livewire::test(CreateBundle::class)
            ->fillForm(['name' => 'Pack', 'slug' => 'pack', 'price_cents' => '49.5', 'checkout_product_id' => '12ab'])
            ->call('create')->assertHasFormErrors(['checkout_product_id']);
        Livewire::test(CreateBundle::class)
            ->fillForm(['name' => 'Pack', 'slug' => 'pack', 'price_cents' => '49.5'])
            ->call('create')->assertHasNoFormErrors();
        $this->assertSame(4950, Bundle::firstWhere('slug', 'pack')->price_cents);
    }

    public function test_reserved_slug_rejected(): void
    {
        $this->login();
        Livewire::test(CreateBundle::class)
            ->fillForm(['name' => 'X', 'slug' => 'memberships'])
            ->call('create')->assertHasFormErrors(['slug']);
    }

    public function test_p2_ac12_unpublished_ea_cannot_be_attached(): void
    {
        $this->login();
        $bad = $this->ea('draft');
        $b = Bundle::factory()->create();
        Livewire::test(EditBundle::class, ['record' => $b->id])
            ->fillForm(['items' => [['ea_id' => $bad->id]]])
            ->call('save')->assertHasFormErrors();
        $this->assertSame(0, $b->eas()->count());
    }

    public function test_p2_ac2_order_saved_and_payload_follows_position(): void
    {
        $this->login();
        [$a, $bb, $c] = [$this->ea(), $this->ea(), $this->ea()];
        $b = Bundle::factory()->create(['status' => 'published', 'checkout_product_id' => '1261']);
        Livewire::test(EditBundle::class, ['record' => $b->id])
            ->fillForm(['items' => [['ea_id' => $c->id], ['ea_id' => $a->id], ['ea_id' => $bb->id]]])
            ->call('save')->assertHasNoFormErrors();

        $this->assertSame([$c->id, $a->id, $bb->id], $b->eas()->pluck('eas.id')->all());
        $items = app(SyncBundleToStore::class)->payload($b)['items'];
        $this->assertSame([$c->slug, $a->slug, $bb->slug], array_column($items, 'ea_slug'));
        $this->assertSame([0, 1, 2], array_column($items, 'position'));
        Http::assertSent(fn (Request $r) => $r->url() === 'https://store.test/api/internal/bundles/sync'
            && $r->hasHeader('Authorization', 'Bearer t')
            && array_column($r['items'], 'ea_slug') === [$c->slug, $a->slug, $bb->slug]);
    }

    public function test_p2_ac3_payload_uses_stable_hub_id_and_omits_missing_image(): void
    {
        $b = Bundle::factory()->create(['slug' => 'old', 'status' => 'published']);
        $p1 = app(SyncBundleToStore::class)->payload($b);
        $b->update(['slug' => 'new']);
        $p2 = app(SyncBundleToStore::class)->payload($b->fresh());
        $this->assertSame($b->id, $p2['hub_id']);
        $this->assertSame($p1['hub_id'], $p2['hub_id']);
        $this->assertSame('new', $p2['slug']);
        $this->assertTrue($p2['is_published']);
        $this->assertArrayNotHasKey('image_url', $p2);
    }

    public function test_long_description_markdown_sent_unchanged(): void
    {
        $md = '## Title

- **bold** item
- [link](https://x.test)';
        $b = Bundle::factory()->create(['long_description' => $md]);
        $this->assertSame($md, app(SyncBundleToStore::class)->payload($b->fresh())['long_description']);
    }

    public function test_publish_and_unpublish_admin_only_and_sync(): void
    {
        $this->login('editor');
        $b = Bundle::factory()->create(['checkout_product_id' => '1261']);
        $b->eas()->attach($this->ea()->id, ['position' => 0]);
        Livewire::test(EditBundle::class, ['record' => $b->id])->assertActionHidden('publish');

        $this->login('admin');
        Livewire::test(EditBundle::class, ['record' => $b->id])->callAction('publish');
        $this->assertSame('published', $b->fresh()->status);
        Http::assertSent(fn (Request $r) => $r['is_published'] === true);

        Livewire::test(EditBundle::class, ['record' => $b->id])->callAction('unpublish');
        Http::assertSent(fn (Request $r) => $r['is_published'] === false);
    }

    public function test_store_failure_does_not_throw(): void
    {
        Http::swap(new Factory);
        Http::fake(['*' => Http::response(['message' => 'boom'], 500)]);
        $this->assertNull(app(SyncBundleToStore::class)->run(Bundle::factory()->create()));
    }

    public function test_resource_type_constants(): void
    {
        $this->assertSame('bundle', BundleResource::TYPE);
    }
}
