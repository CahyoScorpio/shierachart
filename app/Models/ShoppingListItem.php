<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Satu barang di daftar belanja rutin (halaman Rencana). store_id null = otomatis toko termurah. */
class ShoppingListItem extends Model
{
    protected $fillable = ['product_id', 'qty', 'store_id'];

    protected $casts = ['qty' => 'float'];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }
}
