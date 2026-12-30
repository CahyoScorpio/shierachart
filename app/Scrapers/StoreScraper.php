<?php

namespace App\Scrapers;

interface StoreScraper
{
    /** Ambil harga/promo terbaru. Melempar exception kalau situs tidak bisa dibaca. */
    public function fetch(): ScrapeResult;
}
