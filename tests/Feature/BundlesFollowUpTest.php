<?php

namespace Tests\Feature;

use App\Actions\SyncBundleToStore;
use App\Filament\Resources\Bundles\BundleSupport;
use App\Filament\Resources\Bundles\Pages\CreateBundle;
use App\Filament\Resources\Bundles\Pages\EditBundle;
use App\Filament\Resources\Bundles\Pages\ListBundles;
use App\Filament\Resources\Memberships\Pages\CreateMembership;
use App\Filament\Resources\Memberships\Pages\EditMembership;
use App\Models\Bundle;
use App\Models\Ea;
use App\Models\ProductPage;
use App\Models\User;
use App\Services\CheckoutUrlBuilder;
use Database\Seeders\RoleSeeder;
use Filament\Notifications\Livewire\Notifications;
use Filament\Notifications\NotificationMailbox;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class BundlesFollowUpTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        config(['services.ea_store.url' => 'https://store.test', 'services.ea_store.token' => 't', 'checkout.enabled' => true]);
        Http::fake(['*' => Http::response(['data' => ['id' => 1], 'skipped_items' => ['ghost'], 'skipped_locked' => ['items', 'plans']], 200)]);
        $u = User::factory()->create(['is_active' => true]);
        $u->assignRole('admin');
        $this->actingAs($u);
    }

    private function ea(string $status = 'sent', array $attrs = []): Ea
    {
        $ea = Ea::factory()->create($attrs);
        ProductPage::create(['ea_id' => $ea->id, 'status' => $status]);

        return $ea;
    }

    public function test_ac1_labels_and_helpers_verbatim(): void
    {
        Livewire::test(CreateMembership::class)
            ->assertSee('bestforextool product ID')->assertSee('bestforextool variation ID (optional)')
            ->assertSee('Pick the EAs that come with this membership.')->assertSee('Plans')
            ->assertSee('One row per option the buyer can choose, for example 1 month and 1 year. The first plan is selected by default.')
            ->assertSee('In wp-admin go to Products, hover the product and read the ID.');
        Livewire::test(CreateBundle::class)->assertSee('Pick the EAs that come with this bundle.')->assertDontSee('One row per option');
    }

    public function test_ac2_picker_label_published_only(): void
    {
        $this->ea('sent', ['name' => 'Alpha', 'platform' => 'MT5']);
        $this->ea('generated', ['name' => 'Alpine']);
        $this->ea('sent', ['name' => 'Alpaca', 'platform' => null]);
        $labels = BundleSupport::publishedEas()->where('name', 'like', '%Alp%')->get()->map(fn ($e) => BundleSupport::eaLabel($e))->all();
        $this->assertEqualsCanonicalizing(['Alpha (MT5)', 'Alpaca'], $labels);
    }

    public function test_ac4_plan_validation(): void
    {
        $m = Bundle::factory()->create(['type' => 'membership']);
        Livewire::test(EditMembership::class, ['record' => $m->id])
            ->fillForm(['plans' => [['label' => '1 month', 'variation_id' => '1.5', 'price_cents' => null]]])
            ->call('save')->assertHasFormErrors();
        Livewire::test(EditMembership::class, ['record' => $m->id])
            ->fillForm(['plans' => [['label' => 'x', 'variation_id' => '2001', 'price_cents' => '19'], ['label' => 'x', 'variation_id' => '2002', 'price_cents' => null]]])
            ->call('save')->assertHasFormErrors();
        Livewire::test(EditMembership::class, ['record' => $m->id])
            ->fillForm(['checkout_variation_id' => 'x1'])->call('save')->assertHasFormErrors(['checkout_variation_id']);
        $this->assertNull($m->fresh()->plans);
    }

    public function test_plans_saved_and_payload_membership_only(): void
    {
        $m = Bundle::factory()->create(['type' => 'membership']);
        Livewire::test(EditMembership::class, ['record' => $m->id])
            ->fillForm(['plans' => [['label' => '1 month', 'variation_id' => '2001', 'price_cents' => '19'], ['label' => '1 year', 'variation_id' => '2002', 'price_cents' => '']]])
            ->call('save')->assertHasNoFormErrors();
        $plans = $m->fresh()->plans;
        $this->assertSame(1900, $plans[0]['price_cents']);
        $this->assertNull($plans[1]['price_cents']);
        $this->assertSame($plans, app(SyncBundleToStore::class)->payload($m->fresh())['plans']);
        $this->assertArrayNotHasKey('plans', app(SyncBundleToStore::class)->payload(Bundle::factory()->create(['type' => 'bundle'])));
        $this->assertNull(app(SyncBundleToStore::class)->payload(Bundle::factory()->create(['type' => 'membership']))['plans']);
    }

    public function test_ac5_publish_blocked_without_product_id_bundle_and_membership(): void
    {
        foreach (['bundle' => EditBundle::class, 'membership' => EditMembership::class] as $type => $page) {
            $b = Bundle::factory()->create(['type' => $type, 'status' => 'draft', 'checkout_product_id' => null]);
            $b->eas()->attach($this->ea()->id, ['position' => 0]);
            Livewire::test($page, ['record' => $b->id])->callAction('send_to_top10ea')->assertNotified('Cannot publish');
            $this->assertSame('draft', $b->fresh()->status);
        }
        Http::assertNothingSent();
    }

    public function test_ac5_message_text_and_ac6_no_eas(): void
    {
        $this->assertSame('Add a bestforextool product ID before publishing.', BundleSupport::publishError(null, 1));
        $this->assertSame('Add at least one EA before publishing.', BundleSupport::publishError('1261', 0));
        $this->assertNull(BundleSupport::publishError('1261', 1));
        $b = Bundle::factory()->create(['status' => 'draft', 'checkout_product_id' => '1261']);
        Livewire::test(EditBundle::class, ['record' => $b->id])->callAction('send_to_top10ea')->assertNotified('Cannot publish');
        $this->assertSame('draft', $b->fresh()->status);
        Http::assertNothingSent();
    }

    public function test_save_of_published_record_without_eas_is_blocked(): void
    {
        $b = Bundle::factory()->create(['status' => 'published', 'checkout_product_id' => '1261']);
        $b->eas()->attach($this->ea()->id, ['position' => 0]);
        Livewire::test(EditBundle::class, ['record' => $b->id])->fillForm(['items' => []])->call('save');
        $this->assertSame(1, $b->eas()->count());
        Http::assertNothingSent();
    }

    public function test_ac7_no_eas_sent_badge_and_send_allowed(): void
    {
        $b = Bundle::factory()->create(['status' => 'draft', 'checkout_product_id' => '1261']);
        $b->eas()->attach($this->ea('draft')->id, ['position' => 0]);
        Livewire::test(ListBundles::class)->assertTableColumnStateSet('all_unpublished', 'No EAs sent', $b);
        Livewire::test(EditBundle::class, ['record' => $b->id])->callAction('send_to_top10ea');
        $this->assertSame('draft', $b->fresh()->status); // sending never changes the hub status
        Http::assertSentCount(1);
    }

    public function test_ac8_badges_on_right_rows(): void
    {
        $bad = Bundle::factory()->create(['name' => 'Bad', 'checkout_product_id' => null]);
        $ok = Bundle::factory()->create(['name' => 'Good', 'checkout_product_id' => '1261']);
        $ok->eas()->attach($this->ea()->id, ['position' => 0]);
        Livewire::test(ListBundles::class)
            ->assertTableColumnStateSet('no_product_id', 'No product ID', $bad)->assertTableColumnStateSet('no_eas', 'No EAs', $bad)
            ->assertTableColumnStateSet('no_product_id', null, $ok)->assertTableColumnStateSet('no_eas', null, $ok)
            ->assertTableColumnStateSet('all_unpublished', null, $ok);
    }

    public function test_ac9_test_link_matches_builder_and_first_plan(): void
    {
        $b = app(CheckoutUrlBuilder::class);
        $this->assertSame($b->build('1261', '2001', 's', 'bundle_page'), BundleSupport::testUrl('1261', '2001', null, 's', false));
        $plans = [['label' => 'a', 'variation_id' => '2001'], ['label' => 'b', 'variation_id' => '2002']];
        $this->assertSame($b->build('1261', '2001', 's', 'membership_page'), BundleSupport::testUrl('1261', '9', $plans, 's', true));
        $this->assertNull(BundleSupport::testUrl(null, null, $plans, 's', true));
    }

    public function test_ac10_ac12_sync_notification_lists_skipped_and_kept(): void
    {
        $b = Bundle::factory()->create(['checkout_product_id' => '1261']);
        $b->eas()->attach($this->ea()->id, ['position' => 0]);
        Livewire::test(EditBundle::class, ['record' => $b->id])->callAction('send_to_top10ea');
        app(NotificationMailbox::class)->flush();
        $c = new Notifications;
        $c->mount();
        $c->pullNotifications();
        $n = $c->notifications->first(fn ($x) => $x->getTitle() === 'Synced to store');
        $this->assertSame("Skipped (unknown in store): ghost\nKept by store editor: items, plans", $n->getBody());
    }
}
