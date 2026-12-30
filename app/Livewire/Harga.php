<?php

namespace App\Livewire;

use App\Models\Product;
use App\Models\ProductAlias;
use App\Models\ScrapeRun;
use App\Models\Store;
use App\Models\StorePrice;
use App\Scrapers\ScraperRegistry;
use App\Scrapers\TipTopScraper;
use App\Services\PriceBank;
use App\Services\PriceService;
use App\Services\PromoImporter;
use App\Services\SavingsService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Component;
use Throwable;

#[Title('Harga & Promo')]
class Harga extends Component
{
    public const STORE_TYPES = ['supermarket', 'grosir', 'minimarket', 'online', 'pasar', 'lainnya'];

    public $productId = '';

    /** Cari barang apa saja di bank harga (semua barang yang terbaca dari situs toko). */
    public string $bankQuery = '';

    // Form input manual
    public $formStoreId = '';

    public $formPrice = '';

    public $formNormalPrice = '';

    public string $formValidUntil = '';

    public ?int $showCatalogOf = null;

    // Form tambah toko
    public bool $showStoreForm = false;

    public string $newStoreName = '';

    public string $newStoreType = 'supermarket';

    public string $newStoreUrl = '';

    public function mount(): void
    {
        $this->productId = (string) (Product::orderBy('name')->value('id') ?? '');
    }

    /**
     * Tekan Enter/Cari: selain bank harga yang sudah ada, cari langsung juga ke Tip Top supaya
     * barang yang belum pernah di-scrape tetap muncul. Kata kunci yang sama cukup sekali per jam.
     */
    public function searchBank(PriceBank $bank, PromoImporter $importer): void
    {
        $keyword = $bank->keyword($this->bankQuery);
        $tipTop = Store::where('active', true)->where('scraper_key', 'tiptop')->first();
        if (mb_strlen($keyword) < 2 || ! $tipTop) {
            return;
        }

        $cacheKey = 'tiptop-search:'.md5($keyword);
        if (Cache::has($cacheKey)) {
            return;
        }

        try {
            $importer->remember($tipTop, app(TipTopScraper::class)->search($keyword));
            Cache::put($cacheKey, true, now()->addHour());
        } catch (Throwable $e) {
            report($e);
            $this->dispatch('toast', message: 'Tip Top tidak bisa dihubungi; hasil dari data yang sudah ada.');
        }
    }

    public function savePrice(): void
    {
        $this->validate([
            'productId' => 'required|exists:products,id',
            'formStoreId' => 'required|exists:stores,id',
            'formPrice' => 'required|integer|min:1',
            'formNormalPrice' => 'nullable|integer|gt:formPrice',
            'formValidUntil' => 'nullable|date|after_or_equal:today',
        ], [
            'formNormalPrice.gt' => 'Harga normal harus lebih besar dari harga promo.',
        ]);

        $isPromo = filled($this->formNormalPrice);
        StorePrice::create([
            'product_id' => $this->productId,
            'store_id' => $this->formStoreId,
            'price' => (int) $this->formPrice,
            'normal_price' => $isPromo ? (int) $this->formNormalPrice : null,
            'is_promo' => $isPromo,
            'valid_until' => $this->formValidUntil ?: ($isPromo ? now()->addDays(7)->toDateString() : null),
            'source' => 'manual',
            'observed_at' => now(),
        ]);

        $this->reset('formPrice', 'formNormalPrice', 'formValidUntil');
        $this->dispatch('toast', message: 'Harga disimpan.');
    }

    /** Tambah toko baru; kalau URL diisi, harganya ikut diambil otomatis dari halaman itu. */
    public function addStore(): void
    {
        $this->newStoreName = trim($this->newStoreName);
        $this->newStoreUrl = trim($this->newStoreUrl);

        // Toko manual yang sudah ada (mis. Alfamart) boleh dipakai ulang untuk dipasangi URL.
        $existing = Store::where('name', $this->newStoreName)->first();
        $reusable = $existing && ! $existing->scraper_key;

        $this->validate([
            'newStoreName' => ['required', 'string', 'max:100', ...($reusable ? [] : [Rule::unique('stores', 'name')])],
            'newStoreType' => ['required', Rule::in(self::STORE_TYPES)],
            'newStoreUrl' => [$reusable ? 'required' : 'nullable', 'url:http,https', 'max:255'],
        ], [
            'newStoreName.unique' => 'Toko dengan nama ini sudah ada dan sudah punya sumber harga.',
            'newStoreUrl.required' => 'Toko ini sudah ada; isi URL untuk mulai mengambil harganya.',
            'newStoreUrl.url' => 'URL harus diawali http:// atau https://.',
        ]);

        $attributes = [
            'type' => $this->newStoreType,
            'url' => $this->newStoreUrl ?: null,
            'scraper_key' => $this->newStoreUrl ? ScraperRegistry::URL : null,
            'active' => true,
        ];
        $store = $reusable
            ? tap($existing)->update($attributes)
            : Store::create(['name' => $this->newStoreName] + $attributes);

        $this->reset('newStoreName', 'newStoreType', 'newStoreUrl', 'showStoreForm');

        if ($store->scraper_key) {
            $this->scrape($store->id);
        } else {
            $this->dispatch('toast', message: "Toko {$store->name} ditambahkan. Harganya diisi manual.");
        }
    }

    /** Lepas URL scraping dari toko yang ditambahkan lewat halaman ini (toko tetap ada, jadi manual). */
    public function removeStoreUrl(int $storeId): void
    {
        $store = Store::where('scraper_key', ScraperRegistry::URL)->findOrFail($storeId);
        $store->update(['scraper_key' => null, 'url' => null]);
        $this->dispatch('toast', message: "{$store->name} tidak lagi diambil otomatis.");
    }

    public function scrape(int $storeId): void
    {
        $store = Store::whereNotNull('scraper_key')->findOrFail($storeId);
        // Bisa makan waktu ~1 menit; dijalankan setelah respons dikirim.
        dispatch(fn () => app(PromoImporter::class)->run($store))->afterResponse();
        $this->dispatch('toast', message: "Mengambil data {$store->name}… muat ulang halaman dalam 1–2 menit.");
    }

    public function scrapeAll(): void
    {
        $ids = Store::where('active', true)->whereNotNull('scraper_key')->orderBy('name')->pluck('id');
        if ($ids->isEmpty()) {
            $this->dispatch('toast', message: 'Belum ada toko yang punya scraper.');

            return;
        }
        // Berurutan, satu per satu, supaya situs toko tidak dibanjiri sekaligus.
        dispatch(function () use ($ids) {
            $importer = app(PromoImporter::class);
            foreach (Store::whereIn('id', $ids)->orderBy('name')->get() as $store) {
                $importer->run($store);
            }
        })->afterResponse();
        $this->dispatch('toast', message: "Mengambil data {$ids->count()} toko… muat ulang halaman dalam beberapa menit.");
    }

    public function render(PriceService $prices, SavingsService $savings, PriceBank $bank)
    {
        $product = $this->productId ? Product::find($this->productId) : null;

        $scraperStores = Store::where('active', true)->whereNotNull('scraper_key')->orderBy('name')->get()
            ->map(function (Store $s) {
                $s->lastRun = ScrapeRun::where('store_id', $s->id)->latest('ran_at')->first();

                return $s;
            });

        return view('livewire.harga', [
            'bank' => mb_strlen(trim($this->bankQuery)) >= 2 ? $bank->search($this->bankQuery) : null,
            'products' => Product::orderBy('name')->get(['id', 'name', 'unit']),
            'stores' => Store::where('active', true)->orderBy('name')->get(),
            'product' => $product,
            'comparison' => $product ? $prices->currentPrices($product) : collect(),
            'reference' => $product ? $savings->referencePrice($product) : null,
            'scraperStores' => $scraperStores,
            'catalogStores' => Store::where('active', true)->whereNotNull('catalog_images')->get()
                ->filter(fn ($s) => ! empty($s->catalog_images)),
            'manualStoreNames' => Store::whereNull('scraper_key')->orderBy('name')->pluck('name'),
            'unmatched' => ProductAlias::whereNull('product_id')->where('ignored', false)->count(),
        ]);
    }
}
