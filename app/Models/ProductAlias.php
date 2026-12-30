<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductAlias extends Model
{
    protected $fillable = ['store_id', 'raw_name', 'external_id', 'product_id', 'qty_factor', 'ignored', 'auto_matched', 'rejected_product_ids', 'last_price', 'last_normal_price', 'last_valid_until'];

    protected $casts = ['ignored' => 'boolean', 'auto_matched' => 'boolean', 'rejected_product_ids' => 'array', 'qty_factor' => 'float', 'last_price' => 'integer', 'last_normal_price' => 'integer', 'last_valid_until' => 'date'];

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
