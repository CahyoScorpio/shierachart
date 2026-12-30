<?php

namespace App\Services;

use App\Models\Product;
use App\Models\ProductAlias;
use App\Models\Store;
use App\Models\StorePrice;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Bank harga: semua barang yang pernah terbaca dari situs toko (product_aliases) ditambah harga
 * yang dicatat sendiri (struk belanja & input manual), dicari dengan kata bebas. Hasilnya dikelompokkan per toko,
 * toko dengan penawaran terbaik paling atas sebagai rekomendasi tempat beli.
 */
class PriceBank
{
    private const SIZE_PATTERN = '#(\d+(?:[.,]\d+)?)\s*(kg|kilo|gram|gr|g|liter|ltr|lt|l|ml)\b#i';

    private const OFFERS_PER_STORE = 3;

    /** Sama dengan batas pencocokan otomatis: di bawah 40% median dianggap data salah. */
    private const SUSPICIOUS_RATIO = 0.4;

    /** Barang yang dihargai per kg/liter: harganya sudah harga per unit itu. */
    private const UNIT_SIZES = ['kg' => [1000.0, 'g'], 'liter' => [1000.0, 'ml'], 'l' => [1000.0, 'ml']];

    private const MAX_CANDIDATES = 500;

    public function __construct(private ProductMatcher $matcher) {}

    /**
     * Kata kunci tanpa ukuran, untuk dicari ke situs toko: "Minyak goreng 2 L" → "minyak goreng".
     */
    public function keyword(string $query): string
    {
        return implode(' ', $this->tokens($query));
    }

    /**
     * Kalau kueri menyebut ukuran ("beras 5 kg"), hanya kemasan ukuran itu yang dibandingkan per harga.
     * Kalau tidak, dibandingkan per kg/liter supaya kemasan beda ukuran tetap adil.
     *
     * @return array{basis: 'price'|'unit', unit_label: ?string, stores: Collection<int, array{store: Store, offers: Collection<int, array{name: string, price: int, normal_price: ?int, is_promo: bool, valid_until: ?Carbon, seen_at: Carbon, unit_price: ?int}>}>}
     */
    public function search(string $query): array
    {
        $empty = ['basis' => 'price', 'unit_label' => null, 'stores' => collect()];
        $tokens = $this->tokens($query);
        if (! $tokens) {
            return $empty;
        }

        $aliases = ProductAlias::with(['store', 'product'])
            ->where('ignored', false)
            ->whereNotNull('last_price')
            ->where('updated_at', '>=', now()->subDays((int) config('belanja.price_max_age_days', 60)))
            ->whereHas('store', fn ($q) => $q->where('active', true))
            ->where(function ($q) use ($tokens) {
                foreach ($tokens as $token) {
                    $q->where('raw_name', 'like', "%{$token}%");
                }
            })
            ->orderBy('last_price')
            ->limit(self::MAX_CANDIDATES)
            ->get()
            // LIKE juga cocok dengan potongan kata ("santan" di "SANTANG"); pastikan kata utuh.
            ->filter(fn (ProductAlias $alias) => ! array_diff($tokens, $this->tokens($alias->raw_name)));

        $offers = $aliases->map(fn (ProductAlias $alias) => $this->offer($alias))
            ->concat($this->recordedOffers($tokens))
            ->reject(fn (array $o) => $this->matcher->isProcessedVariant($o['name'], $query))
            ->values();
        if ($offers->isEmpty()) {
            return $empty;
        }

        $basis = 'price';
        $unitLabel = null;
        $querySize = $this->matcher->packageSize($query);

        if ($querySize) {
            $sameSize = $offers->filter(fn ($o) => $o['size'] && $o['size'][1] === $querySize[1]
                && abs($o['size'][0] - $querySize[0]) <= $querySize[0] * 0.01);
            $offers = $sameSize->isNotEmpty() ? $sameSize : $offers;
        } else {
            $dimension = $offers->pluck('size')->filter()->countBy(fn ($size) => $size[1])->sortDesc()->keys()->first();
            if ($dimension) {
                $basis = 'unit';
                $unitLabel = $dimension === 'g' ? 'kg' : 'L';
                $offers = $offers->map(function (array $o) use ($dimension) {
                    if ($o['size'] && $o['size'][1] === $dimension && $o['size'][0] > 0) {
                        $o['unit_price'] = (int) round($o['price'] / $o['size'][0] * 1000);
                    }

                    return $o;
                });

                // Harga per kg/liter jauh di bawah harga umum biasanya listing salah (harga varian
                // termurah, salah satuan) — jangan sampai jadi rekomendasi.
                $unitPrices = $offers->pluck('unit_price')->filter();
                if ($unitPrices->count() >= 3) {
                    $floor = self::SUSPICIOUS_RATIO * $unitPrices->median();
                    $offers = $offers->reject(fn (array $o) => $o['unit_price'] !== null && $o['unit_price'] < $floor);
                }
            }
        }

        $rank = fn (array $o) => [$o['unit_price'] === null ? 1 : 0, $o['unit_price'] ?? $o['price'], $o['price']];

        $stores = $offers
            ->sortBy($rank)
            ->groupBy(fn ($o) => $o['store']->id)
            ->map(fn (Collection $storeOffers) => [
                'store' => $storeOffers->first()['store'],
                'offers' => $storeOffers->take(self::OFFERS_PER_STORE)
                    ->map(fn ($o) => collect($o)->except(['store', 'size'])->all())
                    ->values(),
            ])
            ->sortBy(fn ($s) => $rank($s['offers']->first()))
            ->values();

        return ['basis' => $basis, 'unit_label' => $unitLabel, 'stores' => $stores];
    }

    /**
     * Harga dari struk & input manual untuk barang yang namanya cocok dengan kueri — harga yang benar-benar
     * dibayar, jadi ikut dibandingkan. Per toko per barang diambil catatan terbaru.
     *
     * @param  array<int, string>  $tokens
     * @return Collection<int, array<string, mixed>>
     */
    private function recordedOffers(array $tokens): Collection
    {
        $productIds = Product::all(['id', 'name'])
            ->filter(function (Product $product) use ($tokens) {
                // Cocok kalau semua kata kueri ada di nama barang ("susu uht" → "Susu UHT 1 L"),
                // atau semua kata nama barang ada di kueri ("telur ayam negeri" → "Telur").
                $name = $this->tokens($product->name);
                $longWords = array_filter($name, fn ($t) => strlen($t) >= 3);

                return $name && (! array_diff($tokens, $name) || ($longWords && ! array_diff($longWords, $tokens)));
            })
            ->pluck('id');
        if ($productIds->isEmpty()) {
            return collect();
        }

        return StorePrice::with(['store', 'product'])
            ->whereIn('product_id', $productIds)
            ->whereIn('source', ['struk', 'manual'])
            ->whereHas('store', fn ($q) => $q->where('active', true))
            ->validOn(now())
            ->orderByDesc('observed_at')
            ->orderByDesc('id')
            ->get()
            ->unique(fn (StorePrice $p) => $p->store_id.'-'.$p->product_id)
            ->map(fn (StorePrice $p) => [
                'store' => $p->store,
                'name' => $p->product->name.' ('.($p->source === 'struk' ? 'struk belanja' : 'dicatat manual').')',
                'price' => $p->price,
                'normal_price' => $p->is_promo ? $p->normal_price : null,
                'is_promo' => $p->is_promo,
                'valid_until' => $p->is_promo ? $p->valid_until : null,
                'seen_at' => $p->observed_at,
                'size' => $this->matcher->packageSize($p->product->name) ?? self::UNIT_SIZES[Str::lower($p->product->unit)] ?? null,
                'unit_price' => null,
            ])
            ->values();
    }

    /** Harga yang berlaku sekarang: promo yang sudah lewat kembali ke harga normalnya. */
    private function offer(ProductAlias $alias): array
    {
        $promoExpired = $alias->last_normal_price && $alias->last_valid_until?->endOfDay()->isPast();
        $isPromo = $alias->last_normal_price !== null && ! $promoExpired;

        return [
            'store' => $alias->store,
            'name' => $alias->raw_name,
            'price' => $promoExpired ? $alias->last_normal_price : $alias->last_price,
            'normal_price' => $isPromo ? $alias->last_normal_price : null,
            'is_promo' => $isPromo,
            'valid_until' => $isPromo ? $alias->last_valid_until : null,
            'seen_at' => $alias->updated_at,
            'size' => $this->matcher->packageSize($alias->raw_name) ?? $this->matchedSize($alias),
            'unit_price' => null,
        ];
    }

    /**
     * Ukuran dari pencocokan pengguna: "TELUR AYAM NEGERI 16BTR" dicocokkan ke Telur (per kg) × 1 → 1 kg.
     *
     * @return array{0: float, 1: string}|null
     */
    private function matchedSize(ProductAlias $alias): ?array
    {
        $product = $alias->product;
        if (! $product || $alias->qty_factor <= 0) {
            return null;
        }
        $unitSize = $this->matcher->packageSize($product->name) ?? self::UNIT_SIZES[Str::lower($product->unit)] ?? null;

        return $unitSize ? [$unitSize[0] * $alias->qty_factor, $unitSize[1]] : null;
    }

    /** @return array<int, string> */
    private function tokens(string $query): array
    {
        return Str::of(preg_replace(self::SIZE_PATTERN, ' ', $query))
            ->lower()
            ->replaceMatches('/[^a-z0-9]+/', ' ')
            ->explode(' ')
            ->filter(fn ($t) => strlen($t) >= 2 && ! is_numeric($t))
            ->unique()
            ->values()
            ->all();
    }
}
