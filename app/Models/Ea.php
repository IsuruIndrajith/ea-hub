<?php

namespace App\Models;

use App\Support\SlugVersion;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;
use Spatie\Image\Enums\Fit;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class Ea extends Model implements HasMedia
{
    use HasFactory, InteractsWithMedia, LogsActivity, SoftDeletes;

    protected $table = 'eas';

    protected $fillable = [
        'name', 'version', 'slug', 'platform', 'vendor_link', 'vendor_url', 'product_page_url',
        'supported_pairs', 'recommended_timeframe', 'strategy_type',
        'account_type', 'min_deposit', 'recommended_deposit',
        'recommended_leverage', 'vps_requirement', 'developer_name',
        'developer_background', 'myfxbook_link', 'myfxbook_gain', 'product_type',
        'primary_keywords', 'secondary_keywords', 'developer_profile_link', 'created_by', 'updated_by',
        'checkout_product_id', 'checkout_variation_id', 'checkout_notes',
        'vendor_description', 'review_notes',
    ];

    protected $casts = [
        'supported_pairs' => 'array',
        'primary_keywords' => 'array',
        'secondary_keywords' => 'array',
    ];

    public function productPage(): HasOne
    {
        return $this->hasOne(ProductPage::class);
    }

    public function eaCategories(): BelongsToMany
    {
        return $this->belongsToMany(EaCategory::class, 'ea_ea_category');
    }

    public function currencyPairs(): BelongsToMany
    {
        return $this->belongsToMany(CurrencyPair::class, 'currency_pair_ea');
    }

    /** Symbols ticked on the form; EAs from before the tick boxes fall back to the old text column. */
    public function pairSymbols(): array
    {
        return $this->currencyPairs->where('is_active', true)->sortBy('sort_order')->pluck('symbol')->values()->all() ?: ($this->supported_pairs ?? []);
    }

    public function setReview(): HasOne
    {
        return $this->hasOne(SetReview::class);
    }

    public function generatedContents(): HasMany
    {
        return $this->hasMany(GeneratedContent::class);
    }

    public function generatedProductPage(): HasOne
    {
        return $this->hasOne(GeneratedContent::class)
            ->where('type', GeneratedContent::TYPE_PRODUCT_PAGE);
    }

    public function generatedSetReview(): HasOne
    {
        return $this->hasOne(GeneratedContent::class)
            ->where('type', GeneratedContent::TYPE_SET_REVIEW);
    }

    public function signals(): HasMany
    {
        return $this->hasMany(EaSignal::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function setVendorUrlAttribute(?string $value): void
    {
        $this->attributes['vendor_url'] = $value;
        $this->attributes['vendor_link'] = $value;
    }

    public function setVendorLinkAttribute(?string $value): void
    {
        $this->attributes['vendor_link'] = $value;
        $this->attributes['vendor_url'] = $value;
    }

    public function registerMediaConversions(?Media $media = null): void
    {
        // Resized copy sent to the store; non-queued so it exists as soon as the upload finishes.
        $this->addMediaConversion('web')->fit(Fit::Max, 1600, null)->keepOriginalImageFormat()->nonQueued();
    }

    /** URL sent to the store: the resized conversion when generated, else the original. */
    public static function storeUrl(Media $m): string
    {
        return $m->hasGeneratedConversion('web') ? $m->getUrl('web') : $m->getUrl();
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('live_signal_images')->useDisk('public');
        $this->addMediaCollection('myfxbook_review_images')->useDisk('public');
        $this->addMediaCollection('other_result_images')->useDisk('public');
        $this->addMediaCollection('set_file_images')->useDisk('public');
    }

    /** Version-free slug for a name, e.g. "One Shoot AI MT5 v6.16" becomes one-shoot-ai-mt5. */
    public static function baseSlug(string $name): string
    {
        return SlugVersion::strip(Str::slug($name)) ?: 'ea';
    }

    /**
     * Blocks a second Ea on the same URL slug (never a silent -2 suffix). Same version-free slug and platform
     * means a new version of the same EA: update the existing record (same product and URL) instead of adding one.
     */
    public static function slugConflict(string $name, ?string $platform, ?int $ignoreId = null): ?string
    {
        $base = static::baseSlug($name);
        // Legacy slugs still carry the version (gold-titan-v10): compare their version-free form too.
        $other = static::withTrashed()->where(fn ($q) => $q->where('slug', $base)->orWhere('slug', 'like', $base.'-%'))
            ->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))->get()
            ->filter(fn (Ea $e) => SlugVersion::strip($e->slug) === $base)
            ->sortBy(fn (Ea $e) => $e->trashed() ? 1 : 0)->first();
        if (! $other) {
            return null;
        }
        $suffix = 2;
        while (static::withTrashed()->where('slug', $base.'-'.$suffix)->exists()) {
            $suffix++;
        }
        $suggestion = "to make it a separate EA, change the name so the URL differs (for example add a word, giving {$base}-{$suffix}).";
        if ($other->trashed()) {
            return "The URL slug \"{$base}\" belongs to a deleted EA (\"{$other->name}\", #{$other->id}). Restore that EA instead of creating a new one, or {$suggestion}";
        }
        $suggestion = ucfirst($suggestion);
        if (strcasecmp((string) $other->platform, (string) $platform) === 0) {
            return "This looks like a new version of the existing EA \"{$other->name}\" (#{$other->id}, version {$other->version}), which already uses the URL slug \"{$other->slug}\". Open that EA and update its version and content instead, so it stays the same product and URL. {$suggestion}";
        }

        return "Another EA (\"{$other->name}\", #{$other->id}) already uses the URL slug \"{$other->slug}\". {$suggestion}";
    }

    protected static function booted(): void
    {
        static::saving(function (Ea $ea): void {
            // The slug is version-free and only follows the name (the version has its own field).
            // Existing records keep their slug unless the name changes, so unrelated edits never fail.
            if (! $ea->exists || $ea->isDirty('name') || blank($ea->slug)) {
                if ($message = static::slugConflict((string) $ea->name, $ea->platform, $ea->exists ? $ea->getKey() : null)) {
                    throw ValidationException::withMessages(['name' => $message]);
                }
                $ea->slug = static::baseSlug((string) $ea->name);
            }

            if (! $ea->exists && auth()->check()) {
                $ea->created_by = auth()->id();
            }

            if (auth()->check()) {
                $ea->updated_by = auth()->id();
            }
        });
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['name', 'version', 'vendor_url', 'primary_keywords', 'secondary_keywords'])
            ->logOnlyDirty();
    }
}
