<?php

namespace App\Scrapers;

/**
 * Promo Superindo dipublikasikan sebagai gambar katalog (Katalog Super Hemat & Promo Koran),
 * bukan teks harga. Scraper ini menyimpan daftar gambar katalog terbaru supaya bisa dilihat
 * di aplikasi; harga dari katalog dimasukkan manual.
 */
class SuperindoScraper implements StoreScraper
{
    public const PAGES = [
        'https://www.superindo.co.id/promosi/katalog-super-hemat/',
        'https://www.superindo.co.id/promosi/promo-koran/',
    ];

    public function fetch(): ScrapeResult
    {
        $images = [];
        foreach (self::PAGES as $i => $url) {
            if ($i > 0) {
                Http::pause();
            }
            $html = Http::get($url);
            $images = array_merge(
                $images,
                CatalogImageExtractor::extract($html, 'https://www.superindo.co.id', '/images/katalog/'),
                CatalogImageExtractor::extract($html, 'https://www.superindo.co.id', '/images/promosi-khusus/'),
            );
        }

        return new ScrapeResult(collect(), self::PAGES[0], array_values(array_unique($images)));
    }
}
