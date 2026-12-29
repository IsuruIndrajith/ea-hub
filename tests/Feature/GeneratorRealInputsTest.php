<?php

namespace Tests\Feature;

use App\Actions\GenerateEaContent;
use App\Models\Ea;
use App\Models\GeneratedContent;
use App\Models\ProductPage;
use App\Models\PromptTemplate;
use App\Models\SetFile;
use App\Models\SetReview;
use App\Services\DeepSeekClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use RuntimeException;
use Tests\TestCase;

class GeneratorRealInputsTest extends TestCase
{
    use RefreshDatabase;

    private function template(string $type, string $body): void
    {
        PromptTemplate::create(['type' => $type, 'name' => 'default', 'body' => $body, 'is_active' => true]);
    }

    /** Returns the prompt captured from chat(). */
    private function capture(string $response = '{"short_description":"x"}'): object
    {
        $box = new \stdClass;
        $this->mock(DeepSeekClient::class)->shouldReceive('chat')->once()
            ->andReturnUsing(function ($p) use ($box, $response) {
                $box->prompt = $p;

                return $response;
            });

        return $box;
    }

    public function test_product_page_placeholders_are_substituted_and_empty_specs_omitted(): void
    {
        $this->template('product_page', "C[{{supplied_contents}}]\nS[{{ea_specs}}]\nR[{{review_notes}}]\nI[{{supplied_images}}]");
        $ea = Ea::factory()->create([
            'vendor_description' => 'XAUUSD H1 only',
            'review_notes' => 'Solid demo run',
            'supported_pairs' => ['XAUUSD', 'EURUSD'],
            'recommended_timeframe' => 'H1',
            'min_deposit' => null,
            'strategy_type' => '',
            'version' => '1.2',
        ]);
        $ea->addMedia(UploadedFile::fake()->image('live-shot.png'))->toMediaCollection('live_signal_images');
        $ea->addMedia(UploadedFile::fake()->image('mfx.png'))->toMediaCollection('myfxbook_review_images');
        $ea->addMedia(UploadedFile::fake()->image('other.png'))->toMediaCollection('other_result_images');
        $box = $this->capture();

        app(GenerateEaContent::class)->run($ea, 'product_page');

        $this->assertStringContainsString('C[XAUUSD H1 only]', $box->prompt);
        $this->assertStringContainsString('R[Solid demo run]', $box->prompt);
        $this->assertStringContainsString("Supported pairs: XAUUSD, EURUSD\nRecommended timeframe: H1", $box->prompt);
        $this->assertStringContainsString('Version: 1.2', $box->prompt);
        $this->assertStringNotContainsString('Minimum deposit', $box->prompt);
        $this->assertStringNotContainsString('Strategy type', $box->prompt);
        $this->assertMatchesRegularExpression('/\| type: live_signal \| note: \n.*\| type: myfxbook_review \| note: \n.*\| type: other_result \| note: \]/', $box->prompt);
    }

    public function test_recent_titles_are_those_of_other_eas_for_the_same_page_type(): void
    {
        $this->template('product_page', 'T[{{recent_titles}}]');
        $this->template('set_review', 'T[{{recent_titles}}]');
        $ea = Ea::factory()->create(['vendor_description' => 'x']);
        ProductPage::create(['ea_id' => $ea->id, 'meta_title_1' => 'Own title']);
        SetReview::create(['ea_id' => $ea->id, 'config_notes' => 'x', 'recommended_meta_title' => 'Own settings']);
        $other = Ea::factory()->create();
        ProductPage::create(['ea_id' => $other->id, 'meta_title_1' => 'Other title', 'meta_description' => 'Other text']);
        SetReview::create(['ea_id' => $other->id, 'recommended_meta_title' => 'Other settings']);

        $box = $this->capture('{"rank_math_title":"N","rank_math_focus_keyword":"gold ea, gold ea mt5"}');
        app(GenerateEaContent::class)->run($ea, 'product_page');
        $this->assertSame('T[Other title | Other text]', $box->prompt);
        $this->assertSame('gold ea', $ea->productPage()->first()->focus_keyword);

        $box = $this->capture('{"content":{}}');
        app(GenerateEaContent::class)->run($ea->fresh(), 'set_review');
        $this->assertSame('T[Other settings]', $box->prompt);

        // A list instead of a string must not break the draft.
        $this->capture('{"rank_math_title":"N2","rank_math_focus_keyword":["a","b"]}');
        app(GenerateEaContent::class)->run($ea->fresh(), 'product_page');
        $this->assertSame(['N2', 'gold ea', 'generated'], array_values($ea->productPage()->first()->only(['meta_title_1', 'focus_keyword', 'status'])));
    }

    public function test_image_notes_use_names_and_skip_unnamed_and_sanitise(): void
    {
        $this->template('product_page', 'I[{{supplied_images}}]');
        $ea = Ea::factory()->create(['vendor_description' => 'x']);
        $ea->addMedia(UploadedFile::fake()->image('a.png'))->usingName('Fixed Lot Backtest')->toMediaCollection('live_signal_images');
        $ea->addMedia(UploadedFile::fake()->image('b.png'))->toMediaCollection('live_signal_images');
        $ea->addMedia(UploadedFile::fake()->image('c.png'))->usingName("Bad | name\r\nsecond line")->toMediaCollection('other_result_images');
        $box = $this->capture();

        app(GenerateEaContent::class)->run($ea, 'product_page');

        $lines = explode("\n", trim(substr($box->prompt, 2, -1)));
        $this->assertCount(3, $lines);
        $this->assertStringEndsWith('| type: live_signal | note: Fixed Lot Backtest', $lines[0]);
        $this->assertStringEndsWith('| type: live_signal | note: ', $lines[1]);
        $this->assertStringEndsWith('| type: other_result | note: Bad name second line', $lines[2]);
    }

    public function test_vendor_description_placeholder_text_is_passed_literally(): void
    {
        $this->template('product_page', 'C[{{supplied_contents}}] S[{{ea_specs}}]');
        $ea = Ea::factory()->create(['vendor_description' => 'see {{ea_specs}}', 'supported_pairs' => ['XAUUSD']]);
        $box = $this->capture();

        app(GenerateEaContent::class)->run($ea, 'product_page');

        $this->assertStringContainsString('C[see {{ea_specs}}]', $box->prompt);
        $this->assertStringContainsString('Supported pairs: XAUUSD', $box->prompt);
    }

    public function test_set_review_placeholders_use_original_names_and_set_file_rows(): void
    {
        $this->template('set_review', 'N[{{set_file_names}}] D[{{set_file_data}}]');
        $ea = Ea::factory()->create();
        $ea->addMedia(UploadedFile::fake()->image('NYX_Gold.set.png'))->toMediaCollection('set_file_images');
        $review = SetReview::create(['ea_id' => $ea->id]);
        SetFile::create(['set_review_id' => $review->id, 'name' => 'NYX_Gold.set', 'values' => ['Lots' => '0.1']]);
        $box = $this->capture('{"content":{}}');

        app(GenerateEaContent::class)->run($ea, 'set_review');

        $this->assertStringContainsString('N[NYX_Gold.set.png]', $box->prompt);
        $this->assertStringContainsString('SET file: NYX_Gold.set', $box->prompt);
        $this->assertStringContainsString('{"Lots":"0.1"}', $box->prompt);
    }

    public function test_set_review_guard_throws_without_calling_deepseek(): void
    {
        $this->template('set_review', 'x');
        $ea = Ea::factory()->create();
        SetReview::create(['ea_id' => $ea->id]);
        $this->mock(DeepSeekClient::class)->shouldNotReceive('chat');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Add SET file contents to Vendor docs or Config notes before generating');
        app(GenerateEaContent::class)->run($ea, 'set_review');
    }

    public function test_set_review_guard_passes_with_vendor_docs(): void
    {
        $this->template('set_review', 'D[{{vendor_docs}}]');
        $ea = Ea::factory()->create();
        SetReview::create(['ea_id' => $ea->id, 'vendor_docs' => 'Lots=0.1']);
        $box = $this->capture('{"content":{}}');

        app(GenerateEaContent::class)->run($ea, 'set_review');

        $this->assertStringContainsString('D[Lots=0.1]', $box->prompt);
    }

    public function test_product_page_guard_throws_and_status_unchanged(): void
    {
        $this->template('product_page', 'x');
        $ea = Ea::factory()->create(['vendor_description' => null]);
        $page = ProductPage::create(['ea_id' => $ea->id, 'status' => 'sent']);
        $this->mock(DeepSeekClient::class)->shouldNotReceive('chat');

        try {
            app(GenerateEaContent::class)->run($ea, 'product_page');
            $this->fail('Expected exception');
        } catch (RuntimeException $e) {
            $this->assertSame('Paste the vendor description first', $e->getMessage());
        }
        $this->assertSame('sent', $page->fresh()->status);
    }

    public function test_error_response_throws_restores_status_and_stores_nothing(): void
    {
        $this->template('product_page', 'x');
        $ea = Ea::factory()->create(['vendor_description' => 'desc']);
        $page = ProductPage::create(['ea_id' => $ea->id, 'status' => 'sent']);
        $this->capture('{"error":"insufficient_input"}');

        try {
            app(GenerateEaContent::class)->run($ea, 'product_page');
            $this->fail('Expected exception');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('insufficient_input', $e->getMessage());
        }
        $this->assertSame('sent', $page->fresh()->status);
        $this->assertSame(0, GeneratedContent::count());
    }
}
