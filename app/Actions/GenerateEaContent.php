<?php

namespace App\Actions;

use App\Models\Ea;
use App\Models\GeneratedContent;
use App\Models\ProductPage;
use App\Models\PromptTemplate;
use App\Models\SetReview;
use App\Services\DeepSeekClient;
use App\Support\DraftImages;
use RuntimeException;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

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

        $this->guardInputs($ea, $type);

        // Product pages show `generating` during the AI call and return to their previous status on failure.
        $page = $type === GeneratedContent::TYPE_PRODUCT_PAGE ? ProductPage::where('ea_id', $ea->id)->first() : null;
        $previous = $page?->status;
        $page?->update(['status' => 'generating']);

        try {
            $prompt = $this->substitute($template->body, $ea, $type);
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

        if (is_array($decoded) && array_key_exists('error', $decoded)) {
            $page?->update(['status' => $previous]);

            throw new RuntimeException('Generation refused by the model: '.(is_scalar($decoded['error']) ? $decoded['error'] : json_encode($decoded['error'])));
        }

        $decoded = DraftImages::onlyFrom($decoded, $ea->media()->get());

        $gen = GeneratedContent::updateOrCreate(
            ['ea_id' => $ea->id, 'type' => $type],
            ['content' => $decoded],
        );

        $this->applyDraft($ea, $type, $decoded);

        return $gen;
    }

    private function guardInputs(Ea $ea, string $type): void
    {
        if ($type === GeneratedContent::TYPE_PRODUCT_PAGE && blank($ea->vendor_description)) {
            throw new RuntimeException('Paste the vendor description first');
        }

        if ($type === GeneratedContent::TYPE_SET_REVIEW) {
            $ea->loadMissing('setReview');

            if (blank($this->setFileData($ea)) && blank($ea->setReview?->vendor_docs) && blank($ea->setReview?->config_notes)) {
                throw new RuntimeException('Add SET file contents to Vendor docs or Config notes before generating');
            }
        }
    }

    private function setFileData(Ea $ea): string
    {
        if (! $ea->setReview) {
            return '';
        }

        return $ea->setReview->setFiles()->get()->map(function ($f) {
            $lines = ['SET file: '.$f->name];
            foreach (['purpose', 'differences', 'limitations'] as $col) {
                if (filled($f->$col)) {
                    $lines[] = ucfirst($col).': '.$f->$col;
                }
            }
            foreach (['values', 'groups', 'risk_params'] as $col) {
                if (filled($f->$col)) {
                    $lines[] = ucfirst(str_replace('_', ' ', $col)).': '.json_encode($f->$col, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                }
            }
            foreach ($f->parameters as $p) {
                $lines[] = "Parameter {$p->name} = {$p->value}".($p->group ? " (group: {$p->group})" : '');
            }

            return implode("\n", $lines);
        })->join("\n\n");
    }

    private function eaSpecs(Ea $ea): string
    {
        $fields = [
            'Supported pairs' => implode(', ', $ea->pairSymbols()),
            'Recommended timeframe' => $ea->recommended_timeframe,
            'Strategy type' => $ea->strategy_type,
            'Account type' => $ea->account_type,
            'Minimum deposit' => $ea->min_deposit,
            'Recommended deposit' => $ea->recommended_deposit,
            'Recommended leverage' => $ea->recommended_leverage,
            'VPS requirement' => $ea->vps_requirement,
            'Version' => $ea->version,
        ];

        return collect($fields)->filter(fn ($v) => filled($v))->map(fn ($v, $k) => "{$k}: {$v}")->join("\n");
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
        $keywords = $content['rank_math_focus_keyword'] ?? null;

        $fields = array_filter([
            'short_description' => $content['short_description'] ?? null,
            'meta_title_1' => $content['rank_math_title'] ?? null,
            'meta_description' => $content['rank_math_description'] ?? null,
            'intro' => $content['description'] ?? null,
            'key_features' => is_array($tg['key_features'] ?? null) ? $tg['key_features'] : null,
            'telegram_support_line' => is_string($tg) ? $tg : ($tg['description'] ?? null),
            // The prompt returns all keywords comma-joined, the primary one first.
            'focus_keyword' => $content['focus_keyword'] ?? (is_string($keywords) ? (trim(explode(',', $keywords)[0]) ?: null) : null),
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

    /** Titles of the other EAs' newest pages of this type, so the AI does not repeat them. */
    private function recentTitles(Ea $ea, string $type): string
    {
        [$model, $title] = $type === GeneratedContent::TYPE_SET_REVIEW
            ? [SetReview::class, 'recommended_meta_title']
            : [ProductPage::class, 'meta_title_1'];

        return $model::where('ea_id', '!=', $ea->id)->whereNotNull($title)->latest('updated_at')->limit(20)->get()
            ->map(fn ($p) => $p->$title.(filled($p->meta_description) ? ' | '.$p->meta_description : ''))
            ->join("\n");
    }

    private function substitute(string $template, Ea $ea, string $type): string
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

        $suppliedImages = collect([
            'live_signal_images' => 'live_signal',
            'myfxbook_review_images' => 'myfxbook_review',
            'other_result_images' => 'other_result',
        ])->flatMap(fn ($type, $collection) => $ea->getMedia($collection)
            ->map(fn ($m) => $m->getUrl().' | type: '.$type.' | note: '.$this->imageNote($m)))
            ->join("\n");

        $setFileScreenshots = $ea->getMedia('set_file_images')
            ->map(fn ($m) => $m->getUrl())
            ->join("\n");

        $setFileNames = $ea->getMedia('set_file_images')
            // Spatie `name` is the uploaded original name without extension; `file_name` is hashed.
            ->map(fn ($m) => $m->name.'.'.pathinfo($m->file_name, PATHINFO_EXTENSION))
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
            '{{top10ea_product_url}}' => rtrim(config('services.frontend.url') ?: 'https://top10ea.com', '/').'/product/'.$ea->slug,
            '{{myfxbook_signals}}' => $myfxbookSignals,
            '{{mql5_signals}}' => $mql5Signals,
            '{{supplied_images}}' => $suppliedImages,
            '{{supplied_contents}}' => $ea->vendor_description ?? '',
            '{{ea_specs}}' => $this->eaSpecs($ea),
            '{{review_notes}}' => $ea->review_notes ?? '',
            '{{set_file_screenshots}}' => $setFileScreenshots,
            '{{set_file_names}}' => $setFileNames,
            '{{set_file_data}}' => $this->setFileData($ea),
            '{{vendor_docs}}' => $ea->setReview?->vendor_docs ?? '',
            '{{config_notes}}' => $ea->setReview?->config_notes ?? '',
            '{{recent_titles}}' => $this->recentTitles($ea, $type),
        ];

        return strtr($template, $replacements);
    }

    /** The editor-given media name; empty when never renamed (name == file base name) or blank. */
    private function imageNote(Media $m): string
    {
        $name = trim($m->name);

        if ($name === pathinfo($m->file_name, PATHINFO_FILENAME)) {
            return '';
        }

        // `|` and line breaks would break the `URL | type | note` line format.
        return trim(preg_replace('/\s+/', ' ', str_replace('|', ' ', $name)));
    }
}
