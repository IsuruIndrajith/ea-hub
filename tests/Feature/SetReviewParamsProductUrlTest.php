<?php

namespace Tests\Feature;

use App\Actions\GenerateEaContent;
use App\Actions\PublishSetReviewToStore;
use App\Models\Ea;
use App\Models\GeneratedContent;
use App\Models\PromptTemplate;
use App\Models\SetReview;
use App\Services\DeepSeekClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SetReviewParamsProductUrlTest extends TestCase
{
    use RefreshDatabase;

    private const GEN = [['name' => 'AutoLot', 'interacts_with' => ['Risk'], 'modifiable_class' => 'A']];

    private function publish(?array $editor): array
    {
        config(['services.ea_store.url' => 'https://store.test', 'services.ea_store.token' => 't']);
        Http::fake(['*' => Http::response(['data' => ['id' => 1]])]);
        $ea = Ea::factory()->create();
        SetReview::create(['ea_id' => $ea->id, 'important_parameters' => $editor]);
        GeneratedContent::create(['ea_id' => $ea->id, 'type' => 'set_review', 'content' => ['content' => ['important_parameters' => self::GEN]]]);

        app(PublishSetReviewToStore::class)->run($ea->fresh());

        $sent = null;
        Http::assertSent(function ($r) use (&$sent) {
            $sent = $r->data();

            return true;
        });

        return $sent;
    }

    public function test_payload_uses_generated_important_parameters(): void
    {
        $this->assertSame(self::GEN, $this->publish(null)['content']['important_parameters']);
    }

    public function test_editor_value_wins_over_generated(): void
    {
        $editor = [['name' => 'Edited']];
        $this->assertSame($editor, $this->publish($editor)['content']['important_parameters']);
    }

    public function test_key_omitted_when_both_empty(): void
    {
        config(['services.ea_store.url' => 'https://store.test', 'services.ea_store.token' => 't']);
        Http::fake(['*' => Http::response(['data' => ['id' => 1]])]);
        $ea = Ea::factory()->create();
        SetReview::create(['ea_id' => $ea->id]);

        app(PublishSetReviewToStore::class)->run($ea->fresh());

        Http::assertSent(fn ($r) => ! array_key_exists('important_parameters', $r['content']));
    }

    public function test_top10ea_product_url_placeholder_and_product_page_url_unchanged(): void
    {
        PromptTemplate::create(['type' => 'product_page', 'name' => 'default', 'body' => 'T[{{top10ea_product_url}}] P[{{product_page_url}}]', 'is_active' => true]);
        $ea = Ea::factory()->create(['vendor_description' => 'x', 'product_page_url' => 'https://vendor.test/p']);
        $box = new \stdClass;
        $this->mock(DeepSeekClient::class)->shouldReceive('chat')->once()
            ->andReturnUsing(function ($p) use ($box) {
                $box->prompt = $p;

                return '{"short_description":"x"}';
            });

        app(GenerateEaContent::class)->run($ea, 'product_page');

        $this->assertStringContainsString('T[https://top10ea.com/product/'.$ea->slug.'] P[https://vendor.test/p]', $box->prompt);
    }

    public function test_empty_frontend_url_falls_back_to_top10ea(): void
    {
        config(['services.frontend.url' => '']);
        PromptTemplate::create(['type' => 'product_page', 'name' => 'default', 'body' => 'T[{{top10ea_product_url}}]', 'is_active' => true]);
        $ea = Ea::factory()->create(['vendor_description' => 'x']);
        $box = new \stdClass;
        $this->mock(DeepSeekClient::class)->shouldReceive('chat')->once()
            ->andReturnUsing(function ($p) use ($box) {
                $box->prompt = $p;

                return '{"short_description":"x"}';
            });

        app(GenerateEaContent::class)->run($ea, 'product_page');

        $this->assertStringContainsString('T[https://top10ea.com/product/'.$ea->slug.']', $box->prompt);
    }
}
