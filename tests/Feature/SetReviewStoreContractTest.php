<?php

namespace Tests\Feature;

use App\Filament\Resources\Eas\Pages\ViewEa;
use App\Models\Ea;
use App\Models\SetReview;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Filament\Notifications\Livewire\Notifications;
use Filament\Notifications\NotificationMailbox;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

/** 2026-12-set-review-workflow, AC16. The store is faked with Http::fake; records are created per test. */
class SetReviewStoreContractTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.ea_store.url' => 'https://store.test', 'services.ea_store.token' => 't']);
        $this->seed(RoleSeeder::class);
        $u = User::factory()->create();
        $u->assignRole('editor');
        $this->actingAs($u);
    }

    private function send(Ea $ea): void
    {
        Livewire::test(ViewEa::class, ['record' => $ea->getRouteKey()])->callAction('send_set_review');
    }

    private function notification(): array
    {
        app(NotificationMailbox::class)->flush();
        $c = new Notifications;
        $c->mount();
        $c->pullNotifications();

        return $c->notifications->last()->toArray();
    }

    public function test_payload_carries_external_id_and_never_a_publish_field(): void
    {
        Http::fake(['*' => Http::response(['data' => ['id' => 5]])]);
        $ea = Ea::factory()->create(['checkout_product_id' => '1261']);
        SetReview::create(['ea_id' => $ea->id]);

        $this->send($ea);

        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/api/internal/set-reviews/sync')
            && $r['external_id'] === 'ea-hub:ea:'.$ea->id
            && $r['product_slug'] === $ea->slug
            && ! array_key_exists('is_published', $r->data())
            && ! array_key_exists('status', $r->data()));
    }

    public function test_frozen_response_is_reported_as_not_changed(): void
    {
        Http::fake(['*' => Http::response(['data' => ['id' => 7], 'frozen' => true])]);
        $ea = Ea::factory()->create(['checkout_product_id' => '1261']);
        $review = SetReview::create(['ea_id' => $ea->id]);

        $this->send($ea);

        $this->assertSame('Not changed in Top10EA', $this->notification()['title']);
        $this->assertNull($review->fresh()->last_send_ok);
        Livewire::test(ViewEa::class, ['record' => $ea->getRouteKey()])->assertSee('not changed (in review/published)');
    }

    public function test_422_product_not_found_is_reported_with_the_store_message(): void
    {
        $msg = 'Product not found in Top10EA. Send the product page first.';
        Http::fake(['*' => Http::response(['message' => $msg], 422)]);
        $ea = Ea::factory()->create(['checkout_product_id' => '1261']);
        $review = SetReview::create(['ea_id' => $ea->id]);

        $this->send($ea);

        $n = $this->notification();
        $this->assertSame(['Set review send failed', $msg, 'danger'], [$n['title'], $n['body'], $n['status']]);
        $this->assertSame([false, $msg], [$review->fresh()->last_send_ok, $review->fresh()->last_send_message]);
    }
}
