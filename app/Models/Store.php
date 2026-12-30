<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Store extends Model
{
    protected $fillable = ['name', 'type', 'scraper_key', 'url', 'catalog_url', 'catalog_images', 'trip_cost', 'active'];

    protected $casts = ['trip_cost' => 'integer', 'active' => 'boolean', 'catalog_images' => 'array'];

    public function prices(): HasMany
    {
        return $this->hasMany(StorePrice::class);
    }

    public function scrapeRuns(): HasMany
    {
        return $this->hasMany(ScrapeRun::class);
    }
}
