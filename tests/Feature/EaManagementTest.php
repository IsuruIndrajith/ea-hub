<?php

namespace Tests\Feature;

use App\Filament\Resources\Eas\Pages\CreateEa;
use App\Models\Ea;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Filament\Panel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class EaManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        if (! extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('The SQLite PDO driver is required for this test suite.');
        }

        parent::setUp();
    }

    public function test_ea_slug_and_keyword_fields_are_persisted(): void
    {
        $ea = Ea::factory()->create([
            'name' => 'Atlas Trend EA',
            'version' => '2.1',
            'primary_keywords' => ['trend trading'],
        ]);

        $this->assertSame('atlas-trend-ea', $ea->slug);
        $this->assertSame(['trend trading'], $ea->fresh()->primary_keywords);
    }

    public function test_ea_can_be_created_with_only_its_name(): void
    {
        $ea = Ea::query()->create(['name' => 'Minimal EA']);

        $this->assertSame('Minimal EA', $ea->fresh()->name);
        $this->assertNull($ea->fresh()->version);
        $this->assertNull($ea->fresh()->vendor_url);
        $this->assertNull($ea->fresh()->primary_keywords);
        $this->assertCount(0, $ea->signals);
    }

    public function test_only_active_users_with_hub_roles_can_access_the_panel(): void
    {
        $this->seed(RoleSeeder::class);

        $editor = User::factory()->create(['is_active' => true]);
        $editor->assignRole('editor');
        $panel = \Mockery::mock(Panel::class);
        $this->assertTrue($editor->canAccessPanel($panel));

        $inactive = User::factory()->create(['is_active' => false]);
        $inactive->assignRole('admin');
        $this->assertFalse($inactive->canAccessPanel($panel));

        $unassigned = User::factory()->create(['is_active' => true]);
        $this->assertFalse($unassigned->canAccessPanel($panel));
    }

    // ─── Slug: version-free, collisions blocked (never a silent suffix) ──────

    public static function slugCases(): array
    {
        return [
            ['One Shoot AI MT5 v616', 'one-shoot-ai-mt5'],
            ['ONE SHOOT AI MT5 v6.16', 'one-shoot-ai-mt5'],
            ['Gold EA v6 MT5', 'gold-ea-mt5'],
            ['Gold EA V1.2.3', 'gold-ea'],
            ['Gold EA version 6', 'gold-ea'],
            ['Gold EA ver 2', 'gold-ea'],
            ['Gold EA v6_16', 'gold-ea'],
            ['Gold EA V 6.16', 'gold-ea'],
            ['V2 Trend', 'v2-trend'],
            ['V3 Killer', 'v3-killer'],
            ['Pro V8 Engine', 'pro-v8-engine'],
            ['Gold Scalper 2000', 'gold-scalper-2000'],
            ['AI 3 Pairs', 'ai-3-pairs'],
            ['Forex 4 Hour', 'forex-4-hour'],
            ['Pro EA 2.0', 'pro-ea-20'],
            ['Trade MT5 Robot', 'trade-mt5-robot'],
            ['v2', 'ea'],
        ];
    }

    #[DataProvider('slugCases')]
    public function test_slug_strips_version_tokens_but_keeps_numbers_in_the_name(string $name, string $slug): void
    {
        $this->assertSame($slug, Ea::baseSlug($name));
    }

    public function test_pattern_list_matches_the_store_copy(): void
    {
        // Same hash is asserted in ea-store tests/Feature/SlugVersionTest.php. Change both copies together.
        $this->assertSame('9bbeb713729d7bd306681d9585524f636c003b01', sha1(json_encode(config('slugs.version_patterns'))));
    }

    public function test_legacy_versioned_slug_is_detected_as_the_same_ea(): void
    {
        $old = Ea::create(['name' => 'Gold Titan v10', 'platform' => 'MT5']);
        Ea::whereKey($old->id)->update(['slug' => 'gold-titan-v10']);

        try {
            Ea::create(['name' => 'Gold Titan v11', 'platform' => 'MT5']);
            $this->fail('expected a validation error');
        } catch (ValidationException $e) {
            $this->assertStringContainsString("existing EA \"Gold Titan v10\" (#{$old->id}", $e->errors()['name'][0]);
            $this->assertStringContainsString('URL slug "gold-titan-v10"', $e->errors()['name'][0]);
        }
        $this->assertSame(1, Ea::count());
    }

    public function test_message_for_a_soft_deleted_ea_says_restore_it(): void
    {
        Ea::create(['name' => 'Gold Titan', 'platform' => 'MT5'])->delete();

        $msg = Ea::slugConflict('Gold Titan v2', 'MT5');
        $this->assertStringContainsString('deleted EA', $msg);
        $this->assertStringContainsString('Restore', $msg);
    }

    public function test_patterns_come_from_config(): void
    {
        config(['slugs.version_patterns' => []]);
        $this->assertSame('one-shoot-ai-mt5-v616', Ea::baseSlug('One Shoot AI MT5 v616'));
    }

    public function test_version_stays_in_its_own_field_and_slug_ignores_it(): void
    {
        $ea = Ea::create(['name' => 'One Shoot AI MT5 v616', 'version' => 'v6.16', 'platform' => 'MT5']);
        $this->assertSame('one-shoot-ai-mt5', $ea->slug);
        $this->assertSame('v6.16', $ea->fresh()->version);
        $this->assertSame('One Shoot AI MT5 v616', $ea->fresh()->name); // title keeps the version

        $ea->update(['version' => 'v7']);
        $this->assertSame('one-shoot-ai-mt5', $ea->fresh()->slug);
    }

    public function test_new_version_of_the_same_ea_is_blocked_with_pointer_to_the_existing_record(): void
    {
        $first = Ea::create(['name' => 'Gold Titan v10', 'version' => 'v10', 'platform' => 'MT5']);

        try {
            Ea::create(['name' => 'Gold Titan v11', 'version' => 'v11', 'platform' => 'MT5']);
            $this->fail('expected a validation error');
        } catch (ValidationException $e) {
            $msg = $e->errors()['name'][0];
            $this->assertStringContainsString("new version of the existing EA \"Gold Titan v10\" (#{$first->id}", $msg);
            $this->assertStringContainsString('gold-titan-2', $msg);
        }
        $this->assertSame(1, Ea::count());
    }

    public function test_different_ea_with_the_same_slug_is_blocked_with_a_suggestion(): void
    {
        Ea::create(['name' => 'Gold Titan', 'platform' => 'MT5']);

        try {
            Ea::create(['name' => 'Gold Titan v2', 'platform' => 'MT4']);
            $this->fail('expected a validation error');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('Another EA', $e->errors()['name'][0]);
            $this->assertStringContainsString('gold-titan-2', $e->errors()['name'][0]);
        }
    }

    public function test_unrelated_edit_of_an_old_versioned_slug_does_not_change_or_fail(): void
    {
        $ea = Ea::create(['name' => 'Old Bot', 'platform' => 'MT5']);
        Ea::whereKey($ea->id)->update(['slug' => 'old-bot-v1']);
        Ea::create(['name' => 'Other', 'platform' => 'MT5']);

        $ea->fresh()->update(['myfxbook_gain' => '12%']);
        $this->assertSame('old-bot-v1', $ea->fresh()->slug);
    }

    public function test_create_form_shows_the_collision_message_on_the_name_field(): void
    {
        $this->seed(RoleSeeder::class);
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole('admin');
        $this->actingAs($user);
        Ea::create(['name' => 'Gold Titan', 'platform' => 'MT5']);

        Livewire::test(CreateEa::class)
            ->fillForm(['name' => 'Gold Titan v2', 'platform' => 'MT5'])
            ->call('create')->assertHasFormErrors(['name']);
        $this->assertSame(1, Ea::count());

        Livewire::test(CreateEa::class)
            ->fillForm(['name' => 'Silver Titan v2', 'platform' => 'MT5', 'signals' => []])
            ->call('create')->assertHasNoFormErrors();
        $this->assertSame('silver-titan', Ea::where('name', 'Silver Titan v2')->value('slug'));
    }

    // ─── Stage 2.3: vendor_url and vendor_link stay in sync ──────────────────

    public function test_setting_vendor_url_syncs_vendor_link(): void
    {
        $ea = Ea::create(['name' => 'Test EA', 'vendor_url' => 'https://example.com/ea']);

        $this->assertSame('https://example.com/ea', $ea->vendor_url);
        $this->assertSame('https://example.com/ea', $ea->vendor_link);
    }

    public function test_setting_vendor_link_syncs_vendor_url(): void
    {
        $ea = Ea::create(['name' => 'Test EA', 'vendor_link' => 'https://example.com/link']);

        $this->assertSame('https://example.com/link', $ea->vendor_url);
        $this->assertSame('https://example.com/link', $ea->vendor_link);
    }

    // ─── Stage 2.4: JSON array columns round-trip ────────────────────────────

    public function test_json_array_columns_round_trip_through_db(): void
    {
        $ea = Ea::create([
            'name' => 'Array EA',
            'supported_pairs' => ['EURUSD', 'GBPUSD'],
            'primary_keywords' => ['scalper', 'eurusd ea'],
            'secondary_keywords' => ['low drawdown', 'hedging'],
        ]);

        $fresh = $ea->fresh();
        $this->assertIsArray($fresh->supported_pairs);
        $this->assertSame(['EURUSD', 'GBPUSD'], $fresh->supported_pairs);
        $this->assertIsArray($fresh->primary_keywords);
        $this->assertSame(['scalper', 'eurusd ea'], $fresh->primary_keywords);
        $this->assertIsArray($fresh->secondary_keywords);
        $this->assertSame(['low drawdown', 'hedging'], $fresh->secondary_keywords);
    }

    // ─── Stage 2.5: created_by when authenticated ────────────────────────────

    public function test_created_by_is_set_when_user_is_authenticated(): void
    {
        $this->seed(RoleSeeder::class);

        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole('admin');
        $this->actingAs($user);

        $ea = Ea::create(['name' => 'Auth EA', 'version' => 'v1.0']);

        $this->assertSame($user->id, $ea->fresh()->created_by);
    }

    // ─── Stage 2.6: Soft delete hides Ea from default queries ────────────────

    public function test_soft_delete_hides_ea_from_default_queries(): void
    {
        $ea = Ea::create(['name' => 'Deleted EA']);
        $id = $ea->id;

        $ea->delete();

        $this->assertNull(Ea::find($id));
        $this->assertNotNull(Ea::withTrashed()->find($id));
    }
}
