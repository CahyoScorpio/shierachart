<?php

namespace App\Services;

use App\Models\Product;
use App\Models\PurchaseItem;
use App\Models\SavingsAllocation;
use App\Models\StorePrice;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class SavingsService
{
    public function __construct(
        private PriceService $prices,
        private ConsumptionService $consumption,
    ) {}

    /**
     * Harga acuan = rata-rata harga yang dibayar pada 3 pembelian terakhir.
     * Kalau belum pernah beli: harga normal terbaru di toko langganan, lalu median harga normal yang berlaku.
     */
    public function referencePrice(Product $product, ?int $excludePurchaseId = null): ?int
    {
        $paid = PurchaseItem::query()
            ->join('purchases', 'purchases.id', '=', 'purchase_items.purchase_id')
            ->where('purchase_items.product_id', $product->id)
            ->when($excludePurchaseId, fn ($q) => $q->where('purchases.id', '!=', $excludePurchaseId))
            ->orderByDesc('purchases.purchased_at')
            ->orderByDesc('purchase_items.id')
            ->limit(3)
            ->pluck('purchase_items.unit_price');

        if ($paid->isNotEmpty()) {
            return (int) round($paid->avg());
        }

        if ($product->preferred_store_id) {
            $normal = StorePrice::where('product_id', $product->id)
                ->where('store_id', $product->preferred_store_id)
                ->latest('observed_at')
                ->first();
            if ($normal) {
                return $normal->normal_price ?? $normal->price;
            }
        }

        $normals = $this->prices->currentPrices($product)
            ->map(fn ($p) => $p['normal_price'] ?? $p['price'])
            ->sort()->values();

        return $normals->isEmpty() ? null : (int) $normals->median();
    }

    /** Toko tempat produk paling sering dibeli (atau toko langganan yang diset). */
    public function usualStoreId(Product $product): ?int
    {
        return $product->preferred_store_id ?? PurchaseItem::query()
            ->join('purchases', 'purchases.id', '=', 'purchase_items.purchase_id')
            ->where('purchase_items.product_id', $product->id)
            ->selectRaw('purchases.store_id, count(*) as n')
            ->groupBy('purchases.store_id')
            ->orderByDesc('n')
            ->value('purchases.store_id');
    }

    /** Hemat yang sudah terjadi pada belanja bulan ini (bisa negatif kalau beli lebih mahal). */
    public function realizedInMonth(string $month): int
    {
        $start = BudgetService::monthStart($month);

        return (int) PurchaseItem::query()
            ->join('purchases', 'purchases.id', '=', 'purchase_items.purchase_id')
            ->whereBetween('purchases.purchased_at', [$start->toDateString(), $start->copy()->endOfMonth()->toDateString()])
            ->sum('purchase_items.saved_amount');
    }

    public function allocatedInMonth(string $month): int
    {
        return (int) SavingsAllocation::where('month', $month)
            ->where('source', SavingsAllocation::SOURCE_HEMAT)
            ->sum('amount');
    }

    /** Hemat bulan ini yang belum dialokasikan ke kebutuhan lain. */
    public function unallocatedInMonth(string $month): int
    {
        return max(0, $this->realizedInMonth($month) - $this->allocatedInMonth($month));
    }

    /**
     * Peluang hemat per barang: harga acuan vs harga termurah yang berlaku sekarang.
     * Contoh: beras acuan 75.000, Toko A 68.000, butuh 2/bulan → hemat 7.000/unit, 14.000/bulan.
     *
     * @return Collection<int, array>
     */
    public function opportunities(?Carbon $date = null): Collection
    {
        return $this->consumption->all($date)
            ->map(function (array $usage) use ($date) {
                $product = $usage['product'];
                $best = $this->prices->best($product, $date);
                $reference = $this->referencePrice($product);
                if (! $best || ! $reference) {
                    return null;
                }

                $perUnit = $reference - $best['price'];
                if ($perUnit <= 0) {
                    return null;
                }

                $monthlyNeed = $usage['monthly_need'] ?? 1.0;
                $usualStoreId = $this->usualStoreId($product);
                $saving = (int) round($perUnit * $monthlyNeed);
                $otherStore = $usualStoreId !== null && $usualStoreId !== $best['store_id'];
                // Ongkos ke toko lain dihitung penuh di sini; di rencana belanja ongkos dibagi ke semua barang di toko itu.
                $tripCost = $otherStore ? $best['store']->trip_cost : 0;

                return [
                    'product' => $product,
                    'reference_price' => $reference,
                    'best' => $best,
                    'saving_per_unit' => $perUnit,
                    'monthly_need' => $monthlyNeed,
                    'needs_estimated' => $usage['monthly_need'] === null,
                    'saving_per_month' => $saving,
                    'other_store' => $otherStore,
                    'trip_cost' => $tripCost,
                    'net_saving_per_month' => $saving - $tripCost,
                    'worth_it_alone' => $saving > $tripCost,
                ];
            })
            ->filter()
            ->sortByDesc('saving_per_month')
            ->values();
    }

    public function potentialPerMonth(?Carbon $date = null): int
    {
        return (int) $this->opportunities($date)->sum('saving_per_month');
    }

    /** Riwayat hemat nyata per bulan (untuk grafik tren). */
    public function monthlyHistory(int $months = 6, ?Carbon $today = null): Collection
    {
        $today ??= now();

        return collect(range($months - 1, 0))->map(function ($ago) use ($today) {
            $month = $today->copy()->startOfMonth()->subMonths($ago)->format('Y-m');

            return ['month' => $month, 'saved' => $this->realizedInMonth($month)];
        });
    }
}
