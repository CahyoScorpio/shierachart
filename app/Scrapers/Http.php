<?php

namespace App\Scrapers;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http as HttpFacade;

/** HTTP client bersama untuk semua scraper: User-Agent generik, timeout, retry, jeda antar request. */
final class Http
{
    public static function client(): PendingRequest
    {
        return HttpFacade::withUserAgent(config('belanja.scraper.user_agent'))
            ->timeout(config('belanja.scraper.timeout'))
            ->retry(2, 2000, throw: false)
            ->accept('text/html,application/xhtml+xml');
    }

    public static function get(string $url, array $query = []): string
    {
        $response = self::client()->get($url, $query);
        $response->throw();

        return $response->body();
    }

    public static function pause(): void
    {
        $ms = (int) config('belanja.scraper.delay_ms');
        if ($ms > 0 && ! app()->runningUnitTests()) {
            usleep($ms * 1000);
        }
    }
}
