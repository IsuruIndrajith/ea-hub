<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

class Bundle extends Model implements HasMedia
{
    use HasFactory, InteractsWithMedia, SoftDeletes;

    public const TYPE_MEMBERSHIP = 'membership';

    public const TYPE_BUNDLE = 'bundle';

    protected $fillable = [
        'type', 'name', 'slug', 'short_description', 'long_description', 'status',
        'meta_title', 'meta_description', 'price_cents', 'checkout_product_id', 'checkout_variation_id', 'plans',
    ];

    protected $casts = ['plans' => 'array'];

    public function eas(): BelongsToMany
    {
        return $this->belongsToMany(Ea::class, 'bundle_ea')->withPivot('position')->orderByPivot('position');
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('image')->singleFile();
    }
}
