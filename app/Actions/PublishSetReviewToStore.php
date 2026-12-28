<?php

namespace App\Actions;

use App\Models\Ea;
use App\Models\SetReview;
use App\Services\EaStoreClient;
use App\Support\DraftImages;
use Illuminate\Support\Str;
use RuntimeException;

class PublishSetReviewToStore
{
    public function __construct(private readonly EaStoreClient $client) {}

    /**
     * Sync the SetReview record's edited content to the EA Store.
     * SetReview is the source of truth. GeneratedContent is kept loaded only to
     * supply detailed_parameter_analysis and set_files fallback (fields not on the model).
     *
     * @return array<string, mixed> The store's response data.
     *
     * @throws RuntimeException
     */
    public function run(Ea $ea): array
    {
        $ea->loadMissing([
            'setReview.images',
            'setReview.setFiles',
            'setReview.faqs',
            'generatedSetReview', // fallback for set_files and detailed_parameter_analysis
        ]);

        $setReview = $ea->setReview;
        if (! $setReview) {
            throw new RuntimeException("No set review found for \"{$ea->name}\". Generate content first.");
        }

        // Extract generated content once for fallback use.
        $gen = $ea->generatedSetReview;
        $genCt = [];
        if ($gen) {
            $src = $gen->content ?? [];
            $genCt = $src['content'] ?? $src;
        }

        $content = array_filter([
            'seo_introduction' => $setReview->seo_introduction,
            'specs_table' => $setReview->specs_table,
            'set_comparison_table' => $setReview->set_comparison_table,
            'requirements_table' => $setReview->requirements_table,
            'customization_guidance' => $setReview->customization_guidance,
            'customization_cautions' => $setReview->customization_cautions,
            'config_strengths_limitations' => $setReview->config_strengths_limitations,
            'who_should_use' => $setReview->who_should_use,
            'final_verdict' => $setReview->final_verdict,
            'product_page_cta' => $setReview->product_page_cta,
            'review_methodology' => $setReview->review_methodology,
            'risk_disclaimer' => $setReview->risk_disclaimer,
            'load_set_steps' => $this->normalizeLoadSetSteps($setReview->load_set_steps),
            // detailed_parameter_analysis is not stored on the model; read from generated draft.
            'detailed_parameter_analysis' => $genCt['detailed_parameter_analysis'] ?? null,
            // Editor value wins; fall back to the generated draft (list of objects, sent raw).
            'important_parameters' => $setReview->important_parameters ?: ($genCt['important_parameters'] ?? null),
            'set_files' => $this->resolveSetFiles($setReview, $genCt),
            'faqs' => $this->resolveFaqs($setReview, $genCt),
            'images' => $this->resolveImages($setReview, $ea),
        ], fn ($v) => $v !== null);

        // The page shows every screenshot once, in its own section: not in the text as well.
        $content = ['images' => $content['images']] + DraftImages::strip($content, $ea->getMedia('set_file_images'));

        $payload = [
            'external_id' => 'ea-hub:ea:'.$ea->id,
            'product_slug' => $ea->slug,
            'slug' => $setReview->recommended_slug ?? Str::slug($ea->slug.'-settings-guide'),
            'h1' => $setReview->suggested_h1,
            'meta_title' => $setReview->recommended_meta_title ?? $setReview->meta_title_1,
            'meta_description' => $setReview->meta_description,
            'focus_keyword' => $setReview->focus_keyword,
            'content' => $content,
        ];

        return $this->client->syncSetReview($payload);
    }

    // ─── Helpers ───────────────────────────────────────────────────────────────

    private function resolveSetFiles(SetReview $setReview, array $genCt): array
    {
        if ($setReview->setFiles->isNotEmpty()) {
            return $setReview->setFiles
                ->map(fn ($sf) => ['name' => $sf->name, 'body_md' => $sf->body ?? null])
                ->all();
        }

        return collect($genCt['set_profiles'] ?? [])
            ->map(fn ($p) => ['name' => $p['file_name'] ?? '', 'body_md' => $p['body'] ?? null])
            ->filter(fn ($sf) => ! empty($sf['name']))
            ->values()
            ->all();
    }

    private function resolveFaqs(SetReview $setReview, array $genCt): array
    {
        if ($setReview->faqs->isNotEmpty()) {
            return $setReview->faqs
                ->map(fn ($f) => ['question' => $f->question, 'answer' => $f->answer])
                ->all();
        }

        return $this->normalizeFaqs($genCt['faq'] ?? $genCt['faqs'] ?? []);
    }

    private function resolveImages(SetReview $setReview, Ea $ea): array
    {
        $reviewImages = $setReview->images
            ->map(fn ($i) => [
                'url' => $i->url,
                'alt_text' => $i->alt_text,
                'caption' => $i->caption,
                'section' => $i->section,
            ])->all();

        $setFileMedia = $ea->getMedia('set_file_images')
            ->map(fn ($m) => [
                'url' => Ea::storeUrl($m),
                'alt_text' => $m->name,
                'caption' => null,
                'section' => 'set_file',
            ])->all();

        return array_merge($reviewImages, $setFileMedia);
    }

    private function normalizeLoadSetSteps(mixed $steps): ?array
    {
        if (empty($steps)) {
            return null;
        }

        // Already [{platform, steps}] array
        if (is_array($steps) && ! isset($steps['mt4']) && ! isset($steps['mt5'])) {
            return array_values($steps);
        }

        // Convert {mt4: "...", mt5: "..."} object to [{platform, steps}]
        if (is_array($steps)) {
            $result = [];
            if (! empty($steps['mt4'])) {
                $result[] = ['platform' => 'MT4', 'steps' => $steps['mt4']];
            }
            if (! empty($steps['mt5'])) {
                $result[] = ['platform' => 'MT5', 'steps' => $steps['mt5']];
            }

            return $result ?: null;
        }

        return null;
    }

    private function normalizeFaqs(array $faqs): array
    {
        return collect($faqs)
            ->map(fn ($f) => ['question' => $f['question'] ?? '', 'answer' => $f['answer'] ?? ''])
            ->filter(fn ($f) => ! empty($f['question']))
            ->values()
            ->all();
    }
}
