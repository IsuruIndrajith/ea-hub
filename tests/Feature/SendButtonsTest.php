<?php

namespace Tests\Feature;

use App\Filament\Resources\Eas\Pages\EditEa;
use App\Filament\Resources\Eas\Pages\ViewEa;
use App\Models\Ea;
use App\Models\ProductPage;
use App\Models\SetReview;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Filament\Notifications\Livewire\Notifications;
use Filament\Notifications\NotificationMailbox;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

/** 2026-12-ea-send-buttons. Store is faked with Http::fake; records are created per test. */
class SendButtonsTest extends TestCase
{
    use RefreshDatabase;

    private const STORE = 'https://store.test';

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.ea_store.url' => self::STORE, 'services.ea_store.token' => 't']);
        $this->seed(RoleSeeder::class);
        $u = User::factory()->create();
        $u->assignRole('editor');
        $this->actingAs($u);
    }

    private function ea(array $o = []): Ea
    {
        return Ea::factory()->create($o + ['checkout_product_id' => '1261']);
    }

    private function page(Ea $ea, string $status = 'generated'): ProductPage
    {
        return ProductPage::create(['ea_id' => $ea->id, 'status' => $status]);
    }

    private function open(Ea $ea)
    {
        return Livewire::test(ViewEa::class, ['record' => $ea->getRouteKey()]);
    }

    private const PRICES = ['price_cents' => '99', 'sale_price_cents' => '49.99']; // typed in dollars

    private function notification(): array
    {
        // pulling consumes the notifications: call once per send
        app(NotificationMailbox::class)->flush();
        $c = new Notifications;
        $c->mount();
        $c->pullNotifications();

        return $c->notifications->last()->toArray();
    }

    public function test_both_actions_visible_on_view_and_edit(): void
    {
        $ea = $this->ea();
        foreach ([ViewEa::class, EditEa::class] as $page) {
            Livewire::test($page, ['record' => $ea->getRouteKey()])
                ->assertActionVisible('send_product_page')->assertActionVisible('send_set_review');
        }
    }

    public function test_disabled_without_product_page_or_set_review(): void
    {
        $ea = $this->ea();
        $this->open($ea)->assertActionDisabled('send_product_page')->assertActionDisabled('send_set_review');

        $this->page($ea, 'generating');
        $this->open($ea->fresh())->assertActionDisabled('send_product_page');

        $ea2 = $this->ea();
        $this->page($ea2);
        SetReview::create(['ea_id' => $ea2->id]);
        $this->open($ea2)->assertActionEnabled('send_product_page')->assertActionEnabled('send_set_review');
    }

    public function test_product_page_success_marks_sent_records_result_and_links_to_store_admin(): void
    {
        Http::fake(['*' => Http::response(['data' => ['id' => 31, 'slug' => 'x'], 'ignored_fields' => ['is_active']])]);
        $ea = $this->ea();
        $page = $this->page($ea);

        $this->open($ea)->callAction('send_product_page', self::PRICES)->assertHasNoActionErrors();

        $page->refresh();
        $this->assertSame('sent', $page->status);
        $this->assertTrue($page->last_send_ok);
        $this->assertNotNull($page->last_sent_at);
        $this->assertSame([9900, 4999], [$page->last_send_price_cents, $page->last_send_sale_price_cents]);
        $n = $this->notification();
        $this->assertSame('Product page sent to Top10EA', $n['title']);
        $this->assertStringContainsString('is_active', $n['body']);
        $this->assertSame(self::STORE.'/admin/products/31/edit', $n['actions'][0]['url']);
        Http::assertSent(fn ($r) => $r['price_cents'] === 9900 && $r['sale_price_cents'] === 4999 && $r['external_id'] === 'ea-hub:ea:'.$ea->id);
    }

    public function test_form_is_prefilled_from_last_successful_send(): void
    {
        $ea = $this->ea();
        $this->page($ea)->forceFill(['last_send_price_cents' => 9900, 'last_send_sale_price_cents' => 4999])->save();
        $this->open($ea)->mountAction('send_product_page')
            ->assertSchemaStateSet(['price_cents' => 99, 'sale_price_cents' => 49.99]);
    }

    public function test_pending_draft_is_success_and_never_says_move_back_to_draft(): void
    {
        Http::fake(['*' => Http::response(['pending_draft' => true, 'draft_id' => 3, 'data' => ['id' => 7]])]);
        $ea = $this->ea();
        $page = $this->page($ea);
        $this->open($ea)->callAction('send_product_page', self::PRICES);
        $n = $this->notification();
        $this->assertSame('Sent as a new draft in the content editor', $n['title']);
        $this->assertStringNotContainsString('move it back to draft', (string) ($n['body'] ?? ''));
        $page->refresh();
        $this->assertSame(['sent', true], [$page->status, $page->last_send_ok]);

        $review = SetReview::create(['ea_id' => $ea->id]);
        $this->open($ea->fresh())->callAction('send_set_review');
        $n = $this->notification();
        $this->assertSame('Sent as a new draft in the content editor', $n['title']);
        $this->assertSame(self::STORE.'/admin/set-reviews/7/edit', $n['actions'][0]['url']);
        $this->assertTrue($review->fresh()->last_send_ok);
    }

    public function test_failed_image_copies_are_a_warning_not_a_success(): void
    {
        Http::fake(['*' => Http::response(['data' => ['id' => 3], 'images' => ['localized' => 1, 'failed' => 2, 'failed_urls' => ['a', 'b']]])]);
        $ea = $this->ea();
        $page = $this->page($ea);

        $this->open($ea)->callAction('send_product_page', self::PRICES);

        $n = $this->notification();
        $this->assertSame('warning', $n['status']);
        $this->assertStringContainsString('Sent, but 2 image(s) could not be copied to Top10EA. The store still links to the hub copy. Top10EA will not publish until each one is replaced there, or fixed here and resent.', $n['body']);
        $this->assertStringContainsString('Sent, but 2 image(s)', $page->fresh()->last_send_message);
    }

    public function test_timeout_adds_resend_and_local_hints(): void
    {
        $ea = $this->ea();
        $this->page($ea);
        Http::fake(fn () => throw new ConnectionException('cURL error 28: Operation timed out'));

        $this->open($ea)->callAction('send_product_page', self::PRICES);

        $body = $this->notification()['body'];
        $this->assertStringContainsString('The store may still have saved it; it is safe to resend.', $body);
        $this->assertStringContainsString('docs/LOCAL_SETUP.md', $body);
    }

    public function test_gateway_errors_get_the_resend_hint_but_a_422_does_not(): void
    {
        $ea = $this->ea();
        $this->page($ea);
        Http::fake(['*' => Http::sequence()->push('<html>gateway</html>', 502)->push('<html>gateway</html>', 503)->push('<html>gateway</html>', 504)
            ->push(['message' => 'Slug taken.'], 422)]);
        foreach ([502, 503, 504] as $code) {
            $this->open($ea)->callAction('send_product_page', self::PRICES);
            $body = $this->notification()['body'];
            $this->assertStringContainsString("HTTP {$code} from EA Store.", $body);
            $this->assertStringContainsString('safe to resend', $body);
            $this->assertStringContainsString('docs/LOCAL_SETUP.md', $body);
        }

        $this->open($ea)->callAction('send_product_page', self::PRICES);
        $this->assertStringNotContainsString('safe to resend', $this->notification()['body']);
    }

    public function test_status_is_not_set_to_sent_when_the_page_was_edited_during_the_send(): void
    {
        $ea = $this->ea();
        $page = $this->page($ea);
        Http::fake(function () use ($page) {
            // another editor saves while the store is working
            DB::table('product_pages')->where('id', $page->id)->update(['updated_at' => now()->addMinute()]);

            return Http::response(['data' => ['id' => 3]]);
        });

        $this->open($ea)->callAction('send_product_page', self::PRICES);

        $this->assertSame('generated', $page->fresh()->status);
        $this->assertTrue($page->fresh()->last_send_ok);
    }

    public function test_price_above_the_cap_is_rejected(): void
    {
        $ea = $this->ea();
        $this->page($ea);
        Http::fake();
        $this->open($ea)->callAction('send_product_page', ['price_cents' => 1000000] + self::PRICES)->assertHasActionErrors(['price_cents']);
        Http::assertNothingSent();
    }

    public function test_database_error_after_send_is_reported_not_a_500(): void
    {
        $ea = $this->ea();
        $this->page($ea);
        Http::fake(['*' => Http::response(['data' => ['id' => 3]])]);
        Schema::table('product_pages', fn ($t) => $t->dropColumn('last_send_price_cents')); // makes the bookkeeping write fail

        $this->open($ea)->callAction('send_product_page', self::PRICES);

        $this->assertSame('danger', $this->notification()['status']);
    }

    public function test_edit_page_saves_the_form_first_and_a_validation_error_stops_the_send(): void
    {
        Http::fake(['*' => Http::response(['data' => ['id' => 3]])]);
        $ea = $this->ea(['checkout_product_id' => null]);
        $this->page($ea);
        config(['checkout.enabled' => true]);

        Livewire::test(EditEa::class, ['record' => $ea->getRouteKey()])
            ->fillForm(['checkout_product_id' => '555'])
            ->callAction('send_product_page', self::PRICES);
        $this->assertSame('555', $ea->fresh()->checkout_product_id);
        Http::assertSentCount(1);

        Livewire::test(EditEa::class, ['record' => $ea->getRouteKey()])
            ->fillForm(['name' => ''])
            ->callAction('send_product_page', self::PRICES)
            ->assertHasErrors();
        Http::assertSentCount(1);
    }

    public function test_set_review_success_sends_set_files(): void
    {
        Http::fake(['*' => Http::response(['data' => ['id' => 5]])]);
        $ea = $this->ea();
        $review = SetReview::create(['ea_id' => $ea->id]);
        $review->setFiles()->create(['name' => 'a.set', 'body' => 'x', 'sort_order' => 1]);

        $this->open($ea)->callAction('send_set_review');

        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/api/internal/set-reviews/sync') && $r['content']['set_files'][0]['name'] === 'a.set');
        $this->assertSame('Set review sent to Top10EA', $this->notification()['title']);
        $this->assertTrue($review->fresh()->last_send_ok);
    }

    public function test_failures_show_exact_message_keep_status_and_record_failure(): void
    {
        $ea = $this->ea();
        $page = $this->page($ea, 'sent');

        Http::fake(['*' => Http::response(['message' => 'Slug taken. Suggested free slug: foo-2.', 'suggested_slug' => 'foo-2'], 422)]);
        $this->open($ea)->callAction('send_product_page', self::PRICES);
        $n = $this->notification();
        $this->assertSame('danger', $n['status']);
        $this->assertSame('Slug taken. Suggested free slug: foo-2.', $n['body']);
        $page->refresh();
        $this->assertSame(['sent', false, 'Slug taken. Suggested free slug: foo-2.'], [$page->status, $page->last_send_ok, $page->last_send_message]);

        Http::fake(fn () => throw new ConnectionException('cURL error 7: refused'));
        $this->open($ea)->callAction('send_product_page', self::PRICES);
        $this->assertStringContainsString('refused', $this->notification()['body']);
        $this->assertSame('sent', $page->fresh()->status);

        $review = SetReview::create(['ea_id' => $ea->id]);
        $this->open($ea->fresh())->callAction('send_set_review');
        $this->assertSame('danger', $this->notification()['status']);
        $this->assertFalse($review->fresh()->last_send_ok);
    }

    public function test_missing_checkout_product_id_is_shown_and_not_sent(): void
    {
        config(['checkout.enabled' => true]);
        Http::fake();
        $ea = $this->ea(['checkout_product_id' => null]);
        $page = $this->page($ea);

        $this->open($ea)->callAction('send_product_page', self::PRICES);

        $this->assertSame('Checkout product ID is required before sending.', $this->notification()['body']);
        $page->refresh();
        $this->assertSame(['generated', false], [$page->status, $page->last_send_ok]);
        Http::assertNothingSent();
    }

    public function test_last_send_is_shown_on_the_view_page(): void
    {
        Http::fake(['*' => Http::response(['data' => ['id' => 1]])]);
        $ea = $this->ea();
        $this->page($ea);
        $this->open($ea)->assertSee('Not sent yet')->callAction('send_product_page', self::PRICES);
        $this->open($ea->fresh())->assertSee('sent ✓');
    }
}
