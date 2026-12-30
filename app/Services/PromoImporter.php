<?php

namespace App\Services;

use App\Models\ProductAlias;
use App\Models\ScrapeRun;
use App\Models\Store;
use App\Models\StorePrice;
use App\Scrapers\ScrapedItem;
use App\Scrapers\ScrapeResult;
use App\Scrapers\ScraperRegistry;
use Illuminate\Support\Facades\DB;
use Throwable;

class PromoImporter
{
    /** Di bawah 40% median harga per unit yang sudah diketahui → jangan cocokkan otomatis. */
    private const SUSPICIOUS_RATIO = 0.4;

    public function __construct(private ScraperRegistry $registry, private ProductMatcher $matcher) {}

    public function run(Store $store): ScrapeRun
    {
        try {
            $result = $this->registry->make($store->scraper_key, $store)->fetch();
        } catch (Throwable $e) {
            report($e);

            return $store->scrapeRuns()->create([
                'status' => 'failed',
                'error' => mb_substr($e->getMessage(), 0, 1000),
                'ran_at' => now(),
            ]);
        }

        return $this->import($store, $result);
    }

    public function import(Store $store, ScrapeResult $result): ScrapeRun
    {
        return DB::transaction(function () use ($store, $result) {
            if ($result->catalogUrl || $result->catalogImages) {
                $store->update([
                    'catalog_url' => $result->catalogUrl ?? $store->catalog_url,
                    'catalog_images' => $result->catalogImages,
                ]);
            }

            $matched = 0;
            foreach ($result->items as $item) {
                $matched += $this->importItem($store, $item) ? 1 : 0;
            }

            $matched -= $this->pruneSuspiciousAutoMatches();

            return $store->scrapeRuns()->create([
                'status' => $result->items->isEmpty() ? 'catalog_only' : 'ok',
                'items_found' => $result->items->count(),
                'items_matched' => $matched,
                'ran_at' => now(),
            ]);
        });
    }

    /**
     * Simpan hasil pencarian langsung (bukan scrape terjadwal) ke bank harga, tanpa mencatat ScrapeRun.
     *
     * @param  iterable<int, ScrapedItem>  $items
     */
    public function remember(Store $store, iterable $items): void
    {
        DB::transaction(function () use ($store, $items) {
            foreach ($items as $item) {
                $this->importItem($store, $item);
            }
        });
    }

    /** Simpan nama mentah sebagai alias; kalau sudah dicocokkan ke produk, catat harganya. */
    private function importItem(Store $store, ScrapedItem $item): bool
    {
        $alias = ProductAlias::firstOrNew(['store_id' => $store->id, 'raw_name' => $item->name]);
        $alias->fill([
            'external_id' => $item->externalId,
            'last_price' => $item->price,
            'last_normal_price' => $item->normalPrice,
            'last_valid_until' => $item->validUntil,
        ]);
        // Tanda harga ini baru dilihat, walau tidak berubah — bank harga memakai updated_at untuk kesegaran.
        $alias->updated_at = now();
        $this->tryAutoMatch($alias);
        $alias->save();

        if (! $alias->product_id || $alias->ignored) {
            return false;
        }

        $this->recordPrice($alias);

        return true;
    }

    /**
     * Cocokkan otomatis semua barang toko yang belum dicocokkan (dan belum diabaikan),
     * lalu catat harganya. Dipakai tombol "Cocokkan otomatis" untuk data lama.
     */
    public function autoMatchPending(): int
    {
        $matched = 0;
        ProductAlias::whereNull('product_id')->where('ignored', false)->whereNotNull('last_price')
            ->each(function (ProductAlias $alias) use (&$matched) {
                if ($this->tryAutoMatch($alias)) {
                    $alias->save();
                    $this->recordPrice($alias);
                    $matched++;
                }
            });

        return $matched - $this->pruneSuspiciousAutoMatches();
    }

    /**
     * Cek ulang semua pencocokan otomatis terhadap seluruh harga yang sekarang diketahui:
     * yang ternyata jauh di bawah harga umum dilepas lagi (beserta harganya) supaya dicek pengguna.
     */
    private function pruneSuspiciousAutoMatches(): int
    {
        $pruned = 0;
        ProductAlias::where('auto_matched', true)->whereNotNull('product_id')->whereNotNull('last_price')
            ->get()
            ->each(function (ProductAlias $alias) use (&$pruned) {
                if ($this->isSuspiciouslyCheap($alias->last_price / max($alias->qty_factor, 0.001), $alias->product_id)) {
                    $this->forgetPrices($alias);
                    $alias->update(['product_id' => null, 'auto_matched' => false]);
                    $pruned++;
                }
            });

        return $pruned;
    }

    /** Pasang produk ke alias kalau pencocokan otomatis yakin. Tidak menimpa keputusan pengguna. */
    private function tryAutoMatch(ProductAlias $alias): bool
    {
        if ($alias->product_id || $alias->ignored) {
            return false;
        }
        $hit = $this->matcher->autoMatch($alias->raw_name, $alias->rejected_product_ids ?? []);
        if (! $hit) {
            return false;
        }
        [$product, $factor] = $hit;
        if ($this->isSuspiciouslyCheap($alias->last_price / $factor, $product->id)) {
            return false;
        }
        $alias->fill(['product_id' => $product->id, 'qty_factor' => $factor, 'auto_matched' => true]);

        return true;
    }

    /**
     * Harga per unit jauh di bawah harga umum barang itu biasanya data salah (harga varian termurah
     * di marketplace, salah ketik toko) — kalau dicocokkan otomatis, ia akan selalu "termurah". Biarkan pengguna cek.
     */
    private function isSuspiciouslyCheap(float $unitPrice, int $productId): bool
    {
        $known = ProductAlias::where('product_id', $productId)->where('qty_factor', '>', 0)->whereNotNull('last_price')
            ->get(['last_price', 'qty_factor'])
            ->map(fn (ProductAlias $a) => $a->last_price / $a->qty_factor);

        return $known->count() >= 3 && $unitPrice < self::SUSPICIOUS_RATIO * $known->median();
    }

    /** Hapus harga situs toko yang pernah dicatat dari alias ini (dipakai saat pencocokan dilepas). */
    public function forgetPrices(ProductAlias $alias): void
    {
        if (! $alias->product_id) {
            return;
        }
        StorePrice::where('source', 'scraper')
            ->where('store_id', $alias->store_id)
            ->where('product_id', $alias->product_id)
            ->where('offer_name', $alias->raw_name)
            ->delete();
    }

    /**
     * Catat harga terakhir alias ke store_prices, dikonversi ke harga per unit produk.
     * Satu barang toko = satu baris harga: scrape berikutnya mengedit baris itu, bukan menambah baru.
     */
    public function recordPrice(ProductAlias $alias): void
    {
        $factor = $alias->qty_factor > 0 ? $alias->qty_factor : 1;

        StorePrice::updateOrCreate([
            'product_id' => $alias->product_id,
            'store_id' => $alias->store_id,
            'offer_name' => $alias->raw_name,
            'source' => 'scraper',
        ], [
            'price' => (int) round($alias->last_price / $factor),
            'normal_price' => $alias->last_normal_price ? (int) round($alias->last_normal_price / $factor) : null,
            'is_promo' => $alias->last_normal_price !== null,
            'valid_until' => $alias->last_valid_until,
            'observed_at' => now(),
        ]);
    }
}
