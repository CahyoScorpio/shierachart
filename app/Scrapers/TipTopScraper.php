<?php

namespace App\Scrapers;

use App\Models\Product;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use RuntimeException;

/**
 * Harga Tip Top dibaca dari API toko online shop.tiptop.co.id (JSON, tanpa login, robots.txt
 * mengizinkan). Harga berlaku per outlet; isi TIPTOP_OUTLET_ID. Satu produk punya beberapa
 * varian ukuran, masing-masing jadi satu item. Harga promo = `special_price` selama masa
 * berlakunya, dengan `price` sebagai harga normal.
 */
class TipTopScraper implements StoreScraper
{
    public const API = 'https://shop.tiptop.co.id/api/proxy/product';

    public const CATALOG_URL = 'https://www.tiptop.co.id/promo-products';

    public function fetch(): ScrapeResult
    {
        $items = collect();

        foreach ($this->keywords() as $i => $keyword) {
            if ($i > 0) {
                Http::pause();
            }

            foreach ($this->search($keyword) as $item) {
                $items->put($item->externalId, $item);
            }
        }

        if ($items->isEmpty()) {
            throw new RuntimeException('Tidak ada produk ditemukan di shop.tiptop.co.id; cek outlet atau kata kunci.');
        }

        return new ScrapeResult($items->values(), self::CATALOG_URL);
    }

    /**
     * Cari satu kata kunci di outlet yang dipilih. Dipakai juga oleh pencarian bank harga.
     *
     * @return Collection<int, ScrapedItem>
     */
    public function search(string $keyword): Collection
    {
        $outlet = (string) config('belanja.tiptop.outlet_id');
        if ($outlet === '') {
            throw new RuntimeException('TIPTOP_OUTLET_ID belum diisi di .env.');
        }

        $response = Http::client()->acceptJson()->get(self::API, [
            'page' => 1,
            'limit' => (int) config('belanja.tiptop.per_keyword', 50),
            'sortBy' => 'asc',
            'name' => $keyword,
            'outletId' => $outlet,
            'searchState' => 'true',
        ]);
        $response->throw();

        return self::parseProducts((array) $response->json());
    }

    /**
     * @param  array{data?: array<int, array<string, mixed>>}  $response
     * @return Collection<int, ScrapedItem>
     */
    public static function parseProducts(array $response, ?Carbon $now = null): Collection
    {
        $now ??= Carbon::now();
        $items = collect();

        foreach ($response['data'] ?? [] as $product) {
            $productName = preg_replace('/\s+/', ' ', trim((string) ($product['name'] ?? '')));
            if ($productName === '') {
                continue;
            }

            foreach ($product['info_product']['pricing_stock'] ?? [] as $variant) {
                foreach ($variant['pricing_stock_outlet'] ?? [] as $outlet) {
                    $normal = (int) ($outlet['price'] ?? 0);
                    if ($normal <= 0 || (int) ($outlet['status'] ?? 1) !== 1) {
                        continue;
                    }

                    $promoUntil = self::activePromoUntil($outlet, $normal, $now);
                    $variantName = trim((string) ($variant['name'] ?? ''));

                    $items->push(new ScrapedItem(
                        name: trim($productName.' '.$variantName),
                        price: $promoUntil ? (int) $outlet['special_price'] : $normal,
                        normalPrice: $promoUntil ? $normal : null,
                        isPromo: (bool) $promoUntil,
                        validUntil: $promoUntil,
                        externalId: (string) ($outlet['sku'] ?? $variant['_id'] ?? $productName.' '.$variantName),
                    ));
                }
            }
        }

        return $items;
    }

    /**
     * Akhir masa promo kalau `special_price` sedang berlaku, selain itu null.
     *
     * @param  array<string, mixed>  $outlet
     */
    private static function activePromoUntil(array $outlet, int $normal, Carbon $now): ?Carbon
    {
        $special = (int) ($outlet['special_price'] ?? 0);
        if ($special <= 0 || $special >= $normal) {
            return null;
        }

        $from = self::localDate($outlet['special_from_date'] ?? null)?->startOfDay();
        $until = self::localDate($outlet['special_to_date'] ?? null)?->endOfDay();
        if (($from && $now->lt($from)) || ($until && $now->gt($until))) {
            return null;
        }

        return $until ?? $now->copy()->addDays(7)->endOfDay();
    }

    /** Tanggal promo disimpan sebagai tengah malam UTC; yang dimaksud adalah tanggal kalendernya. */
    private static function localDate(?string $value): ?Carbon
    {
        return $value ? Carbon::parse(substr($value, 0, 10)) : null;
    }

    /**
     * Kata kunci: dari config kalau diisi, kalau tidak pakai nama barang yang dilacak.
     * Ukuran ("2 L", "5 kg") dibuang karena di Tip Top ukuran ada di varian, bukan di nama.
     *
     * @return array<int, string>
     */
    private function keywords(): array
    {
        $names = (array) config('belanja.tiptop.keywords', []) ?: Product::orderBy('name')
            ->limit((int) config('belanja.tiptop.max_keywords', 40))
            ->pluck('name')
            ->all();

        return collect($names)
            ->map(fn (string $name) => self::keywordFor($name))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    public static function keywordFor(string $name): string
    {
        $withoutSize = preg_replace('/\b\d+(?:[.,]\d+)?\s*(?:kg|gr?|gram|l|lt|ltr|liter|ml|pcs|s)\b/i', ' ', $name);

        return mb_strtolower(trim(preg_replace('/\s+/', ' ', $withoutSize)));
    }
}
