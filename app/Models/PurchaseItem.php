<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PurchaseItem extends Model
{
    protected $fillable = ['purchase_id', 'product_id', 'qty', 'unit_price', 'subtotal', 'reference_price', 'saved_amount'];

    protected $casts = [
        'qty' => 'float',
        'unit_price' => 'integer',
        'subtotal' => 'integer',
        'reference_price' => 'integer',
        'saved_amount' => 'integer',
    ];

    public function purchase(): BelongsTo
    {
        return $this->belongsTo(Purchase::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
