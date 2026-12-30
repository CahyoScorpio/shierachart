<?php

namespace App\Scrapers;

use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http as HttpFacade;
use Psr\Http\Message\UriInterface;
use RuntimeException;

/** HTTP client bersama untuk semua scraper: User-Agent generik, timeout, retry, jeda antar request. */
final class Http
{
    private const MAX_REDIRECTS = 5;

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

    /**
     * GET untuk URL yang diisi pengguna: hanya alamat internet publik, supaya server tidak bisa
     * disuruh membuka jaringan internal (SSRF). Tiap redirect diperiksa ulang, dan koneksi dikunci
     * ke IP yang sudah diperiksa supaya DNS tidak bisa berganti jawaban di antaranya.
     */
    public static function getPublic(string $url): string
    {
        $uri = new Uri($url);

        for ($i = 0; $i <= self::MAX_REDIRECTS; $i++) {
            $ips = self::publicIps($uri);
            $port = $uri->getPort() ?? ($uri->getScheme() === 'https' ? 443 : 80);

            $response = self::client()
                ->withoutRedirecting()
                ->withOptions(['curl' => [CURLOPT_RESOLVE => ["{$uri->getHost()}:{$port}:".implode(',', $ips)]]])
                ->get((string) $uri);

            if (! $response->redirect() || $response->header('Location') === '') {
                $response->throw();

                return $response->body();
            }

            $uri = UriResolver::resolve($uri, new Uri($response->header('Location')));
        }

        throw new RuntimeException('Terlalu banyak pengalihan dari URL toko ini.');
    }

    /**
     * IPv4 saja: alamat IPv6 bisa membungkus IPv4 internal (NAT64, 6to4).
     *
     * @return array<int, string>
     */
    private static function publicIps(UriInterface $uri): array
    {
        $host = $uri->getHost();
        if (! in_array($uri->getScheme(), ['http', 'https'], true)
            || $uri->getUserInfo() !== ''
            || ! preg_match('/^[a-z0-9_-]+(\.[a-z0-9_-]+)*$/D', $host)) {
            throw new RuntimeException('URL toko tidak valid.');
        }

        $ips = app(HostResolver::class)->resolve($host);
        if ($ips === []) {
            throw new RuntimeException("Alamat {$host} tidak ditemukan.");
        }
        foreach ($ips as $ip) {
            $public = filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_GLOBAL_RANGE);
            if (! $public || (int) $ip >= 224) { // 224+ = multicast & cadangan
                throw new RuntimeException("Alamat {$host} mengarah ke jaringan internal, jadi tidak diambil.");
            }
        }

        return $ips;
    }

    public static function pause(): void
    {
        $ms = (int) config('belanja.scraper.delay_ms');
        if ($ms > 0 && ! app()->runningUnitTests()) {
            usleep($ms * 1000);
        }
    }
}
