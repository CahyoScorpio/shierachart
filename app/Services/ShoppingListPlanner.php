<?php

namespace App\Services;

use App\Models\Product;
use App\Models\Store;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Dari daftar "mau beli apa" (barang + jumlah), susun rekomendasi belanja:
 * 1. Tiap barang ditaruh di toko termurah (promo berlaku > harga normal > harga acuan).
 * 2. Toko yang ongkos perjalanannya lebih besar dari selisih harga dibuang; barangnya pindah ke toko lain.
 * 3. Barang dikelompokkan per toko, lengkap dengan subtotal, ongkos, dan perkiraan hemat.
 * Barang yang tokonya dipilih sendiri ("beli di") tetap di toko itu dan tidak ikut dipindah.
 */
class ShoppingListPlanner
{
    public function __construct(
        private PriceService $prices,
        private SavingsService $savings,
    ) {}

    /**
     * @param  array<int, array{product_id:int|string, qty:int|float|string, store_id?:int|string|null}>  $wishlist
     */
    public function plan(array $wishlist, ?Carbon $today = null): array
    {
        $today ??= now();
        $stores = Store::where('active', true)->get()->keyBy('id');

        $productIds = collect($wishlist)->pluck('product_id')->filter()->unique();
        $products = Product::whereIn('id', $productIds)->get()->keyBy('id');

        $items = collect();
        $unpriced = collect();

        foreach ($wishlist as $row) {
            $pid = (int) ($row['product_id'] ?? 0);
            $qty = (float) ($row['qty'] ?? 0);
            if ($pid <= 0 || $qty <= 0 || ! $products->has($pid)) {
                continue;
            }
            $product = $products[$pid];

            $options = $this->prices->currentPrices($product, $today)
                ->filter(fn ($p) => $stores->has($p['store_id']))
                ->mapWithKeys(fn ($p) => [$p['store_id'] => $p]);

            $reference = $this->savings->referencePrice($product);

            // Tidak ada harga terpantau: pakai harga acuan di toko langganan, kalau ada.
            if ($options->isEmpty() && $reference !== null) {
                $usual = $this->savings->usualStoreId($product);
                if ($usual && $stores->has($usual)) {
                    $options = collect([$usual => [
                        'store_id' => $usual, 'store' => $stores[$usual], 'offer_name' => null, 'price' => $reference,
                        'normal_price' => null, 'is_promo' => false, 'valid_until' => null,
                        'source' => 'acuan', 'observed_at' => null,
                    ]]);
                }
            }

            // Toko pilihan pengguna yang belum punya harga terpantau: pakai harga acuan di sana.
            $pinned = (int) ($row['store_id'] ?? 0);
            if ($pinned && $stores->has($pinned) && ! $options->has($pinned) && $reference !== null) {
                $options->put($pinned, [
                    'store_id' => $pinned, 'store' => $stores[$pinned], 'offer_name' => null, 'price' => $reference,
                    'normal_price' => null, 'is_promo' => false, 'valid_until' => null,
                    'source' => 'acuan', 'observed_at' => null,
                ]);
            }
            $pinned = $options->has($pinned) ? $pinned : null;

            if ($options->isEmpty()) {
                $unpriced->push(['product' => $product, 'qty' => $qty]);

                continue;
            }

            $items->push([
                'product' => $product,
                'qty' => $qty,
                'reference_price' => $reference ?? $options->max('price'),
                'options' => $options,
                'store_id' => $pinned ?? $options->sortBy('price')->keys()->first(),
                'pinned' => $pinned !== null,
            ]);
        }

        $items = $this->optimizeStores($items, $stores);

        $groups = $items->groupBy('store_id')->map(function (Collection $rows, $storeId) use ($stores) {
            $lines = $rows->map(function ($item) {
                $pick = $item['options'][$item['store_id']];
                $subtotal = (int) round($pick['price'] * $item['qty']);
                $cheapest = $item['options']->sortBy('price')->first();

                return [
                    'product' => $item['product'],
                    'qty' => $item['qty'],
                    'unit_price' => $pick['price'],
                    'offer_name' => $pick['offer_name'] ?? null,
                    'subtotal' => $subtotal,
                    'is_promo' => $pick['is_promo'],
                    'normal_price' => $pick['normal_price'] ?? null,
                    'valid_until' => $pick['valid_until'],
                    'source' => $pick['source'],
                    'saving' => (int) round(($item['reference_price'] - $pick['price']) * $item['qty']),
                    'alt_count' => $item['options']->count() - 1,
                    'pinned' => $item['pinned'],
                    // Kalau tokonya dipilih sendiri tapi ada yang lebih murah, beri tahu.
                    'cheaper' => $cheapest['price'] < $pick['price']
                        ? ['store' => $cheapest['store'], 'price' => $cheapest['price']]
                        : null,
                ];
            })->sortByDesc('saving')->values();

            return [
                'store' => $stores[$storeId],
                'items' => $lines,
                'subtotal' => (int) $lines->sum('subtotal'),
                'trip_cost' => (int) $stores[$storeId]->trip_cost,
                'saving' => (int) $lines->sum('saving'),
            ];
        })->sortByDesc('subtotal')->values();

        $goods = (int) $groups->sum('subtotal');
        $trip = (int) $groups->sum('trip_cost');

        return [
            'groups' => $groups,
            'unpriced' => $unpriced,
            'store_count' => $groups->count(),
            'goods_total' => $goods,
            'trip_total' => $trip,
            'grand_total' => $goods + $trip,
            'saving_total' => (int) $groups->sum('saving'),
        ];
    }

    /**
     * Buang toko yang tidak sepadan: kalau ongkos ke toko itu lebih besar dari tambahan biaya
     * memindahkan semua barangnya ke toko lain yang tetap dikunjungi, toko itu dilewati.
     */
    private function optimizeStores(Collection $items, Collection $stores): Collection
    {
        while (true) {
            $used = $items->pluck('store_id')->unique();
            $worst = null;

            foreach ($used as $storeId) {
                $trip = $stores[$storeId]->trip_cost;
                if ($trip <= 0) {
                    continue;
                }

                $extra = 0;
                $moves = [];
                foreach ($items as $i => $item) {
                    if ($item['store_id'] !== $storeId) {
                        continue;
                    }
                    if ($item['pinned']) {
                        $extra = PHP_INT_MAX;
                        break;
                    }
                    $alt = $item['options']
                        ->filter(fn ($p, $id) => $id !== $storeId && $used->contains($id))
                        ->sortBy('price')
                        ->first();
                    if (! $alt) {
                        $extra = PHP_INT_MAX;
                        break;
                    }
                    $extra += ($alt['price'] - $item['options'][$storeId]['price']) * $item['qty'];
                    $moves[$i] = $alt['store_id'];
                }

                $gain = $trip - $extra;
                if ($extra !== PHP_INT_MAX && $gain > 0 && ($worst === null || $gain > $worst['gain'])) {
                    $worst = ['gain' => $gain, 'moves' => $moves];
                }
            }

            if ($worst === null) {
                return $items;
            }

            $items = $items->map(function ($item, $i) use ($worst) {
                if (isset($worst['moves'][$i])) {
                    $item['store_id'] = $worst['moves'][$i];
                }

                return $item;
            });
        }
    }
}
