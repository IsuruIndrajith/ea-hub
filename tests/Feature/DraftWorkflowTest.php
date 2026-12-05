<?php

namespace Tests\Feature;

use App\Actions\GenerateEaContent;
use App\Actions\PublishToStore;
use App\Filament\Resources\Bundles\BundleSupport;
use App\Filament\Resources\Eas\Pages\ViewEa;
use App\Filament\Resources\ProductPages\Pages\ViewProductPage;
use App\Jobs\SyncProductToStore;
use App\Models\Ea;
use App\Models\GeneratedContent;
use App\Models\ProductPage;
use App\Models\PromptTemplate;
use App\Models\User;
use App\Services\DeepSeekClient;
use App\Services\EaStoreClient;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

/** DW-4, DW-5. Data: records created per test with factories (seeded, not production data). */
class DraftWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    private function actAs(string $role): void
    {
        $u = User::factory()->create();
        $u->assignRole($role);
        $this->actingAs($u);
    }

    private function page(string $status, array $o = []): ProductPage
    {
        return ProductPage::create($o + ['ea_id' => Ea::factory()->create(['checkout_product_id' => '1261'])->id, 'status' => $status]);
    }

    // ─── AC2 migration ───────────────────────────────────────────────────────

    public function test_ac2_migration_maps_old_statuses(): void
    {
        $path = 'database/migrations/2026_12_05_100000_map_product_page_status_to_generated_sent.php';
        $ids = [];
        foreach (['draft', 'generated', 'in_review', 'published'] as $s) {
            $ids[$s] = $this->page($s)->id;
        }
        // Migration already ran once on the empty table; run its up() again on the seeded rows.
        $migration = require base_path($path);
        $migration->up();

        $this->assertSame(
            ['draft' => 'generated', 'generated' => 'generated', 'in_review' => 'sent', 'published' => 'sent'],
            array_map(fn ($id) => ProductPage::find($id)->status, $ids),
        );
        $this->assertSame('generated', ProductPage::create(['ea_id' => Ea::factory()->create()->id])->fresh()->status);
    }

    public function test_ac2_migration_rolls_back_and_forward(): void
    {
        $path = 'database/migrations/2026_12_05_100000_map_product_page_status_to_generated_sent.php';
        $sent = $this->page('sent')->id;
        Artisan::call('migrate:rollback', ['--path' => $path]);
        $this->assertSame('published', DB::table('product_pages')->where('id', $sent)->value('status'));
        Artisan::call('migrate', ['--path' => $path]);
        $this->assertSame('sent', DB::table('product_pages')->where('id', $sent)->value('status'));
    }

    // ─── AC3 generation status ───────────────────────────────────────────────

    private function template(): void
    {
        PromptTemplate::create(['type' => GeneratedContent::TYPE_PRODUCT_PAGE, 'name' => 'd', 'body' => 'Generate {{ea_name}}', 'is_active' => true]);
    }

    public function test_ac3_page_is_generating_during_the_call_then_generated_with_seo_filled(): void
    {
        $this->template();
        $page = $this->page('sent');
        $seen = null;
        $this->mock(DeepSeekClient::class)->shouldReceive('chat')->once()->andReturnUsing(function () use ($page, &$seen) {
            $seen = $page->fresh()->status;

            return json_encode(['rank_math_title' => 'T', 'rank_math_description' => 'D', 'short_description' => 'S']);
        });

        app(GenerateEaContent::class)->run($page->ea, GeneratedContent::TYPE_PRODUCT_PAGE);

        $this->assertSame('generating', $seen);
        $page->refresh();
        $this->assertSame(['generated', 'T', 'D'], [$page->status, $page->meta_title_1, $page->meta_description]);
    }

    public function test_ac3_failure_restores_previous_status(): void
    {
        $this->template();
        $page = $this->page('sent');
        $this->mock(DeepSeekClient::class)->shouldReceive('chat')->once()->andThrow(new \RuntimeException('api down'));
        try {
            app(GenerateEaContent::class)->run($page->ea, GeneratedContent::TYPE_PRODUCT_PAGE);
            $this->fail('expected exception');
        } catch (\RuntimeException) {
        }
        $this->assertSame('sent', $page->fresh()->status);

        $this->mock(DeepSeekClient::class)->shouldReceive('chat')->once()->andReturn('not json');
        $this->expectException(\JsonException::class);
        try {
            app(GenerateEaContent::class)->run($page->ea, GeneratedContent::TYPE_PRODUCT_PAGE);
        } finally {
            $this->assertSame('sent', $page->fresh()->status);
        }
    }

    // ─── AC1 no publish actions ──────────────────────────────────────────────

    /** @dataProvider roles */
    public function test_ac1_no_publish_review_or_unpublish_actions_for_any_role(string $role): void
    {
        $this->actAs($role);
        $page = $this->page('generated');
        $test = Livewire::test(ViewProductPage::class, ['record' => $page->getRouteKey()]);
        foreach (['publish_to_store', 'submit_for_review', 'reject', 'unpublish'] as $gone) {
            $test->assertActionDoesNotExist($gone);
        }
        $test->assertActionExists('send_to_top10ea');

        $ea = Livewire::test(ViewEa::class, ['record' => $page->ea->getRouteKey()]);
        $ea->assertActionDoesNotExist('publish_product_page');
        $ea->assertActionExists('send_set_review')->assertActionDoesNotExist('publish_set_review');
        $ea->assertDontSee('Publish Product Page')->assertDontSee('Publish Set Review');
    }

    public static function roles(): array
    {
        return [['admin'], ['editor']];
    }

    // ─── AC4 send ────────────────────────────────────────────────────────────

    public function test_ac4_editor_can_send_generated_and_sent_but_not_while_generating(): void
    {
        $this->actAs('editor');
        foreach (['generated' => true, 'sent' => true, 'generating' => false] as $status => $visible) {
            $page = $this->page($status);
            $t = Livewire::test(ViewProductPage::class, ['record' => $page->getRouteKey()]);
            $visible ? $t->assertActionVisible('send_to_top10ea') : $t->assertActionHidden('send_to_top10ea');
        }
    }

    public function test_ac4_send_queues_the_job_without_an_is_active_option(): void
    {
        Queue::fake();
        $this->actAs('editor');
        $page = $this->page('generated');

        Livewire::test(ViewProductPage::class, ['record' => $page->getRouteKey()])
            ->callAction('send_to_top10ea', ['price_cents' => 9900, 'sale_price_cents' => 4900, 'hue' => 60])
            ->assertHasNoActionErrors();

        Queue::assertPushed(SyncProductToStore::class, function ($job) {
            $o = (fn () => $this->overrides)->call($job);

            return $o === ['price_cents' => 9900, 'sale_price_cents' => 4900, 'hue' => 60];
        });
    }

    public function test_ac4_payload_has_external_id_slug_seo_and_no_publish_keys(): void
    {
        $page = $this->page('generated', ['meta_title_1' => null, 'meta_description' => 'Desc']);
        $ea = $page->ea;
        $sent = null;
        $this->mock(EaStoreClient::class)->shouldReceive('syncProduct')->once()->andReturnUsing(function ($p) use (&$sent) {
            $sent = $p;

            return [];
        });

        (new SyncProductToStore($ea->id, $page->id, ['price_cents' => 1, 'sale_price_cents' => 1]))->handle(app(PublishToStore::class));

        $this->assertSame('ea-hub:ea:'.$ea->id, $sent['external_id']);
        $this->assertSame($ea->slug, $sent['slug']);
        $this->assertSame($ea->name, $sent['meta_title']); // falls back to the EA name
        $this->assertSame('Desc', $sent['meta_description']);
        foreach (['is_active', 'status', 'published_at'] as $k) {
            $this->assertArrayNotHasKey($k, $sent);
        }
        $this->assertSame('sent', $page->fresh()->status);
    }

    public function test_ac4_final_failure_returns_to_generated_even_when_it_was_sent_before(): void
    {
        $page = $this->page('sent');
        (new SyncProductToStore($page->ea_id, $page->id, []))->failed(new \RuntimeException('x'));
        $this->assertSame('generated', $page->fresh()->status);
    }

    // ─── AC5 edit sent -> generated ──────────────────────────────────────────

    public function test_ac5_editing_a_sent_page_sets_it_to_generated(): void
    {
        $page = $this->page('sent');
        $page->update(['meta_description' => 'changed']);
        $this->assertSame('generated', $page->fresh()->status);
    }

    // ─── AC6 bundles ─────────────────────────────────────────────────────────

    public function test_ac6_bundle_picker_lists_sent_pages_only(): void
    {
        $sent = $this->page('sent')->ea;
        $this->page('generated');
        $this->page('generating');

        $this->assertSame([$sent->id], BundleSupport::publishedEas()->pluck('eas.id')->all());
    }
}
