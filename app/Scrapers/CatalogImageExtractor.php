<?php

namespace App\Scrapers;

use Symfony\Component\DomCrawler\Crawler;

final class CatalogImageExtractor
{
    /**
     * Ambil semua tautan gambar katalog dari halaman HTML.
     *
     * @return array<int, string>
     */
    public static function extract(string $html, string $baseUrl, string $pathMustContain): array
    {
        $crawler = new Crawler($html, $baseUrl);
        $urls = [];

        foreach (['a[href]' => 'href', 'img[src]' => 'src', 'img[data-src]' => 'data-src'] as $selector => $attr) {
            $crawler->filter($selector)->each(function (Crawler $node) use ($attr, $baseUrl, $pathMustContain, &$urls) {
                $url = trim((string) $node->attr($attr));
                if ($url === '' || ! preg_match('/\.(jpe?g|png|webp|pdf)(\?.*)?$/i', $url)) {
                    return;
                }
                if (! str_starts_with($url, 'http')) {
                    $url = rtrim($baseUrl, '/').'/'.ltrim($url, '/');
                }
                if (str_contains($url, $pathMustContain)) {
                    $urls[] = $url;
                }
            });
        }

        return array_values(array_unique($urls));
    }
}
