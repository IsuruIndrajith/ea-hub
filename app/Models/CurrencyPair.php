<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class CurrencyPair extends Model
{
    protected $fillable = ['symbol', 'slug', 'sort_order', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    public function eas(): BelongsToMany
    {
        return $this->belongsToMany(Ea::class, 'currency_pair_ea');
    }
}
