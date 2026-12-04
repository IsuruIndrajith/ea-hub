<?php

namespace App\Actions;

use App\Models\Ea;
use App\Models\GeneratedContent;
use App\Models\ProductPage;
use App\Models\PromptTemplate;
use App\Models\SetReview;
use App\Services\DeepSeekClient;
use RuntimeException;

class GenerateEaContent
{
    public function __construct(private readonly DeepSeekClient $client) {}

    /**
     * Build the prompt, call DeepSeek, parse JSON, upsert GeneratedContent.
     *
     * @throws RuntimeException|\JsonException
     */
    public function run(Ea $ea, string $type): GeneratedContent
    {
        $template = PromptTemplate::activeFor($type);

        if (! $template) {
            throw new RuntimeException("No active prompt template found for type: {$type}.");
        }

        // Product pages show `generating` during the AI call and return to their previous status on failure.
        $page = $type === GeneratedContent::TYPE_PRODUCT_PAGE ? ProductPage::where('ea_id', $ea->id)->first() : null;
        $previous = $page?->status;
        $page?->update(['status' => 'generating']);

        try {
            $prompt = $this->substitute($template->body, $ea);
            $rawJson = $this->client->chat($prompt);
        } catch (\Throwable $e) {
            $page?->update(['status' => $previous]);

            throw $e;
        }

        // Strip markdown fences if the model wraps the response despite instructions.
        $rawJson = preg_replace('/^```(?:json)?\s*/i', '', trim($rawJson));
        $rawJson = preg_replace('/\s*```$/', '', $rawJson);

        try {
            $decoded = json_decode($rawJson, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            $page?->update(['status' => $previous]);

            throw $e;
        }

        $gen = GeneratedContent::updateOrCreate(
            ['ea_id' => $ea->id, 'type' => $type],
            ['content' => $decoded],
        );

        $this->applyDraft($ea, $type, $decoded);

        return $gen;
    }

    private function applyDraft(Ea $ea, string $type, array $decoded): void
    {
        match ($type) {
            GeneratedContent::TYPE_PRODUCT_PAGE => $this->applyProductPageDraft($ea, $decoded),
            GeneratedContent::TYPE_SET_REVIEW => $this->applySetReviewDraft($ea, $decoded),
            default => null,
        };
    }

    private function applyProductPageDraft(Ea $ea, array $content): void
    {
        $tg = $content['tg_message'] ?? null;

        $fields = array_filter([
            'short_description' => $content['short_description'] ?? null,
            'meta_title_1' => $content['rank_math_title'] ?? null,
            'meta_description' => $content['rank_math_description'] ?? null,
            'intro' => $content['description'] ?? null,
            'key_features' => is_array($tg['key_features'] ?? null) ? $tg['key_features'] : null,
            'telegram_support_line' => is_string($tg) ? $tg : ($tg['description'] ?? null),
            'focus_keyword' => $content['focus_keyword'] ?? null,
            'status' => 'generated',
        ], fn ($v) => $v !== null);

        ProductPage::updateOrCreate(['ea_id' => $ea->id], $fields);
    }

    private function applySetReviewDraft(Ea $ea, array $decoded): void
    {
        $ct = $decoded['content'] ?? $decoded;
        $seo = $decoded['seo'] ?? [];

        $fields = array_filter([
            'focus_keyword' => $seo['focus_keyword'] ?? null,
            'recommended_slug' => $seo['recommended_slug'] ?? null,
            'suggested_h1' => $seo['suggested_h1'] ?? null,
            'recommended_meta_title' => $seo['recommended_meta_title'] ?? null,
            'meta_description' => $seo['meta_description'] ?? null,
            'seo_introduction' => $ct['seo_introduction'] ?? null,
            'specs_table' => $ct['specs_table'] ?? null,
            'set_comparison_table' => $ct['set_comparison_table'] ?? null,
            'requirements_table' => $ct['requirements_table'] ?? null,
            'customization_guidance' => $ct['customization_guidance'] ?? null,
            'customization_cautions' => $ct['customization_cautions'] ?? null,
            'config_strengths_limitations' => $ct['config_strengths_limitations'] ?? null,
            'who_should_use' => $ct['who_should_use'] ?? null,
            'final_verdict' => $ct['final_verdict'] ?? null,
            'product_page_cta' => $ct['product_page_cta'] ?? null,
            'review_methodology' => $ct['review_methodology'] ?? null,
            'risk_disclaimer' => $ct['risk_disclaimer'] ?? null,
            'load_set_steps' => $ct['load_set_steps'] ?? null,
            'status' => 'generated',
        ], fn ($v) => $v !== null);

        SetReview::updateOrCreate(['ea_id' => $ea->id], $fields);
    }

    private function substitute(string $template, Ea $ea): string
    {
        $ea->loadMissing(['signals', 'setReview']);

        $myfxbookSignals = $ea->signals
            ->where('type', 'myfxbook')
            ->map(fn ($s) => 'URL: '.$s->url.($s->notes ? ' | Notes: '.$s->notes : ''))
            ->join("\n");

        $mql5Signals = $ea->signals
            ->where('type', 'mql5')
            ->map(fn ($s) => 'URL: '.$s->url.($s->notes ? ' | Notes: '.$s->notes : ''))
            ->join("\n");

        $suppliedImages = $ea->getMedia('live_signal_images')
            ->merge($ea->getMedia('myfxbook_review_images'))
            ->merge($ea->getMedia('other_result_images'))
            ->map(fn ($m) => $m->getUrl())
            ->join("\n");

        $setFileScreenshots = $ea->getMedia('set_file_images')
            ->map(fn ($m) => $m->getUrl())
            ->join("\n");

        $setFileNames = $ea->getMedia('set_file_images')
            ->map(fn ($m) => $m->file_name)
            ->join(', ');

        $replacements = [
            '{{ea_name}}' => $ea->name,
            '{{primary_keywords}}' => implode(', ', $ea->primary_keywords ?? []),
            '{{secondary_keywords}}' => implode(', ', $ea->secondary_keywords ?? []),
            '{{vendor_url}}' => $ea->vendor_url ?? '',
            '{{developer_name}}' => $ea->developer_name ?? '',
            '{{developer_profile_link}}' => $ea->developer_profile_link ?? '',
            '{{developer_background}}' => $ea->developer_background ?? '',
            '{{platform}}' => $ea->platform ?? '',
            '{{product_page_url}}' => $ea->product_page_url ?? '',
            '{{myfxbook_signals}}' => $myfxbookSignals,
            '{{mql5_signals}}' => $mql5Signals,
            '{{supplied_images}}' => $suppliedImages,
            '{{supplied_contents}}' => '',
            '{{set_file_screenshots}}' => $setFileScreenshots,
            '{{set_file_names}}' => $setFileNames,
            '{{set_file_data}}' => '',
            '{{vendor_docs}}' => $ea->setReview?->vendor_docs ?? '',
            '{{config_notes}}' => $ea->setReview?->config_notes ?? '',
        ];

        return str_replace(array_keys($replacements), array_values($replacements), $template);
    }
}
