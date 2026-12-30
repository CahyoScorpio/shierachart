<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

class StorePrice extends Model
{
    protected $fillable = [
        'product_id', 'store_id', 'offer_name', 'price', 'normal_price', 'is_promo',
        'valid_from', 'valid_until', 'source', 'observed_at',
    ];

    protected $casts = [
        'price' => 'integer',
        'normal_price' => 'integer',
        'is_promo' => 'boolean',
        'valid_from' => 'date',
        'valid_until' => 'date',
        'observed_at' => 'datetime',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    /** Harga yang berlaku pada tanggal tertentu (promo belum kadaluarsa, harga normal maksimal 60 hari). */
    public function scopeValidOn(Builder $query, Carbon $date): Builder
    {
        $day = $date->toDateString();

        return $query
            ->where(fn ($q) => $q->whereNull('valid_from')->orWhereDate('valid_from', '<=', $day))
            ->where(fn ($q) => $q->whereNull('valid_until')->orWhereDate('valid_until', '>=', $day))
            ->where('observed_at', '>=', $date->copy()->subDays(config('belanja.price_max_age_days', 60)));
    }
}
