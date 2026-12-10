<?php

namespace Tests\Feature;

use App\Actions\PublishToStore;
use App\Filament\Resources\CurrencyPairs\CurrencyPairResource;
use App\Filament\Resources\CurrencyPairs\Pages\CreateCurrencyPair;
use App\Filament\Resources\CurrencyPairs\Pages\EditCurrencyPair;
use App\Filament\Resources\EaCategories\EaCategoryResource;
use App\Filament\Resources\EaCategories\Pages\CreateEaCategory;
use App\Filament\Resources\EaCategories\Pages\EditEaCategory;
use App\Filament\Resources\Eas\Pages\EditEa;
use App\Models\CurrencyPair;
use App\Models\Ea;
use App\Models\EaCategory;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Filament\Actions\DeleteAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class EaTaxonomyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    private function login(string $role = 'admin'): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole($role);
        $this->actingAs($user);

        return $user;
    }

    private function fakeStore(): void
    {
        config(['services.ea_store.url' => 'https://store.test', 'services.ea_store.token' => 't', 'checkout.enabled' => false]);
        Http::fake(['*' => Http::response(['data' => ['id' => 1]], 201)]);
    }

    // P1-AC12 (hub side)
    public function test_seed_creates_12_categories_and_6_pairs_once_and_rerun_does_not_rename(): void
    {
        $this->assertSame(12, EaCategory::count());
        $this->assertSame(6, CurrencyPair::count());
        $this->assertSame('forex-ea', EaCategory::where('slug', 'forex-ea-mt5')->first()->parent->slug);

        EaCategory::where('slug', 'source-code')->update(['name' => 'Renamed', 'is_active' => false]);
        // Re-run only the seed step (up() would fail on the existing tables).
        $m = require base_path('database/migrations/2026_12_01_120000_create_ea_taxonomy_tables.php');
        $seed = new \ReflectionMethod($m, 'seed');
        $seed->invoke($m);
        $seed->invoke($m);

        $this->assertSame(12, EaCategory::count());
        $this->assertSame(6, CurrencyPair::count());
        $row = EaCategory::where('slug', 'source-code')->first();
        $this->assertSame('Renamed', $row->name);
        $this->assertFalse($row->is_active);
    }

    // P1-AC1 (hub side)
    public function test_publish_payload_contains_ticked_category_and_pair_slugs(): void
    {
        $this->fakeStore();
        $ea = Ea::factory()->create();
        $ea->eaCategories()->attach(EaCategory::where('slug', 'forex-ea-mt5')->value('id'));
        $ea->currencyPairs()->attach(CurrencyPair::where('slug', 'xauusd')->value('id'));

        app(PublishToStore::class)->run($ea, ['price_cents' => 100, 'sale_price_cents' => 100]);

        Http::assertSent(fn ($r) => $r['ea_categories'] === ['forex-ea-mt5'] && $r['currency_pairs'] === ['xauusd']);
    }

    public function test_publish_payload_has_empty_arrays_when_nothing_ticked(): void
    {
        $this->fakeStore();

        app(PublishToStore::class)->run(Ea::factory()->create(), ['price_cents' => 100, 'sale_price_cents' => 100]);

        Http::assertSent(fn ($r) => $r['ea_categories'] === [] && $r['currency_pairs'] === []);
    }

    // P1-AC10 + P1-AC11 (hub side)
    public function test_ea_form_saves_and_reloads_multiple_selections_and_new_pair_appears(): void
    {
        $this->login();
        $ea = Ea::factory()->create();
        $mt4 = EaCategory::where('slug', 'forex-ea-mt4')->value('id');
        $mt5 = EaCategory::where('slug', 'forex-ea-mt5')->value('id');
        $src = EaCategory::where('slug', 'source-code')->value('id');
        $group = 'tax_group_'.EaCategory::where('slug', 'forex-ea')->value('id');
        $gold = CurrencyPair::where('slug', 'xauusd')->value('id');
        $eur = CurrencyPair::where('slug', 'eurusd')->value('id');
        $new = CurrencyPair::create(['symbol' => 'USDCHF', 'slug' => 'usdchf', 'sort_order' => 70]);

        Livewire::test(EditEa::class, ['record' => $ea->getRouteKey()])
            ->fillForm([
                $group => [(string) $mt4, (string) $mt5],
                'tax_group_other' => [(string) $src],
                'tax_pairs' => [(string) $gold, (string) $new->id],
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertEqualsCanonicalizing([$mt4, $mt5, $src], $ea->eaCategories()->pluck('ea_categories.id')->all());
        $this->assertEqualsCanonicalizing([$gold, $new->id], $ea->currencyPairs()->pluck('currency_pairs.id')->all());

        Livewire::test(EditEa::class, ['record' => $ea->getRouteKey()])
            ->assertFormSet([$group => [(string) $mt4, (string) $mt5], 'tax_pairs' => [(string) $gold, (string) $new->id]])
            ->fillForm([$group => [(string) $mt4], 'tax_group_other' => [], 'tax_pairs' => [(string) $eur]])
            ->call('save');

        $this->assertSame([$mt4], $ea->eaCategories()->pluck('ea_categories.id')->all());
        $this->assertSame([$eur], $ea->currencyPairs()->pluck('currency_pairs.id')->all());
    }

    // P1-AC24 (hub side)
    public function test_reserved_segments_rejected_for_slug_and_path_first_segment(): void
    {
        $this->login();

        foreach (['tools', 'shop'] as $word) {
            Livewire::test(CreateEaCategory::class)
                ->fillForm(['name' => 'X', 'slug' => $word, 'path' => 'x-path', 'sort_order' => 1, 'is_active' => true])
                ->call('create')->assertHasFormErrors(['slug']);
            Livewire::test(CreateEaCategory::class)
                ->fillForm(['name' => 'X', 'slug' => 'ok-slug', 'path' => $word.'/mt5', 'sort_order' => 1, 'is_active' => true])
                ->call('create')->assertHasFormErrors(['path']);
        }
        Livewire::test(CreateCurrencyPair::class)
            ->fillForm(['symbol' => 'ABC', 'slug' => 'shop', 'sort_order' => 1, 'is_active' => true])
            ->call('create')->assertHasFormErrors(['slug']);
        $this->assertSame(12, EaCategory::count());

        Livewire::test(CreateEaCategory::class)
            ->fillForm(['name' => 'Fine', 'slug' => 'fine-cat', 'path' => 'fine-cat', 'sort_order' => 1, 'is_active' => true])
            ->call('create')->assertHasNoFormErrors();
    }

    public function test_delete_blocked_while_attached_and_taxonomy_admin_only(): void
    {
        $this->login();
        $ea = Ea::factory()->create();
        $cat = EaCategory::where('slug', 'myfxbook-ea')->first();
        $pair = CurrencyPair::where('slug', 'xauusd')->first();
        $ea->eaCategories()->attach($cat->id);
        $ea->currencyPairs()->attach($pair->id);

        Livewire::test(EditEaCategory::class, ['record' => $cat->getRouteKey()])->assertActionHidden(DeleteAction::class);
        Livewire::test(EditCurrencyPair::class, ['record' => $pair->getRouteKey()])->assertActionHidden(DeleteAction::class);

        $free = EaCategory::where('slug', 'source-code')->first();
        Livewire::test(EditEaCategory::class, ['record' => $free->getRouteKey()])->assertActionVisible(DeleteAction::class);

        $this->login('editor');
        $this->assertFalse(EaCategoryResource::canViewAny());
        $this->assertFalse(CurrencyPairResource::canCreate());
        $this->assertFalse(EaCategoryResource::canDelete($free));
    }
}
