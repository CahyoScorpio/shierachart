<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\ProductAlias;
use App\Models\Store;
use App\Models\StorePrice;
use App\Scrapers\HariHariScraper;
use App\Scrapers\IndogrosirScraper;
use App\Scrapers\ScraperRegistry;
use App\Scrapers\SuperindoScraper;
use App\Scrapers\TipTopScraper;
use App\Scrapers\UrlScraper;
use App\Services\PromoImporter;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ScraperTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function fixture(string $name): string
    {
        return file_get_contents(base_path("tests/Fixtures/{$name}"));
    }

    public function test_parses_klikindogrosir_products_and_promos(): void
    {
        $items = IndogrosirScraper::parseProducts($this->fixture('klikindogrosir_kategori.html'))->keyBy('name');

        $this->assertCount(5, $items);
        $palmia = $items['PALMIA MARGARINE SERBA GUNA PCK 200g'];
        $this->assertTrue($palmia->isPromo);
        $this->assertSame(5_700, $palmia->price);
        $this->assertSame(6_300, $palmia->normalPrice);

        // Harga promo negatif/aneh diabaikan → harga normal
        $blueBand = $items->first(fn ($i) => str_contains($i->name, '(35621)'));
        $this->assertFalse($blueBand->isPromo);
        $this->assertSame(17_900, $blueBand->price);
    }

    public function test_indogrosir_scrape_imports_and_matched_alias_records_price_per_unit(): void
    {
        $html = $this->fixture('klikindogrosir_kategori.html');
        Http::fake([
            'klikindogrosir.com/*' => function ($request) use ($html) {
                parse_str(parse_url($request->url(), PHP_URL_QUERY), $q);

                return Http::response(($q['page'] ?? 1) == 1 ? $html : '<html></html>');
            },
            'www.indogrosir.co.id/*' => Http::response('<a href="https://comprof-igr-prd.klikindogrosir.com/igr/SP/amb (1).jpg">1</a>'),
        ]);

        $store = Store::where('scraper_key', 'indogrosir')->first();
        $minyak = Product::where('name', 'Minyak goreng 2 L')->first();
        ProductAlias::create([
            'store_id' => $store->id, 'raw_name' => 'BIMOLI MINYAK GORENG BTL 620mL',
            'product_id' => $minyak->id, 'qty_factor' => 0.31,
        ]);

        $run = app(PromoImporter::class)->run($store);

        $this->assertSame('ok', $run->status);
        $this->assertSame(5, $run->items_found);
        $this->assertSame(1, $run->items_matched);
        $price = StorePrice::where('product_id', $minyak->id)->where('store_id', $store->id)->first();
        $this->assertSame((int) round(16_500 / 0.31), $price->price);
        $this->assertCount(1, $store->fresh()->catalog_images);
    }

    public function test_superindo_scrape_stores_catalog_images(): void
    {
        Http::fake(['www.superindo.co.id/*' => Http::response($this->fixture('superindo_katalog.html'))]);

        $store = Store::where('scraper_key', 'superindo')->first();
        $run = app(PromoImporter::class)->run($store);

        $this->assertSame('catalog_only', $run->status);
        $images = $store->fresh()->catalog_images;
        $this->assertContains('https://www.superindo.co.id/images/katalog/abcHEMAT_E_47_(1)_DKI.jpg', $images);
        $this->assertContains('https://www.superindo.co.id/images/promosi-khusus/SSRK_23-26_nov_1.jpg', $images);
        $this->assertNotContains('https://www.superindo.co.id/images/icon/SuperIndo_Favicon60x60.png', $images);
    }

    public function test_failed_scrape_is_recorded(): void
    {
        Http::fake(['*' => Http::response('down', 503)]);

        $run = app(PromoImporter::class)->run(Store::where('scraper_key', 'superindo')->first());

        $this->assertSame('failed', $run->status);
        $this->assertNotEmpty($run->error);
    }

    public function test_superindo_pages_are_known(): void
    {
        $this->assertNotEmpty(SuperindoScraper::PAGES);
    }

    public function test_url_scraper_reads_json_ld_products_and_promo(): void
    {
        $html = <<<'HTML'
            <html><head>
            <script type="application/ld+json">{"@context":"https://schema.org","@graph":[
              {"@type":"ItemList","itemListElement":[
                {"@type":"ListItem","item":{"@type":"Product","name":"Beras  Pandan 5kg","sku":"B5","offers":{"@type":"Offer","price":"72.500","priceValidUntil":"2026-12-07",
                  "priceSpecification":[{"@type":"UnitPriceSpecification","priceType":"https://schema.org/StrikethroughPrice","price":79900}]}}},
                {"@type":"ListItem","item":{"@type":"Product","name":"Gula 1kg","offers":[{"@type":"Offer","price":17900}]}}
              ]}]}</script>
            <script type="application/ld+json">{"@type":"Product","name":"Tanpa harga","offers":{"price":"0"}}</script>
            </head></html>
            HTML;

        $items = UrlScraper::parseJsonLd($html)->keyBy('name');

        $this->assertCount(2, $items);
        $beras = $items['Beras Pandan 5kg'];
        $this->assertTrue($beras->isPromo);
        $this->assertSame(72_500, $beras->price);
        $this->assertSame(79_900, $beras->normalPrice);
        $this->assertSame('2026-12-07', $beras->validUntil->toDateString());
        $this->assertSame('B5', $beras->externalId);
        $this->assertFalse($items['Gula 1kg']->isPromo);
        $this->assertSame(17_900, $items['Gula 1kg']->price);
    }

    public function test_url_store_scrapes_its_own_url(): void
    {
        Http::fake(['toko.example/*' => Http::response(
            '<script type="application/ld+json">{"@type":"Product","name":"Minyak 2L","offers":{"price":"34000"}}</script>'
        )]);
        $store = Store::create(['name' => 'Toko Baru', 'type' => 'grosir', 'scraper_key' => ScraperRegistry::URL, 'url' => 'https://toko.example/promo']);

        $run = app(PromoImporter::class)->run($store);

        $this->assertSame('ok', $run->status);
        $this->assertSame(1, $run->items_found);
        $this->assertDatabaseHas('product_aliases', ['store_id' => $store->id, 'raw_name' => 'Minyak 2L', 'last_price' => 34_000]);
        Http::assertSent(fn ($request) => $request->url() === 'https://toko.example/promo');
    }

    public function test_url_store_without_readable_prices_fails_clearly(): void
    {
        Http::fake(['*' => Http::response('<html><body>Harga dimuat lewat JS</body></html>')]);
        $store = Store::create(['name' => 'Toko JS', 'scraper_key' => ScraperRegistry::URL, 'url' => 'https://js.example/']);

        $run = app(PromoImporter::class)->run($store);

        $this->assertSame('failed', $run->status);
        $this->assertStringContainsString('manual', $run->error);
    }

    #[DataProvider('internalAddresses')]
    public function test_url_store_refuses_internal_addresses(string $ip): void
    {
        $this->fakeDns(['toko.example' => ['93.184.215.14', $ip]]);
        Http::fake();
        $store = Store::create(['name' => 'Toko Internal', 'scraper_key' => ScraperRegistry::URL, 'url' => 'http://toko.example/']);

        $run = app(PromoImporter::class)->run($store);

        $this->assertSame('failed', $run->status);
        $this->assertStringContainsString('jaringan internal', $run->error);
        Http::assertNothingSent();
    }

    public static function internalAddresses(): array
    {
        return [['127.0.0.1'], ['10.0.0.5'], ['172.16.0.1'], ['192.168.1.1'], ['169.254.169.254'], ['100.64.0.1'], ['0.0.0.0'], ['224.0.0.1']];
    }

    #[DataProvider('invalidUrls')]
    public function test_url_store_refuses_unsafe_url_forms(string $url): void
    {
        Http::fake();
        $store = Store::create(['name' => 'Toko Aneh', 'scraper_key' => ScraperRegistry::URL, 'url' => $url]);

        $this->assertSame('failed', app(PromoImporter::class)->run($store)->status);
        Http::assertNothingSent();
    }

    public static function invalidUrls(): array
    {
        return [['http://[::1]/'], ['http://localhost./'], ['http://user:pass@toko.example/'], ['file:///etc/passwd']];
    }

    public function test_url_store_checks_every_redirect(): void
    {
        $this->fakeDns(['internal.example' => ['192.168.1.1']]);
        Http::fake([
            'toko.example/lama' => Http::response('', 302, ['Location' => '/baru']),
            'toko.example/baru' => Http::response('', 302, ['Location' => 'http://internal.example/admin']),
            '*' => Http::response('rahasia'),
        ]);
        $store = Store::create(['name' => 'Toko Pindah', 'scraper_key' => ScraperRegistry::URL, 'url' => 'https://toko.example/lama']);

        $run = app(PromoImporter::class)->run($store);

        $this->assertStringContainsString('jaringan internal', $run->error);
        Http::assertSentCount(2);
        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'internal.example'));
    }

    public function test_url_store_follows_public_redirects_but_not_forever(): void
    {
        Http::fake([
            'toko.example/lama' => Http::response('', 301, ['Location' => 'https://www.toko.example/promo']),
            'www.toko.example/promo' => Http::response('<script type="application/ld+json">{"@type":"Product","name":"Gula 1kg","offers":{"price":"17000"}}</script>'),
            'putar.example/*' => Http::response('', 302, ['Location' => '/lagi']),
        ]);
        $ok = Store::create(['name' => 'Toko Pindah', 'scraper_key' => ScraperRegistry::URL, 'url' => 'https://toko.example/lama']);
        $loop = Store::create(['name' => 'Toko Putar', 'scraper_key' => ScraperRegistry::URL, 'url' => 'https://putar.example/a']);

        $this->assertSame('ok', app(PromoImporter::class)->run($ok)->status);
        $this->assertStringContainsString('pengalihan', app(PromoImporter::class)->run($loop)->error);
    }

    public function test_tiptop_variants_become_items_and_only_running_promos_count(): void
    {
        $this->travelTo('2026-12-05 10:00');

        $items = TipTopScraper::parseProducts(['data' => [[
            'name' => 'ULTRA MILK SUSU UHT  COKELAT',
            'info_product' => ['pricing_stock' => [
                ['name' => '1000ML', 'pricing_stock_outlet' => [['sku' => 'A', 'price' => 19_425, 'special_price' => 17_275, 'special_from_date' => '2026-12-01T00:00:00.000Z', 'special_to_date' => '2026-12-15T00:00:00.000Z', 'status' => 1]]],
                ['name' => '250ML', 'pricing_stock_outlet' => [['sku' => 'B', 'price' => 6_000, 'special_price' => 4_000, 'special_from_date' => '2021-01-01T00:00:00.000Z', 'special_to_date' => '2021-01-01T00:00:00.000Z', 'status' => 1]]],
                ['name' => '200ML', 'pricing_stock_outlet' => [['sku' => 'C', 'price' => 5_000, 'special_price' => 4_500, 'special_from_date' => '2026-12-10T00:00:00.000Z', 'special_to_date' => '2026-12-20T00:00:00.000Z', 'status' => 1]]],
                ['name' => '500ML', 'pricing_stock_outlet' => [['sku' => 'D', 'price' => 9_000, 'special_price' => null, 'status' => 0]]],
                ['name' => '125ML', 'pricing_stock_outlet' => [['sku' => 'E', 'price' => 0, 'special_price' => null, 'status' => 1]]],
            ]],
        ]]])->keyBy('externalId');

        $this->assertSame(['A', 'B', 'C'], $items->keys()->all());

        $promo = $items['A'];
        $this->assertSame('ULTRA MILK SUSU UHT COKELAT 1000ML', $promo->name);
        $this->assertTrue($promo->isPromo);
        $this->assertSame(17_275, $promo->price);
        $this->assertSame(19_425, $promo->normalPrice);
        $this->assertSame('2026-12-15', $promo->validUntil->toDateString());

        foreach (['B' => 6_000, 'C' => 5_000] as $sku => $normal) {
            $this->assertFalse($items[$sku]->isPromo, "Promo {$sku} tidak sedang berlaku");
            $this->assertSame($normal, $items[$sku]->price);
        }
    }

    public function test_tiptop_scrape_searches_tracked_products_without_sizes_at_configured_outlet(): void
    {
        Http::preventStrayRequests();
        Http::fake(['shop.tiptop.co.id/api/proxy/product*' => Http::response(['data' => [[
            'name' => 'TROPICAL MINYAK GORENG SAWIT BOTOL',
            'info_product' => ['pricing_stock' => [['name' => '2000ML', 'pricing_stock_outlet' => [['sku' => '00365260103', 'price' => 45_725, 'status' => 1]]]]],
        ]]])]);
        config(['belanja.tiptop.outlet_id' => 'outlet-test', 'belanja.tiptop.keywords' => ['Minyak goreng 2 L', 'Beras 5 kg']]);

        $run = app(PromoImporter::class)->run(Store::where('scraper_key', 'tiptop')->sole());

        $this->assertSame('ok', $run->status);
        $this->assertSame(1, $run->items_found);
        Http::assertSent(fn (Request $r) => $r['name'] === 'minyak goreng' && $r['outletId'] === 'outlet-test');
        Http::assertSent(fn (Request $r) => $r['name'] === 'beras');
        Http::assertSentCount(2);
    }

    public function test_tiptop_without_outlet_id_fails_clearly(): void
    {
        Http::preventStrayRequests();
        config(['belanja.tiptop.outlet_id' => '', 'belanja.tiptop.keywords' => ['Beras 5 kg']]);

        $run = app(PromoImporter::class)->run(Store::where('scraper_key', 'tiptop')->sole());

        $this->assertSame('failed', $run->status);
        $this->assertStringContainsString('TIPTOP_OUTLET_ID', $run->error);
    }

    public function test_hari_hari_keeps_only_running_promos_with_a_price(): void
    {
        $this->travelTo('2026-12-13 20:00');

        $items = HariHariScraper::parseProducts($this->fixture('hemat_hari_hari.html'))->keyBy('externalId');

        $this->assertSame(['1150753', '1150551', '1150592'], $items->keys()->map(fn ($id) => (string) $id)->all());
        $this->assertSame(
            ['Perfetto Keju Mozzarella 120 gr', 'HAPPY EGG Telur Ayam Negeri 10 pcs', 'Usus Sapi 100 gr'],
            $items->pluck('name')->all(),
        );
        $keju = $items['1150753'];
        $this->assertSame(18_465, $keju->price);
        $this->assertSame(24_770, $keju->normalPrice);
        $this->assertSame('2026-12-13', $keju->validUntil->toDateString());
        $this->assertNull($items['1150551']->normalPrice);

        $this->travelTo('2026-12-14 08:00');
        $this->assertCount(0, HariHariScraper::parseProducts($this->fixture('hemat_hari_hari.html')));
    }

    public function test_hari_hari_scrape_reads_category_pages_until_expired_and_survives_missing_catalog(): void
    {
        $this->travelTo('2026-12-11 10:00');
        Sleep::fake();
        Http::preventStrayRequests();
        $listing = $this->fixture('hemat_hari_hari.html');
        $next = '<div class="hpagination"><a class="next" href="?page=2">2</a></div>';
        $firstPage = '<div class="item bg-hari-hari" data-promo-id="2000001"><div class="title"><div class="brand">Roma 149 gr</div> Sari Gandum 149 gr</div><div class="desc">Harga Promo Rp6.600, Harga Normal Rp7.950</div><div class="expired">Sampai 13 Des 2026</div></div>'.$next;
        Http::fake([
            'www.hemat.id/katalog-hari-hari/' => Http::response($listing),
            'www.hemat.id/katalog-hari-hari/makanan-segar/' => Http::response($firstPage),
            'www.hemat.id/katalog-hari-hari/makanan-segar/?page=2' => Http::response($listing.$next),
            'katalogpromosi.com/promo-jsm-hari-hari-swalayan/' => Http::response(
                '<a href="https://katalogpromosi.com/wp-content/uploads/2026/12/promo-jsm-hari-hari-swalayan-halaman-01.jpg">1</a>'
                .'<img src="https://katalogpromosi.com/wp-content/uploads/2026/12/promo-hari-hari-opening-80x60.jpg">'
                .'<img src="https://katalogpromosi.com/wp-content/uploads/2026/12/promo-indomaret.jpg">'),
            'katalogpromosi.com/*' => Http::response('', 404),
        ]);
        $store = Store::where('scraper_key', 'harihari')->sole();

        $run = app(PromoImporter::class)->run($store);

        $this->assertSame('ok', $run->status, (string) $run->error);
        $this->assertSame(4, $run->items_found);
        $this->assertSame(
            ['https://katalogpromosi.com/wp-content/uploads/2026/12/promo-jsm-hari-hari-swalayan-halaman-01.jpg'],
            $store->fresh()->catalog_images,
        );
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'page=3'));
    }

    public function test_hari_hari_fails_clearly_when_page_layout_changes(): void
    {
        Http::fake(['www.hemat.id/*' => Http::response('<html></html>')]);

        $run = app(PromoImporter::class)->run(Store::where('scraper_key', 'harihari')->sole());

        $this->assertSame('failed', $run->status);
        $this->assertStringContainsString('hemat.id', $run->error);
    }

    public function test_due_scrape_only_refreshes_stale_stores_and_waits_before_retrying_failures(): void
    {
        $this->travelTo('2026-12-06 09:00');
        Sleep::fake();
        Http::preventStrayRequests();
        Http::fake(['www.superindo.co.id/*' => Http::response($this->fixture('superindo_katalog.html'))]);
        Store::whereNotIn('scraper_key', ['superindo', 'indogrosir'])->update(['active' => false]);
        $superindo = Store::where('scraper_key', 'superindo')->sole();
        $indogrosir = Store::where('scraper_key', 'indogrosir')->sole();
        $indogrosir->scrapeRuns()->create(['status' => 'ok', 'ran_at' => now()->subHours(3)]);
        $superindo->scrapeRuns()->create(['status' => 'ok', 'ran_at' => now()->subDays(2)]);

        $this->artisan('promo:scrape --due')->assertSuccessful();

        $this->assertSame(2, $superindo->scrapeRuns()->count(), 'Data 2 hari lalu diambil lagi');
        $this->assertSame(1, $indogrosir->scrapeRuns()->count(), 'Data 3 jam lalu dilewati');

        // Gagal → tidak dicoba lagi sebelum jeda retry lewat.
        Http::fake(['www.superindo.co.id/*' => Http::response('down', 503)]);
        $superindo->scrapeRuns()->create(['status' => 'failed', 'error' => 'down', 'ran_at' => now()->addHours(21)]);
        $indogrosir->scrapeRuns()->create(['status' => 'ok', 'ran_at' => now()->addHours(21)]);
        $this->travel(21)->hours();
        $this->travel(30)->minutes();
        $this->artisan('promo:scrape --due')->assertSuccessful();
        $this->assertSame(3, $superindo->scrapeRuns()->count());

        $this->travel(2)->hours();
        $this->artisan('promo:scrape --due');
        $this->assertSame(4, $superindo->scrapeRuns()->count());
    }
}
