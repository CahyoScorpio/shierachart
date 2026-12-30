<?php

namespace App\Scrapers;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use RuntimeException;

/**
 * Harga Indogrosir diambil dari KlikIndogrosir: halaman kategori menyimpan data produk
 * (harga jual + harga promo) sebagai JSON `var product_details = [...]`.
 * Katalog promo gambar dari indogrosir.co.id/promosi ikut disimpan.
 */
class IndogrosirScraper implements StoreScraper
{
    public const BASE = 'https://klikindogrosir.com';

    public const CATALOG_URL = 'https://www.indogrosir.co.id/promosi';

    /** Kategori yang relevan untuk belanja rumah tangga: [path, div, nama]. */
    public const CATEGORIES = [
        ['searchByListCustom', 51, 'Kebutuhan Dapur'],
        ['searchByListCustom', 31, 'Rumah Tangga'],
        ['searchByListCustom', 27, 'Ibu & Anak'],
        ['searchByListCustom', 79, 'Produk Segar'],
        ['searchByListCustom', 145, 'Rekomendasi Warung Sembako'],
        ['searchByList', 29, 'Makanan'],
        ['searchByList', 28, 'Minuman'],
        ['searchByList', 52, 'Sarapan'],
    ];

    public function __construct(private int $maxPages = 5) {}

    public function fetch(): ScrapeResult
    {
        $items = collect();
        $first = true;

        foreach (self::CATEGORIES as [$path, $div, $name]) {
            for ($page = 1; $page <= $this->maxPages; $page++) {
                if (! $first) {
                    Http::pause();
                }
                $first = false;

                $html = Http::get(self::BASE.'/'.$path, [
                    'div' => $div, 'product_name' => $name, 'kategori_name' => $name, 'page' => $page,
                ]);
                $found = self::parseProducts($html);
                $new = $found->reject(fn (ScrapedItem $i) => $items->has($i->externalId));
                if ($new->isEmpty()) {
                    break;
                }
                foreach ($new as $item) {
                    $items->put($item->externalId, $item);
                }
            }
        }

        if ($items->isEmpty()) {
            throw new RuntimeException('Tidak ada produk ditemukan; struktur halaman KlikIndogrosir mungkin berubah.');
        }

        $images = [];
        try {
            Http::pause();
            $images = CatalogImageExtractor::extract(Http::get(self::CATALOG_URL), 'https://www.indogrosir.co.id', 'klikindogrosir.com/igr/');
        } catch (\Throwable) {
            // katalog gambar opsional
        }

        return new ScrapeResult($items->values(), self::CATALOG_URL, $images);
    }

    /** @return Collection<int, ScrapedItem> */
    public static function parseProducts(string $html): Collection
    {
        if (! preg_match('/var\s+product_details\s*=\s*(\[.*?\]);\s*$/m', $html, $m)) {
            return collect();
        }
        $rows = json_decode($m[1], true);
        if (! is_array($rows)) {
            return collect();
        }

        return collect($rows)
            ->filter(fn ($r) => ! empty($r['long_description']) && ($r['hrg_jual'] ?? 0) > 0 && ($r['isAvailable'] ?? 1))
            ->map(function (array $r) {
                $normal = (int) $r['hrg_jual'];
                $promo = (int) ($r['prmd_hrgjual'] ?? 0);
                $isPromo = ! empty($r['flagpromomd']) && $promo > 0 && $promo < $normal;

                return new ScrapedItem(
                    name: preg_replace('/\s+/', ' ', trim($r['long_description'])),
                    price: $isPromo ? $promo : $normal,
                    normalPrice: $isPromo ? $normal : null,
                    isPromo: $isPromo,
                    validUntil: $isPromo ? Carbon::now()->addDays(7)->endOfDay() : null,
                    externalId: (string) ($r['prdcd'] ?? $r['long_description']),
                );
            })
            ->values();
    }
}
