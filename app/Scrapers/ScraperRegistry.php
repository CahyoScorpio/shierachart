<?php

namespace App\Scrapers;

use App\Models\Store;
use InvalidArgumentException;

final class ScraperRegistry
{
    /** scraper_key di tabel stores → kelas scraper. Tambah toko baru di sini. */
    public const SCRAPERS = [
        'superindo' => SuperindoScraper::class,
        'indogrosir' => IndogrosirScraper::class,
        'tiptop' => TipTopScraper::class,
        'harihari' => HariHariScraper::class,
        self::URL => UrlScraper::class,
    ];

    /** Toko yang ditambahkan dari halaman Harga: discrape dari kolom `url` toko itu. */
    public const URL = 'url';

    public function make(string $key, ?Store $store = null): StoreScraper
    {
        $class = self::SCRAPERS[$key] ?? throw new InvalidArgumentException("Scraper '{$key}' tidak dikenal.");

        if ($key === self::URL) {
            $url = $store?->url ?: throw new InvalidArgumentException('Toko ini belum punya URL untuk diambil harganya.');

            return app($class, ['url' => $url]);
        }

        return app($class);
    }

    public static function keys(): array
    {
        return array_keys(self::SCRAPERS);
    }
}
