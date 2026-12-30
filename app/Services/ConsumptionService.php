<?php

namespace App\Services;

use App\Models\Product;
use App\Models\PurchaseItem;
use App\Models\StockEvent;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Menghitung laju pemakaian barang dari riwayat belanja dan tombol "habis".
 *
 * Satu siklus = satu pembelian sampai barang habis. Akhir siklus adalah event "habis"
 * pertama setelah pembelian itu; kalau tidak ada, pembelian berikutnya dianggap tanda habis.
 */
class ConsumptionService
{
    /**
     * @return array{product:Product,rate:?float,cycle_days:?float,days_per_unit:?float,monthly_need:?float,last_purchase:?Carbon,days_left:?int,run_out_on:?Carbon,is_out:bool,cycles:int}
     */
    public function forProduct(Product $product, ?Carbon $today = null): array
    {
        $today ??= now();

        $purchases = PurchaseItem::query()
            ->join('purchases', 'purchases.id', '=', 'purchase_items.purchase_id')
            ->where('purchase_items.product_id', $product->id)
            ->where('purchases.purchased_at', '<=', $today->toDateString())
            ->orderBy('purchases.purchased_at')
            ->get(['purchase_items.qty', 'purchases.purchased_at'])
            ->groupBy(fn ($row) => Carbon::parse($row->purchased_at)->toDateString())
            ->map(fn ($rows, $date) => ['date' => Carbon::parse($date), 'qty' => (float) $rows->sum('qty')])
            ->values();

        $events = StockEvent::where('product_id', $product->id)
            ->where('occurred_at', '<=', $today)
            ->orderBy('occurred_at')
            ->pluck('occurred_at')
            ->map(fn ($d) => Carbon::parse($d)->startOfDay());

        $rates = [];
        foreach ($purchases as $i => $p) {
            $next = $purchases[$i + 1]['date'] ?? null;
            $habis = $events->first(fn ($e) => $e->gte($p['date']) && ($next === null || $e->lte($next)));
            $end = $habis ?? $next;
            if ($end === null) {
                continue; // siklus masih berjalan
            }
            $days = max(1, (int) $p['date']->diffInDays($end));
            $rates[] = $p['qty'] / $days;
        }

        $rates = array_slice($rates, -config('belanja.consumption_cycles', 3));
        $rate = $rates ? array_sum($rates) / count($rates) : null;

        $last = $purchases->last();
        $isOut = $last !== null && $events->contains(fn ($e) => $e->gte($last['date']));

        $daysLeft = null;
        $runOut = null;
        if ($last && $isOut) {
            $daysLeft = 0;
            $runOut = $events->last();
        } elseif ($last && $rate) {
            $runOut = $last['date']->copy()->addDays((int) round($last['qty'] / $rate));
            $daysLeft = max(0, (int) $today->copy()->startOfDay()->diffInDays($runOut, false));
        }

        return [
            'product' => $product,
            'rate' => $rate,
            'days_per_unit' => $rate ? 1 / $rate : null,
            'monthly_need' => $rate ? round($rate * 30, 2) : null,
            'last_purchase' => $last['date'] ?? null,
            'days_left' => $daysLeft,
            'run_out_on' => $runOut,
            'is_out' => $isOut,
            'cycles' => count($rates),
            'cycle_days' => ($last && $rate) ? round($last['qty'] / $rate, 1) : null,
        ];
    }

    /**
     * Statistik pemakaian semua produk.
     *
     * @return Collection<int, array>
     */
    public function all(?Carbon $today = null): Collection
    {
        return Product::with('category')->orderBy('name')->get()
            ->map(fn (Product $p) => $this->forProduct($p, $today));
    }

    /** Produk yang paling cepat habis: siklus beli → habis terpendek. */
    public function fastestRunningOut(int $limit = 10, ?Carbon $today = null): Collection
    {
        return $this->all($today)
            ->filter(fn ($r) => $r['rate'] !== null)
            ->sortBy('cycle_days')
            ->take($limit)
            ->values();
    }

    /** Produk yang akan habis dalam N hari (atau sudah habis). */
    public function runningOutWithin(int $days, ?Carbon $today = null): Collection
    {
        return $this->all($today)
            ->filter(fn ($r) => $r['days_left'] !== null && $r['days_left'] <= $days)
            ->sortBy('days_left')
            ->values();
    }
}
