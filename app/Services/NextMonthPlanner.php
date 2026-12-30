<?php

namespace App\Services;

use App\Models\Product;
use App\Models\Store;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Menyusun daftar belanja bulan depan:
 * 1. Kebutuhan per barang = laju pemakaian × jumlah hari − sisa stok perkiraan di awal bulan, dibulatkan ke unit utuh.
 * 2. Tiap barang ditaruh di toko termurah.
 * 3. Toko yang ongkos perjalanannya lebih besar dari hemat yang didapat dibuang, barangnya pindah ke toko lain.
 * 4. Anggaran diisi: barang pokok dulu, lalu yang paling cepat habis. Sisanya ditandai "tidak masuk".
 */
class NextMonthPlanner
{
    public function __construct(
        private BudgetService $budgets,
        private ConsumptionService $consumption,
        private PriceService $prices,
        private SavingsService $savings,
    ) {}

    /**
     * @param  array<int,float>  $qtyOverrides  [product_id => jumlah] untuk mengganti jumlah hitungan otomatis.
     */
    public function plan(string $month, ?int $totalOverride = null, ?Carbon $today = null, array $qtyOverrides = []): array
    {
        $today ??= now();
        $summary = $this->budgets->summary($month, $today);
        $total = $totalOverride ?? $summary['total'];
        $shopping = max(0, $total - $summary['fixed']);

        $monthStart = BudgetService::monthStart($month);
        $daysInMonth = $monthStart->daysInMonth;
        $daysUntilStart = max(0, (int) $today->copy()->startOfDay()->diffInDays($monthStart, false));

        $stores = Store::where('active', true)->get()->keyBy('id');

        // 1. Kebutuhan + pilihan harga per barang
        $items = $this->consumption->all($today)
            ->filter(fn ($u) => $u['last_purchase'] !== null)
            ->map(function (array $u) use ($daysInMonth, $daysUntilStart, $stores, $qtyOverrides) {
                $product = $u['product'];
                $estimated = $u['rate'] === null;
                $rate = $u['rate'] ?? $this->fallbackRate($product);

                $stockAtStart = $u['days_left'] !== null
                    ? max(0, $u['days_left'] - $daysUntilStart) * $rate
                    : 0;
                $qty = self::roundNeed($rate * $daysInMonth - $stockAtStart);

                // Jumlah yang diatur manual oleh pengguna menimpa hitungan otomatis.
                if (array_key_exists($product->id, $qtyOverrides)) {
                    $qty = max(0.0, (float) $qtyOverrides[$product->id]);
                }
                if ($qty <= 0) {
                    return null;
                }

                return $this->makeItem($product, $qty, $estimated, $u['cycle_days'], $stores);
            })
            ->filter()
            ->values();

        // 1b. Barang tambahan yang diminta pengguna tapi belum ada di riwayat pemakaian.
        $already = $items->map(fn ($i) => $i['product']->id)->all();
        foreach ($qtyOverrides as $pid => $q) {
            $q = max(0.0, (float) $q);
            if ($q <= 0 || in_array((int) $pid, $already, true)) {
                continue;
            }
            if (($product = Product::find($pid)) && ($item = $this->makeItem($product, $q, true, null, $stores))) {
                $items->push($item);
            }
        }
        $items = $items->values();

        // 2-3. Pilih toko dengan mempertimbangkan ongkos perjalanan
        $items = $this->dropUnprofitableStores($items, $stores);

        // 4. Isi anggaran
        $items = $items
            ->sortBy([
                fn ($a, $b) => $b['product']->is_essential <=> $a['product']->is_essential,
                fn ($a, $b) => ($a['cycle_days'] ?? PHP_INT_MAX) <=> ($b['cycle_days'] ?? PHP_INT_MAX),
            ])
            ->values();

        $usedStores = $items->pluck('store_id')->unique();
        $tripCost = (int) $usedStores->sum(fn ($id) => $stores[$id]->trip_cost);
        $available = $shopping - $tripCost;

        $planned = collect();
        $skipped = collect();
        foreach ($items as $item) {
            $price = $item['options'][$item['store_id']]['price'];
            $want = $item['qty'];
            $fit = $price > 0 ? min($want, floor(max(0, $available) / $price)) : $want;

            if ($fit > 0) {
                $cost = (int) round($fit * $price);
                $available -= $cost;
                $planned->push($item + [
                    'planned_qty' => $fit,
                    'unit_price' => $price,
                    'subtotal' => $cost,
                    'is_promo' => $item['options'][$item['store_id']]['is_promo'],
                    'saving' => (int) round(($item['reference_price'] - $price) * $fit),
                    'partial' => $fit < $want,
                ]);
            }
            if ($fit < $want) {
                $skipped->push(['product' => $item['product'], 'missing_qty' => $want - $fit, 'unit_price' => $price]);
            }
        }

        // Toko yang akhirnya tidak dipakai tidak perlu ongkos
        $finalStores = $planned->pluck('store_id')->unique();
        $tripCost = (int) $finalStores->sum(fn ($id) => $stores[$id]->trip_cost);
        $goods = (int) $planned->sum('subtotal');
        $saving = (int) $planned->sum('saving');

        $groups = $planned->groupBy('store_id')->map(fn (Collection $rows, $storeId) => [
            'store' => $stores[$storeId],
            'items' => $rows->sortBy(fn ($r) => $r['product']->name)->values(),
            'subtotal' => (int) $rows->sum('subtotal'),
            'trip_cost' => $stores[$storeId]->trip_cost,
        ])->sortByDesc('subtotal')->values();

        return [
            'month' => $month,
            'total_budget' => $total,
            'fixed' => $summary['fixed'],
            'shopping_budget' => $shopping,
            'groups' => $groups,
            'goods_total' => $goods,
            'trip_total' => $tripCost,
            'grand_total' => $goods + $tripCost,
            'leftover' => $shopping - $goods - $tripCost,
            'saving_vs_reference' => $saving,
            'skipped' => $skipped,
        ];
    }

    /**
     * Bangun satu baris rencana: pilihan harga antar toko + toko termurah.
     * Mengembalikan null kalau barang tak punya harga di toko manapun (tak bisa direncanakan).
     */
    private function makeItem(Product $product, float $qty, bool $estimated, ?int $cycleDays, Collection $stores): ?array
    {
        $options = $this->prices->currentPrices($product)
            ->filter(fn ($p) => $stores->has($p['store_id']))
            ->mapWithKeys(fn ($p) => [$p['store_id'] => $p]);

        $reference = $this->savings->referencePrice($product);
        if ($options->isEmpty() && $reference !== null) {
            $usual = $this->savings->usualStoreId($product);
            if ($usual && $stores->has($usual)) {
                $options = collect([$usual => [
                    'store_id' => $usual, 'store' => $stores[$usual], 'price' => $reference,
                    'normal_price' => null, 'is_promo' => false, 'valid_until' => null,
                    'source' => 'acuan', 'observed_at' => null,
                ]]);
            }
        }
        if ($options->isEmpty()) {
            return null;
        }

        return [
            'product' => $product,
            'qty' => $qty,
            'estimated' => $estimated,
            'cycle_days' => $cycleDays,
            'reference_price' => $reference ?? $options->max('price'),
            'options' => $options,
            'store_id' => $options->sortBy('price')->keys()->first(),
        ];
    }

    /**
     * Bulatkan kebutuhan ke unit utuh. Naik hanya kalau lebihnya berarti (> 0,25 unit),
     * supaya 2,07 karung beras jadi 2, bukan 3.
     */
    public static function roundNeed(float $need): float
    {
        if ($need <= 0.25) {
            return 0.0;
        }

        return (float) max(1, ceil($need - 0.25));
    }

    /** Barang yang baru dibeli sekali: anggap jumlah itu habis dalam sebulan. */
    private function fallbackRate($product): float
    {
        $last = $product->purchaseItems()->latest('id')->value('qty') ?: 1;

        return $last / 30;
    }

    /**
     * Buang toko yang tidak sepadan: kalau ongkos ke toko itu lebih besar dari tambahan biaya
     * memindahkan semua barangnya ke toko lain yang tetap dikunjungi, toko itu dilewati.
     */
    private function dropUnprofitableStores(Collection $items, Collection $stores): Collection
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
