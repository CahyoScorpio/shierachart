<?php

namespace App\Scrapers;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use RuntimeException;

/**
 * Scraper umum untuk toko yang ditambahkan dari halaman Harga: cukup isi URL halaman
 * produk/promo. Harga dibaca dari data terstruktur schema.org (JSON-LD `Product`/`Offer`)
 * yang dipasang kebanyakan toko online. Kalau tidak ada, gambar katalog promo di halaman
 * itu disimpan supaya harganya bisa diisi manual.
 */
class UrlScraper implements StoreScraper
{
    public function __construct(private string $url) {}

    public function fetch(): ScrapeResult
    {
        $html = Http::getPublic($this->url);
        $items = self::parseJsonLd($html);

        $origin = parse_url($this->url, PHP_URL_SCHEME).'://'.parse_url($this->url, PHP_URL_HOST);
        $images = array_values(array_filter(
            CatalogImageExtractor::extract($html, $origin, ''),
            fn (string $img) => preg_match('/katalog|catalog|promo|leaflet|flyer/i', $img),
        ));

        if ($items->isEmpty() && $images === []) {
            throw new RuntimeException(self::isBotWall($html)
                ? 'Situs ini memblokir akses otomatis (pemeriksaan anti-bot) dan hanya bisa dibuka lewat browser; isi harganya manual.'
                : 'Tidak ada harga terbaca dari halaman ini. Situs mungkin memuat harga lewat JavaScript; isi harganya manual.');
        }

        return new ScrapeResult($items, $items->isEmpty() ? $this->url : null, $images);
    }

    /** Halaman tantangan Cloudflare / AWS WAF, bukan isi toko. */
    private static function isBotWall(string $html): bool
    {
        return (bool) preg_match('/<title>Just a moment|cf_chl_opt|challenge-platform|awswaf\.com/i', $html);
    }

    /** @return Collection<int, ScrapedItem> */
    public static function parseJsonLd(string $html): Collection
    {
        preg_match_all('#<script[^>]+type=["\']application/ld\+json["\'][^>]*>(.*?)</script>#is', $html, $m);

        $products = [];
        foreach ($m[1] as $json) {
            $data = json_decode(html_entity_decode(trim($json)), true);
            if (is_array($data)) {
                self::collectProducts($data, $products);
            }
        }

        return collect($products)
            ->map(fn (array $p) => self::toItem($p))
            ->filter()
            ->unique('name')
            ->values();
    }

    /** Telusuri JSON-LD (termasuk @graph dan ItemList) dan kumpulkan semua node Product. */
    private static function collectProducts(array $node, array &$products): void
    {
        $types = (array) ($node['@type'] ?? []);
        if (in_array('Product', $types, true)) {
            $products[] = $node;

            return;
        }
        foreach ($node as $value) {
            if (is_array($value)) {
                self::collectProducts($value, $products);
            }
        }
    }

    private static function toItem(array $product): ?ScrapedItem
    {
        $name = trim(preg_replace('/\s+/', ' ', (string) ($product['name'] ?? '')));
        $offer = $product['offers'] ?? null;
        if (is_array($offer) && array_is_list($offer)) {
            $offer = $offer[0] ?? null;
        }
        if ($name === '' || ! is_array($offer)) {
            return null;
        }

        $price = self::money($offer['price'] ?? $offer['lowPrice'] ?? null);
        if (! $price) {
            return null;
        }

        // Harga coret (kalau ada) biasanya di priceSpecification bertipe ListPrice/StrikethroughPrice.
        $normal = null;
        foreach ((array) ($offer['priceSpecification'] ?? []) as $spec) {
            if (is_array($spec) && preg_match('/ListPrice|StrikethroughPrice/', (string) ($spec['priceType'] ?? ''))) {
                $normal = self::money($spec['price'] ?? null);
            }
        }
        $isPromo = $normal !== null && $normal > $price;

        $validUntil = null;
        if ($isPromo && ! empty($offer['priceValidUntil'])) {
            try {
                $validUntil = Carbon::parse($offer['priceValidUntil'])->endOfDay();
            } catch (\Throwable) {
                // tanggal tidak valid → abaikan
            }
        }

        return new ScrapedItem(
            name: $name,
            price: $price,
            normalPrice: $isPromo ? $normal : null,
            isPromo: $isPromo,
            validUntil: $validUntil,
            externalId: isset($product['sku']) ? (string) $product['sku'] : null,
        );
    }

    /** "15.900" / "15900.00" / 15900 → 15900 rupiah. */
    private static function money(mixed $value): ?int
    {
        if (is_int($value) || is_float($value)) {
            return $value > 0 ? (int) round($value) : null;
        }
        if (! is_string($value) || $value === '') {
            return null;
        }
        $digits = preg_replace('/[.,]\d{1,2}$/', '', trim($value)); // buang desimal
        $digits = preg_replace('/\D/', '', $digits);

        return $digits !== '' && (int) $digits > 0 ? (int) $digits : null;
    }
}
