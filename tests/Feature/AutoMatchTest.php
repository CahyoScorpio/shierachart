<?php

namespace Tests\Feature;

use App\Livewire\Cocokkan;
use App\Models\Product;
use App\Models\ProductAlias;
use App\Models\Store;
use App\Models\StorePrice;
use App\Scrapers\ScrapedItem;
use App\Scrapers\ScrapeResult;
use App\Services\PriceService;
use App\Services\ProductMatcher;
use App\Services\PromoImporter;
use App\Services\ShoppingListPlanner;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AutoMatchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function match(string $raw): ?array
    {
        $hit = app(ProductMatcher::class)->autoMatch($raw);

        return $hit ? [$hit[0]->name, $hit[1]] : null;
    }

    public function test_matches_clear_names_and_converts_pack_size(): void
    {
        $this->assertSame(['Beras 5 kg', 1.0], $this->match('Indomaret Beras Ramos Super 5Kg'));
        $this->assertSame(['Minyak goreng 2 L', 0.5], $this->match('SANIA MINYAK GORENG REFILL PCH 1000mL'));
        $this->assertSame(['Bawang merah', 0.25], $this->match('Bawang Merah Brebes Pack 250gr'));
        $this->assertSame(['Telur', 1.0], $this->match('Telur Ayam Negeri 1kg'));
    }

    public function test_refuses_ambiguous_or_processed_items(): void
    {
        $this->assertNull($this->match('AYAM 2 TELOR MIE TELOR PCK 200g'));        // mie, bukan ayam/telur
        $this->assertNull($this->match('3 AYAM MI TELUR KUNING MI PIPIH 200GR'));   // ejaan "mi" juga mie
        $this->assertNull($this->match('NGLARAS ROSO TELUR GABUS CONSESSION 250GR')); // snack telur gabus
        $this->assertNull($this->match('CP Ceker Ayam Beku 1kg'));                 // bagian lain
        $this->assertNull($this->match('Bawang Putih Fresh 250 Gram - 500 Gram - 1 Kg')); // banyak ukuran
        $this->assertNull($this->match('5 PCS Tulip Tepung Terigu 1kg'));           // paket isi banyak
        $this->assertNull($this->match('Sabun Mandi Lifebuoy'));                    // tanpa ukuran
        $this->assertNull($this->match('Beras Pandan Wangi 500g'));                 // kemasan terlalu kecil
    }

    public function test_import_auto_matches_and_keeps_user_decisions(): void
    {
        $store = Store::where('name', 'Indomaret')->sole();
        ProductAlias::create(['store_id' => $store->id, 'raw_name' => 'Gula Pasir Premium 1kg', 'ignored' => true]);

        app(PromoImporter::class)->import($store, new ScrapeResult(collect([
            new ScrapedItem('Indomaret Beras Pulen 5Kg', 74_500),
            new ScrapedItem('Gula Pasir Premium 1kg', 17_000),
        ])));

        $beras = ProductAlias::where('raw_name', 'Indomaret Beras Pulen 5Kg')->sole();
        $this->assertTrue($beras->auto_matched);
        $this->assertSame('Beras 5 kg', $beras->product->name);
        $this->assertDatabaseHas('store_prices', ['store_id' => $store->id, 'product_id' => $beras->product_id, 'price' => 74_500]);
        $this->assertNull(ProductAlias::where('raw_name', 'Gula Pasir Premium 1kg')->sole()->product_id); // tetap diabaikan
    }

    public function test_comparison_takes_cheapest_brand_per_store(): void
    {
        $store = Store::where('name', 'Indomaret')->sole();
        $beras = Product::where('name', 'Beras 5 kg')->sole();
        foreach ([[80_000, now()], [74_500, now()->subMinute()], [60_000, now()->subDays(3)]] as [$price, $at]) {
            StorePrice::create(['product_id' => $beras->id, 'store_id' => $store->id, 'price' => $price, 'is_promo' => false, 'source' => 'scraper', 'observed_at' => $at]);
        }

        $row = app(PriceService::class)->currentPrices($beras)->firstWhere('store_id', $store->id);

        $this->assertSame(74_500, $row['price']); // termurah hari ini; harga lama 3 hari lalu tidak dipakai
    }

    public function test_suspiciously_cheap_price_is_not_auto_matched(): void
    {
        $store = Store::where('name', 'Indomaret')->sole();
        app(PromoImporter::class)->import($store, new ScrapeResult(collect([
            new ScrapedItem('Mila Tepung Terigu 1kg', 400),          // data rusak, datang duluan
            new ScrapedItem('Segitiga Biru Tepung Terigu 1kg', 12_000),
            new ScrapedItem('Lencana Merah Tepung Terigu 1kg', 10_500),
            new ScrapedItem('Kunci Biru Tepung Terigu 1kg', 11_000),
        ])));

        $this->assertNull(ProductAlias::where('raw_name', 'Mila Tepung Terigu 1kg')->sole()->product_id);
        $terigu = Product::where('name', 'Tepung terigu 1 kg')->sole();
        $this->assertSame(10_500, app(PriceService::class)->best($terigu)['price']);
    }

    public function test_rescrape_updates_the_stored_price_instead_of_adding_one(): void
    {
        $store = Store::where('name', 'Indomaret')->sole();
        $importer = app(PromoImporter::class);
        $importer->import($store, new ScrapeResult(collect([
            new ScrapedItem('Sreeya Beras Wangi 5Kg', 60_000, normalPrice: 68_000, isPromo: true, validUntil: now()->addDays(3)),
        ])));
        $manual = StorePrice::create([
            'product_id' => Product::where('name', 'Beras 5 kg')->sole()->id, 'store_id' => $store->id,
            'price' => 70_000, 'source' => 'manual', 'observed_at' => now(),
        ]);

        $importer->import($store, new ScrapeResult(collect([new ScrapedItem('Sreeya Beras Wangi 5Kg', 66_000)])));

        $scraped = StorePrice::where('store_id', $store->id)->where('source', 'scraper')->sole();
        $this->assertSame(66_000, $scraped->price);
        $this->assertFalse($scraped->is_promo);
        $this->assertNull($scraped->normal_price);
        $this->assertNull($scraped->valid_until);
        $this->assertModelExists($manual);
    }

    public function test_unmatching_removes_prices_recorded_from_that_match(): void
    {
        $store = Store::where('name', 'Indomaret')->sole();
        app(PromoImporter::class)->import($store, new ScrapeResult(collect([new ScrapedItem('Sreeya Beras Wangi 5Kg', 60_000)])));
        $alias = ProductAlias::where('raw_name', 'Sreeya Beras Wangi 5Kg')->sole();
        $this->assertDatabaseHas('store_prices', ['store_id' => $store->id, 'price' => 60_000]);

        Livewire::test(Cocokkan::class)->call('unmatch', $alias->id);

        $this->assertDatabaseMissing('store_prices', ['store_id' => $store->id, 'price' => 60_000]);
        $this->assertNull($alias->fresh()->product_id);
    }

    public function test_unmatched_product_is_not_auto_matched_again(): void
    {
        $store = Store::where('name', 'Indomaret')->sole();
        $scrape = fn () => app(PromoImporter::class)->import($store, new ScrapeResult(collect([new ScrapedItem('Sreeya Beras Wangi 5Kg', 60_000)])));
        $scrape();
        $alias = ProductAlias::where('raw_name', 'Sreeya Beras Wangi 5Kg')->sole();
        $beras = $alias->product_id;
        Livewire::test(Cocokkan::class)->call('unmatch', $alias->id);

        $scrape();
        app(PromoImporter::class)->autoMatchPending();

        $this->assertNull($alias->fresh()->product_id);
        $this->assertDatabaseMissing('store_prices', ['store_id' => $store->id, 'price' => 60_000]);

        // Pengguna tetap boleh memasangkannya lagi sendiri.
        Livewire::test(Cocokkan::class)
            ->set("choice.{$alias->id}", ['product_id' => $beras, 'qty_factor' => 1])
            ->call('match', $alias->id);
        $scrape();
        $this->assertSame($beras, $alias->fresh()->product_id);
    }

    public function test_shopping_plan_picks_the_cheaper_marketplace_and_shows_the_listing(): void
    {
        app(PromoImporter::class)->import(Store::where('name', 'Tokopedia')->sole(), new ScrapeResult(collect([
            new ScrapedItem('Beras Pulen 5Kg', 69_000),
        ])));
        app(PromoImporter::class)->import(Store::where('name', 'Shopee')->sole(), new ScrapeResult(collect([
            new ScrapedItem('Beras Ramos Super 5Kg', 72_000),
        ])));

        $beras = Product::where('name', 'Beras 5 kg')->sole();
        $plan = app(ShoppingListPlanner::class)->plan([['product_id' => $beras->id, 'qty' => 1]]);

        $line = $plan['groups']->sole()['items']->sole();
        $this->assertSame('Tokopedia', $plan['groups']->sole()['store']->name);
        $this->assertSame(69_000, $line['unit_price']);
        $this->assertSame('Beras Pulen 5Kg', $line['offer_name']);
    }
}
