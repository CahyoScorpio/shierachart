<?php

namespace Tests\Feature;

use App\Livewire\Harga;
use App\Models\Product;
use App\Models\ProductAlias;
use App\Models\Store;
use App\Services\PriceBank;
use App\Services\PurchaseRecorder;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Livewire\Livewire;
use Tests\TestCase;

class PriceBankTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function offer(string $store, string $name, int $price, array $extra = []): ProductAlias
    {
        return ProductAlias::create([
            'store_id' => Store::where('name', $store)->sole()->id,
            'raw_name' => $name,
            'last_price' => $price,
        ] + $extra);
    }

    public function test_recommends_store_with_cheapest_price_per_litre_across_pack_sizes(): void
    {
        $this->offer('Tip Top', 'SUNCO MINYAK GORENG 2000ML', 40_000);
        $this->offer('Indogrosir', 'BIMOLI MINYAK GORENG 1L', 19_000);
        $this->offer('Superindo', 'FILMA MINYAK GORENG 5L', 110_000);
        $this->offer('Superindo', 'MIE GORENG SEDAP', 3_000);

        $result = app(PriceBank::class)->search('minyak goreng');

        $this->assertSame('unit', $result['basis']);
        $this->assertSame('L', $result['unit_label']);
        $this->assertSame(['Indogrosir', 'Tip Top', 'Superindo'], $result['stores']->pluck('store.name')->all());
        $this->assertSame(19_000, $result['stores'][0]['offers'][0]['unit_price']);
    }

    public function test_size_in_query_compares_only_that_pack_size(): void
    {
        $this->offer('Tip Top', 'SUNCO MINYAK GORENG 2000ML', 40_000);
        $this->offer('Indogrosir', 'BIMOLI MINYAK GORENG 1L', 19_000);
        $this->offer('Superindo', 'FILMA MINYAK GORENG 2 LTR', 41_000);

        $result = app(PriceBank::class)->search('Minyak goreng 2 L');

        $this->assertSame('price', $result['basis']);
        $this->assertSame(['Tip Top', 'Superindo'], $result['stores']->pluck('store.name')->all());
    }

    public function test_expired_promo_uses_normal_price_and_ignored_or_stale_offers_are_left_out(): void
    {
        $this->travelTo('2026-12-05 10:00');
        $this->offer('Tip Top', 'GULAKU GULA PASIR 1KG', 15_000, ['last_normal_price' => 19_000, 'last_valid_until' => '2026-12-04']);
        $this->offer('Indogrosir', 'GULA PASIR ROSE BRAND 1KG', 1_000, ['ignored' => true]);
        $this->offer('Superindo', 'GULA PASIR LOKAL 1KG', 2_000)->forceFill(['updated_at' => now()->subDays(90)])->saveQuietly();

        $result = app(PriceBank::class)->search('gula pasir');

        $offer = $result['stores']->sole()['offers']->sole();
        $this->assertSame(19_000, $offer['price']);
        $this->assertFalse($offer['is_promo']);
    }

    public function test_prices_paid_on_receipts_are_compared_with_scraped_prices(): void
    {
        $this->offer('Tip Top', 'TELUR AYAM NEGERI 1KG', 26_700);
        app(PurchaseRecorder::class)->record(Store::where('name', 'Superindo')->sole()->id, now()->toDateString(), [
            ['product_id' => Product::where('name', 'Telur')->sole()->id, 'qty' => 1.3, 'unit_price' => 24_200],
        ]);

        $result = app(PriceBank::class)->search('telur ayam negeri');

        $this->assertSame(['Superindo', 'Tip Top'], $result['stores']->pluck('store.name')->all());
        $best = $result['stores'][0]['offers'][0];
        $this->assertSame('Telur (struk belanja)', $best['name']);
        $this->assertSame(24_200, $best['unit_price']);
    }

    public function test_processed_variants_and_implausibly_cheap_listings_are_not_recommended(): void
    {
        $this->offer('Tip Top', 'GAGA MI TELUR A1 KUNING 180GR', 3_850);
        $this->offer('Tip Top', 'TELUR AYAM NEGERI 1KG', 26_700);
        $this->offer('Indogrosir', 'TELUR AYAM NEGERI 1KG', 25_900);
        $this->offer('Superindo', 'TELUR AYAM NEGERI 1KG', 27_500);
        $this->offer('Shopee', 'Telur Ayam Negeri Curah 1 Kg', 9_000);
        $this->offer('Superindo', 'TELUR ASIN MATANG 3BTR', 16_900);

        $telur = app(PriceBank::class)->search('telur');
        $this->assertSame(['Indogrosir', 'Tip Top', 'Superindo'], $telur['stores']->pluck('store.name')->all());
        $this->assertSame(['TELUR AYAM NEGERI 1KG'], $telur['stores']->pluck('offers')->flatten(1)->pluck('name')->unique()->values()->all());

        $asin = app(PriceBank::class)->search('telur asin');
        $this->assertSame('TELUR ASIN MATANG 3BTR', $asin['stores']->sole()['offers']->sole()['name']);
    }

    public function test_matches_whole_words_and_treats_flavours_as_the_same_item(): void
    {
        $this->offer('Superindo', 'SUN KARA SANTAN 65ML', 4_990);
        $this->offer('Indogrosir', 'JERUK BABY SANTANG BAZAAR WHL', 33_900);
        $this->offer('Tip Top', 'ULTRA MILK SUSU LIQUID UHT RASA COKELAT 1000ML', 17_275);
        $this->offer('Tip Top', 'INDOMIE MI INSTAN RASA AYAM BAWANG 69GR', 3_100);
        $this->offer('Superindo', 'AYAM BROILER 1KG', 41_900);

        $this->assertSame(['Superindo'], app(PriceBank::class)->search('santan')['stores']->pluck('store.name')->all());
        $this->assertSame(17_275, app(PriceBank::class)->search('susu uht')['stores']->sole()['offers']->sole()['price']);
        $this->assertSame(['AYAM BROILER 1KG'], app(PriceBank::class)->search('ayam')['stores']->pluck('offers')->flatten(1)->pluck('name')->all());
    }

    public function test_user_matched_pack_is_compared_per_kg(): void
    {
        $this->offer('Tip Top', 'TELUR AYAM NEGERI 16BTR', 26_700, [
            'product_id' => Product::where('name', 'Telur')->sole()->id, 'qty_factor' => 1,
        ]);
        $this->offer('Superindo', 'TELUR AYAM NEGERI 10S PCK', 28_900, [
            'product_id' => Product::where('name', 'Telur')->sole()->id, 'qty_factor' => 0.6,
        ]);

        $result = app(PriceBank::class)->search('telur ayam negeri');

        $this->assertSame(['Tip Top', 'Superindo'], $result['stores']->pluck('store.name')->all());
        $this->assertSame(26_700, $result['stores'][0]['offers'][0]['unit_price']);
        $this->assertSame(48_167, $result['stores'][1]['offers'][0]['unit_price']);
    }

    public function test_harga_search_checks_tiptop_live_once_and_recommends_where_to_buy(): void
    {
        Http::preventStrayRequests();
        config(['belanja.tiptop.outlet_id' => 'outlet-test']);
        Http::fake(['shop.tiptop.co.id/api/proxy/product*' => Http::response(['data' => [[
            'name' => 'BANGO KECAP MANIS POUCH',
            'info_product' => ['pricing_stock' => [['name' => '550ML', 'pricing_stock_outlet' => [['sku' => 'K1', 'price' => 24_500, 'status' => 1]]]]],
        ]]])]);

        Livewire::test(Harga::class)
            ->set('bankQuery', 'kecap manis')
            ->assertSee('Belum ada harga untuk')
            ->call('searchBank')
            ->assertSee('Beli di Tip Top')
            ->assertSee('BANGO KECAP MANIS POUCH 550ML')
            ->call('searchBank');

        Http::assertSentCount(1);
    }

    public function test_harga_search_still_works_when_tiptop_is_down(): void
    {
        Http::preventStrayRequests();
        Sleep::fake();
        config(['belanja.tiptop.outlet_id' => 'outlet-test']);
        Http::fake(['shop.tiptop.co.id/api/proxy/product*' => Http::response('down', 503)]);
        $this->offer('Indogrosir', 'ABC KECAP MANIS 520ML', 21_000);

        Livewire::test(Harga::class)
            ->set('bankQuery', 'kecap manis')
            ->call('searchBank')
            ->assertDispatched('toast')
            ->assertSee('Beli di Indogrosir');
    }
}
