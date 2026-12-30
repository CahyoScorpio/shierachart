<?php

namespace App\Scrapers;

use Illuminate\Support\Carbon;

final class ScrapedItem
{
    public function __construct(
        public readonly string $name,
        public readonly int $price,
        public readonly ?int $normalPrice = null,
        public readonly bool $isPromo = false,
        public readonly ?Carbon $validUntil = null,
        public readonly ?string $externalId = null,
    ) {}
}
