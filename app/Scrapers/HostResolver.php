<?php

namespace App\Scrapers;

/** Pencarian DNS, dipisah supaya bisa diganti di tes. */
class HostResolver
{
    /** @return array<int, string> alamat IPv4 */
    public function resolve(string $host): array
    {
        return gethostbynamel($host) ?: [];
    }
}
