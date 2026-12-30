<?php

namespace App\Services;

use App\Models\Product;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/** Menebak produk mana yang cocok dengan nama barang dari toko. Hanya saran; dikonfirmasi pengguna. */
class ProductMatcher
{
    /** Batas wajar kemasan untuk cocok otomatis: buang sachet/bumbu ("Mi rasa Ayam 70g" ≠ ayam per kg). */
    private const MIN_AUTO_FACTOR = 0.2;

    private const MAX_AUTO_FACTOR = 5;

    /**
     * Kata yang menandakan barang olahan/bagian lain, bukan barang itu sendiri ("Mie Telur", "Ceker Ayam",
     * "Bawang Goreng"). Menolak cocok otomatis kecuali kata itu memang ada di nama produk.
     */
    private const AUTO_EXCLUDE = [
        'mie', 'rasa', 'bumbu', 'kaldu', 'saus', 'sambal', 'kerupuk', 'keripik', 'snack', 'abon', 'nugget',
        'sosis', 'bakso', 'ceker', 'hati', 'tulang', 'kulit', 'telur', 'telor', 'tepung', 'goreng', 'bubuk',
        'instan', 'kecap', 'minyak', 'biskuit', 'roti', 'permen', 'sirup',
        'teriyaki', 'katsu', 'karage', 'marinasi', 'crispy', 'geprek', 'kornet', 'corned',
        'gabus', 'kacang', 'asin', 'puyuh', 'bebek', 'nuget',
    ];

    private ?Collection $products = null;

    public function suggest(string $rawName): ?Product
    {
        $raw = $this->tokens($rawName);
        $best = null;
        $bestScore = 0.0;

        foreach ($this->products() as $product) {
            $tokens = $this->tokens($product->name);
            if ($tokens->isEmpty()) {
                continue;
            }
            $score = $tokens->intersect($raw)->count() / $tokens->count();
            if ($score > $bestScore) {
                $bestScore = $score;
                $best = $product;
            }
        }

        return $bestScore >= 0.5 ? $best : null;
    }

    /**
     * Pencocokan otomatis yang ketat — hanya kalau sistem yakin, supaya perbandingan harga tidak tercemar:
     * semua kata nama produk ada di nama barang toko DAN ukuran kemasannya bisa dikonversi ke unit produk
     * (mis. "Beras Ramos 5Kg" → "Beras 5 kg" × 1). Kalau beberapa produk cocok, ambil yang namanya paling spesifik.
     *
     * @param  array<int, int>  $exceptProductIds  produk yang sudah ditolak pengguna untuk barang ini
     * @return array{0: Product, 1: float}|null
     */
    public function autoMatch(string $rawName, array $exceptProductIds = []): ?array
    {
        // Satu listing dengan beberapa ukuran ("250gr / 500gr / 1kg") → harga tidak jelas untuk ukuran mana.
        if (count($this->sizes($rawName)) !== 1) {
            return null;
        }
        // Paket isi banyak ("5 PCS ...", "1 dus isi 10pcs"): harganya untuk beberapa kemasan sekaligus.
        if (preg_match('/\b\d+\s*(pcs|pc|pack|pak|dus|karton|ctn|renteng)\b|\b(dus|karton|grosir)\b/i', $rawName)) {
            return null;
        }

        $raw = $this->tokens($rawName);
        $candidates = $this->products()
            ->whereNotIn('id', $exceptProductIds)
            ->map(fn (Product $p) => [$p, $this->tokens($p->name)])
            ->filter(fn ($c) => $c[1]->isNotEmpty() && $c[1]->diff($raw)->isEmpty())
            ->reject(fn ($c) => $raw->intersect(self::AUTO_EXCLUDE)->diff($c[1])->isNotEmpty())
            ->sortByDesc(fn ($c) => $c[1]->count());

        foreach ($candidates as [$product]) {
            $factor = $this->sizeFactor($rawName, $product);
            if ($factor !== null && $factor >= self::MIN_AUTO_FACTOR && $factor <= self::MAX_AUTO_FACTOR) {
                return [$product, $factor];
            }
        }

        return null;
    }

    /**
     * Tebak isi kemasan dalam unit produk.
     * - Nama produk punya ukuran ("Minyak goreng 2 L") → rasio ukuran: "620mL" → 0,31.
     * - Unit produk kg/liter ("Telur" per kg) → ukuran kemasan: "1.5kg" → 1,5.
     */
    public function guessFactor(string $rawName, Product $product): float
    {
        return $this->sizeFactor($rawName, $product) ?? 1.0;
    }

    /** Seperti guessFactor, tapi null kalau ukuran tidak bisa dikonversi. */
    private function sizeFactor(string $rawName, Product $product): ?float
    {
        $raw = $this->size($rawName);
        if (! $raw) {
            return null;
        }

        $own = $this->size($product->name);
        if ($own && $own[1] === $raw[1] && $own[0] > 0) {
            return round($raw[0] / $own[0], 3);
        }

        $unit = ['kg' => [1000, 'g'], 'liter' => [1000, 'ml'], 'l' => [1000, 'ml']][Str::lower($product->unit)] ?? null;
        if ($unit && $unit[1] === $raw[1]) {
            return round($raw[0] / $unit[0], 3);
        }

        return null;
    }

    /**
     * Barang toko ini olahan/bagian lain dari yang dicari: "Mi Telur" untuk "telur", "Telur Gabus" untuk "telur".
     * Kata penanda yang memang ada di pencarian tidak dihitung ("telur asin" tetap boleh telur asin).
     */
    public function isProcessedVariant(string $rawName, string $wanted): bool
    {
        $wantedTokens = $this->tokens($wanted);
        $markers = $this->tokens($rawName)->intersect(self::AUTO_EXCLUDE)->diff($wantedTokens);

        // "rasa" hanya penanda olahan kalau diikuti barang yang dicari ("mi rasa ayam" untuk "ayam");
        // "susu UHT rasa cokelat" tetap susu.
        if ($markers->contains('rasa') && ! $wantedTokens->contains(fn ($t) => preg_match('/\brasa\s+'.preg_quote($t, '/').'\b/i', $rawName))) {
            $markers = $markers->reject(fn ($m) => $m === 'rasa');
        }

        return $markers->isNotEmpty();
    }

    /**
     * Ukuran kemasan kalau teks menyebut tepat satu ukuran: "Minyak 2 L" → [2000, 'ml'].
     *
     * @return array{0: float, 1: string}|null
     */
    public function packageSize(string $text): ?array
    {
        $sizes = $this->sizes($text);

        return count($sizes) === 1 ? $sizes[0] : null;
    }

    /** "2000mL" → [2000, 'ml'], "5 kg" → [5000, 'g']. Null kalau tidak ada ukuran. */
    private function size(string $text): ?array
    {
        return $this->sizes($text)[0] ?? null;
    }

    /** Semua ukuran berbeda yang disebut di teks, berurutan. "1/2 kg" dihitung sebagai ukuran tersendiri. */
    private function sizes(string $text): array
    {
        preg_match_all('#(\d+(?:[.,]\d+)?(?:/\d+)?)\s*(kg|kilo|gram|gr|g|liter|ltr|l|ml)\b#i', $text, $all, PREG_SET_ORDER);

        $sizes = [];
        foreach ($all as $m) {
            [$a, $b] = array_pad(explode('/', str_replace(',', '.', $m[1])), 2, null);
            $n = $b ? (float) $a / max((float) $b, 1) : (float) $a;
            $size = match (Str::lower($m[2])) {
                'kg', 'kilo' => [$n * 1000, 'g'],
                'g', 'gr', 'gram' => [$n, 'g'],
                'l', 'ltr', 'liter' => [$n * 1000, 'ml'],
                'ml' => [$n, 'ml'],
            };
            $sizes[$size[0].$size[1]] = $size;
        }

        return array_values($sizes);
    }

    private function tokens(string $text): Collection
    {
        // "MI TELUR" (ejaan Tip Top) = mie; "mi" terlalu pendek untuk lolos filter panjang kata di bawah.
        return Str::of($text)->lower()->replaceMatches('/[^a-z0-9 ]+/', ' ')->replaceMatches('/\bmi\b/', 'mie')->explode(' ')
            ->filter(fn ($t) => strlen($t) >= 3 && ! is_numeric($t))
            ->values();
    }

    private function products(): Collection
    {
        return $this->products ??= Product::all();
    }
}
