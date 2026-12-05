<?php

namespace Tests\Feature;

use App\Filament\Resources\Eas\Pages\ListEas;
use App\Models\CurrencyPair;
use App\Models\Ea;
use App\Models\EaCategory;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Filament\Notifications\Notification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class AssignTaxonomyBulkTest extends TestCase
{
    use RefreshDatabase;

    private function runBulk(array $eas, array $data, string $role = 'editor')
    {
        $this->seed(RoleSeeder::class);
        $u = User::factory()->create(['is_active' => true]);
        $u->assignRole($role);
        $this->actingAs($u);
        config(['services.ea_store.url' => 'https://store.test', 'services.ea_store.token' => 't']);

        $sc = EaCategory::where('slug', 'source-code')->first();
        $key = $sc->parent_id ? 'tax_group_'.$sc->parent_id : 'tax_group_other';

        return Livewire::test(ListEas::class)
            ->callTableBulkAction('assignTaxonomy', $eas, array_merge([
                $key => [(string) $sc->id],
                'tax_pairs' => [(string) CurrencyPair::where('slug', 'eurusd')->first()->id],
                'mode' => 'add',
                'update_store' => true,
            ], $data));
    }

    private function note(string $body, bool $warn = false): Notification
    {
        $n = Notification::make()->title('Categories and pairs assigned')->body($body);

        return $warn ? $n->warning() : $n->success();
    }

    // P1-AC13
    public function test_frozen_store_answer_counts_as_skipped_live_not_updated(): void
    {
        $a = Ea::factory()->create(['name' => 'Alpha']);
        Http::fake(["*/products/{$a->slug}/taxonomy" => Http::response(['data' => ['slug' => $a->slug], 'skipped_locked' => [], 'created_inactive' => [], 'frozen' => true])]);

        $this->runBulk([$a], [])->assertNotified($this->note('0 updated / 0 not in store / 0 kept by editor / 1 skipped (live) / 0 failed'));
    }

    public function test_ac13_three_eas_mixed_store_outcomes_as_editor(): void
    {
        $a = Ea::factory()->create(['name' => 'Alpha']);
        $b = Ea::factory()->create(['name' => 'Bravo']);
        $c = Ea::factory()->create(['name' => 'Charlie']);
        Http::fake([
            "*/products/{$a->slug}/taxonomy" => Http::response(['data' => [], 'skipped_locked' => [], 'created_inactive' => []]),
            "*/products/{$b->slug}/taxonomy" => Http::response(['data' => [], 'skipped_locked' => ['ea_categories'], 'created_inactive' => []]),
            "*/products/{$c->slug}/taxonomy" => Http::response(['message' => 'Product not found.'], 404),
        ]);

        $this->runBulk([$a, $b, $c], [])->assertNotified($this->note('1 updated / 1 not in store / 1 kept by editor / 0 skipped (live) / 0 failed'));

        foreach ([$a, $b, $c] as $ea) {
            $this->assertSame(['source-code'], $ea->eaCategories()->pluck('slug')->all());
            $this->assertSame(['eurusd'], $ea->currencyPairs()->pluck('slug')->all());
        }
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), "/products/{$a->slug}/taxonomy")
            && $r['external_id'] === 'ea-hub:ea:'.$a->id && $r['ea_categories'] === ['source-code'] && $r['currency_pairs'] === ['eurusd']);
        Http::assertSentCount(3);
    }

    public function test_replace_mode_sends_exactly_the_selection(): void
    {
        $a = Ea::factory()->create();
        $a->eaCategories()->attach(EaCategory::where('slug', 'forex-ea-mt5')->first());
        $a->currencyPairs()->attach(CurrencyPair::where('slug', 'xauusd')->first());
        Http::fake(['*' => Http::response(['data' => [], 'skipped_locked' => []])]);

        $this->runBulk([$a], ['mode' => 'replace'], 'admin');

        $this->assertSame(['source-code'], $a->eaCategories()->pluck('slug')->all());
        $this->assertSame(['eurusd'], $a->currencyPairs()->pluck('slug')->all());
        Http::assertSent(fn (Request $r) => $r['ea_categories'] === ['source-code'] && $r['currency_pairs'] === ['eurusd']);
    }

    public function test_add_mode_sends_union_of_existing_and_selected(): void
    {
        $a = Ea::factory()->create();
        $a->currencyPairs()->attach(CurrencyPair::where('slug', 'xauusd')->first());
        Http::fake(['*' => Http::response(['data' => [], 'skipped_locked' => []])]);

        $this->runBulk([$a], []);

        Http::assertSent(fn (Request $r) => collect($r['currency_pairs'])->sort()->values()->all() === ['eurusd', 'xauusd']);
    }

    public function test_store_off_sends_no_http(): void
    {
        $a = Ea::factory()->create();
        Http::fake();

        $this->runBulk([$a], ['update_store' => false])
            ->assertNotified($this->note('1 updated in ea-hub only (store not touched)'));

        Http::assertNothingSent();
        $this->assertSame(['source-code'], $a->eaCategories()->pluck('slug')->all());
    }

    public function test_store_500_counts_failed_and_loop_continues(): void
    {
        $a = Ea::factory()->create();
        $b = Ea::factory()->create();
        Http::fake([
            "*/products/{$a->slug}/taxonomy" => Http::response('boom', 500),
            "*/products/{$b->slug}/taxonomy" => Http::response(['data' => [], 'skipped_locked' => []]),
        ]);

        $this->runBulk([$a, $b], [])
            ->assertNotified($this->note('1 updated / 0 not in store / 0 kept by editor / 0 skipped (live) / 1 failed', true));

        Http::assertSentCount(2);
        $this->assertSame(['source-code'], $a->eaCategories()->pluck('slug')->all());
    }
}
