<?php

namespace App\Services;

use App\Models\Product;
use App\Models\Store;
use App\Models\StorePrice;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class PriceService
{
    /**
     * Harga yang berlaku per toko untuk satu produk, termurah dulu.
     * Per toko: yang termurah dari promo yang masih berlaku dan pengamatan hari terakhir toko itu.
     *
     * @return Collection<int, array{store_id:int,store:Store,offer_name:?string,price:int,normal_price:?int,is_promo:bool,valid_until:?Carbon,source:string,observed_at:Carbon}>
     */
    public function currentPrices(Product $product, ?Carbon $date = null): Collection
    {
        $date ??= now();

        return StorePrice::with('store')
            ->where('product_id', $product->id)
            ->whereHas('store', fn ($q) => $q->where('active', true))
            ->validOn($date)
            ->get()
            ->groupBy('store_id')
            ->map(function (Collection $rows) {
                // Satu toko bisa punya banyak merek untuk barang yang sama (mis. 10 merek beras):
                // ambil yang termurah dari promo yang berlaku + pengamatan hari terakhir toko itu.
                $latestDay = $rows->max('observed_at')->toDateString();
                $pick = $rows
                    ->filter(fn (StorePrice $r) => $r->is_promo || $r->observed_at->toDateString() === $latestDay)
                    ->sortBy([['price', 'asc'], ['observed_at', 'desc']])
                    ->first();

                return [
                    'store_id' => $pick->store_id,
                    'store' => $pick->store,
                    'offer_name' => $pick->offer_name,
                    'price' => $pick->price,
                    'normal_price' => $pick->normal_price,
                    'is_promo' => $pick->is_promo,
                    'valid_until' => $pick->valid_until,
                    'source' => $pick->source,
                    'observed_at' => $pick->observed_at,
                ];
            })
            ->sortBy('price')
            ->values();
    }

    public function best(Product $product, ?Carbon $date = null): ?array
    {
        return $this->currentPrices($product, $date)->first();
    }

    /** Promo yang sedang berlaku, diurutkan dari potongan terbesar. */
    public function activePromos(?Carbon $date = null, int $limit = 20): Collection
    {
        $date ??= now();

        return StorePrice::with(['store', 'product'])
            ->where('is_promo', true)
            ->validOn($date)
            ->get()
            ->map(function (StorePrice $p) {
                $p->discount = $p->normal_price ? max(0, $p->normal_price - $p->price) : 0;

                return $p;
            })
            ->sortByDesc('discount')
            ->take($limit)
            ->values();
    }
}
