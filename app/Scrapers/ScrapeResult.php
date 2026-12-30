<?php

namespace App\Scrapers;

use Illuminate\Support\Collection;

final class ScrapeResult
{
    /**
     * @param  Collection<int, ScrapedItem>  $items
     * @param  array<int, string>  $catalogImages
     */
    public function __construct(
        public readonly Collection $items,
        public readonly ?string $catalogUrl = null,
        public readonly array $catalogImages = [],
    ) {}
}
