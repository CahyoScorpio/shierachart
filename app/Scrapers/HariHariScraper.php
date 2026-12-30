<?php

namespace App\Scrapers;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\DomCrawler\Crawler;
use Throwable;

/**
 * Hari Hari Swalayan tidak punya situs yang aktif, jadi datanya dari pihak ketiga: harga promo
 * per barang dari hemat.id, gambar katalog dari katalogpromosi.com. Hanya barang promo yang ada;
 * "Beli 2 Gratis 1" tidak menyebut harga, jadi hanya terlihat di gambar katalog.
 */
class HariHariScraper implements StoreScraper
{
    public const BASE = 'https://www.hemat.id';

    public const LISTING_URL = self::BASE.'/katalog-hari-hari/';

    public const CATALOG_BASE = 'https://katalogpromosi.com';

    public const CATALOG_PAGES = [
        self::CATALOG_BASE.'/promo-jsm-hari-hari-swalayan/',
        self::CATALOG_BASE.'/promo-hari-hari-pasar-swalayan-katalog-belanja/',
    ];

    private const MONTHS = ['jan', 'feb', 'mar', 'apr', 'mei', 'jun', 'jul', 'agu', 'sep', 'okt', 'nov', 'des'];

    public function __construct(private int $maxPages = 5) {}

    public function fetch(): ScrapeResult
    {
        $html = Http::get(self::LISTING_URL);
        if (self::cards($html)->count() === 0) {
            throw new RuntimeException('Tidak ada promo Hari Hari di hemat.id; struktur halamannya mungkin berubah.');
        }

        $items = self::parseProducts($html)->keyBy('externalId');
        foreach (self::categoryUrls($html) as $url) {
            $items = $items->union($this->category($url));
        }

        return new ScrapeResult($items->values(), self::CATALOG_PAGES[0], $this->catalogImages());
    }

    /**
     * Baca halaman satu kategori. Promo yang masih berlaku ada di depan, jadi berhenti
     * begitu ketemu yang sudah berakhir.
     *
     * @return Collection<string, ScrapedItem>
     */
    private function category(string $url): Collection
    {
        $items = collect();

        for ($page = 1; $page <= $this->maxPages; $page++) {
            Http::pause();
            $html = Http::get($url, $page > 1 ? ['page' => $page] : []);
            $items = $items->union(self::parseProducts($html)->keyBy('externalId'));

            $hasExpired = in_array(null, self::cards($html)->each(fn (Crawler $card) => self::validUntil($card)), true);
            $hasNext = (new Crawler($html))->filter('.hpagination a.next')->count() > 0;
            if ($hasExpired || ! $hasNext) {
                break;
            }
        }

        return $items;
    }

    /** @return array<int, string> */
    private function catalogImages(): array
    {
        $images = [];
        foreach (self::CATALOG_PAGES as $url) {
            try {
                Http::pause();
                $images = array_merge($images, CatalogImageExtractor::extract(Http::get($url), self::CATALOG_BASE, '/wp-content/uploads/'));
            } catch (Throwable) {
                // katalog gambar opsional
            }
        }

        // Buang logo, katalog toko lain, dan thumbnail artikel terkait ("...-80x60.jpg").
        return array_values(array_unique(array_filter(
            $images,
            fn (string $image) => str_contains(basename($image), 'hari-hari') && ! preg_match('/-\d+x\d+\.\w+$/', $image),
        )));
    }

    /** @return array<int, string> */
    private static function categoryUrls(string $html): array
    {
        $paths = (new Crawler($html))->filter('a.more[href^="/katalog-hari-hari/"]')->each(fn (Crawler $a) => self::BASE.$a->attr('href'));

        return array_values(array_unique($paths));
    }

    /** @return Collection<int, ScrapedItem> */
    public static function parseProducts(string $html): Collection
    {
        return collect(self::cards($html)->each(fn (Crawler $card) => self::toItem($card)))
            ->filter()
            ->unique('externalId')
            ->values();
    }

    private static function cards(string $html): Crawler
    {
        return (new Crawler($html))->filter('.item.bg-hari-hari[data-promo-id]');
    }

    private static function toItem(Crawler $card): ?ScrapedItem
    {
        $description = self::text($card, '.desc');
        $validUntil = self::validUntil($card);
        $price = self::money('Harga Promo', $description);
        $name = self::name($card);
        if (! $validUntil || $validUntil->isPast() || ! $price || $name === '') {
            return null;
        }

        $normal = self::money('Harga Normal', $description);

        return new ScrapedItem(
            name: $name,
            price: $price,
            normalPrice: $normal > $price ? $normal : null,
            isPromo: true,
            validUntil: $validUntil,
            externalId: $card->attr('data-promo-id'),
        );
    }

    /**
     * Judul berisi merek + ukuran ("Perfetto 120 gr") lalu nama yang sudah berukuran ("Keju Mozzarella 120 gr").
     * Ukuran di merek dibuang supaya tidak dobel, dan merek tidak diulang kalau sudah ada di nama.
     */
    private static function name(Crawler $card): string
    {
        $brandText = self::text($card, '.title .brand');
        $title = Str::squish(Str::after(self::text($card, '.title'), $brandText));
        $brand = trim(preg_replace('/(^|\s)(per\s+)?\d+([.,]\d+)?\s*(kg|gr|g|ml|ltr|lt|l|pcs)\b.*$/i', '', $brandText));

        return $brand === '' || Str::contains($title, $brand, ignoreCase: true) ? $title : "{$brand} {$title}";
    }

    /** Tanggal "13 Des 2026"; null kalau promonya sudah "Expired". */
    private static function validUntil(Crawler $card): ?Carbon
    {
        if (! preg_match('/(\d{1,2}) ([a-z]{3})[a-z]* (\d{4})/i', self::text($card, '.expired'), $m)) {
            return null;
        }
        $month = array_search(strtolower($m[2]), self::MONTHS, true);

        return $month === false ? null : Carbon::create((int) $m[3], $month + 1, (int) $m[1])->endOfDay();
    }

    private static function money(string $label, string $text): ?int
    {
        return preg_match('/'.$label.'\s*Rp\s*([\d.]+)/i', $text, $m) ? (int) str_replace('.', '', $m[1]) : null;
    }

    private static function text(Crawler $card, string $selector): string
    {
        $node = $card->filter($selector);

        return $node->count() ? Str::squish($node->first()->text()) : '';
    }
}
