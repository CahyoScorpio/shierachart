<?php

namespace Tests\Feature;

use App\Livewire\CatatBelanja;
use App\Livewire\Harga;
use App\Livewire\Rencana;
use App\Livewire\Stok;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\StockEvent;
use App\Models\Store;
use App\Scrapers\ScraperRegistry;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Queue\CallQueuedClosure;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class PagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_pages_render_with_demo_data(): void
    {
        $this->seed(DemoSeeder::class);

        foreach (['/', '/belanja', '/daftar', '/stok', '/harga', '/harga/cocokkan', '/hemat', '/rencana', '/pengaturan', '/pemasukan', '/tips'] as $url) {
            $this->get($url)->assertOk();
        }
        $this->get('/harga')->assertSee('Grosir Lokal');
    }

    public function test_record_purchase_through_form(): void
    {
        $this->seed(DatabaseSeeder::class);
        $store = Store::first();
        $product = Product::first();

        Livewire::test(CatatBelanja::class)
            ->set('storeId', $store->id)
            ->set('items.0.product_id', $product->id)
            ->set('items.0.qty', 2)
            ->set('items.0.unit_price', 15_000)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(30_000, Purchase::first()->total);
    }

    public function test_purchase_form_rejects_missing_price(): void
    {
        $this->seed(DatabaseSeeder::class);

        Livewire::test(CatatBelanja::class)
            ->set('items.0.product_id', Product::first()->id)
            ->set('items.0.unit_price', '')
            ->call('save')
            ->assertHasErrors('items.0.unit_price');
    }

    public function test_mark_out_button(): void
    {
        $this->seed(DatabaseSeeder::class);
        $product = Product::first();

        Livewire::test(Stok::class)->call('markOut', $product->id);

        $this->assertSame(1, StockEvent::where('product_id', $product->id)->count());
    }

    public function test_plan_adds_typed_item_and_recommends_store(): void
    {
        $this->seed(DemoSeeder::class);
        $product = Product::where('name', 'Beras 5 kg')->first() ?? Product::first();

        Livewire::test(Rencana::class)
            ->set('newName', $product->name)
            ->set('newQty', 1)
            ->call('addByName')
            ->assertHasNoErrors()
            ->assertCount('items', 1);
    }

    public function test_plan_rejects_unknown_item_name(): void
    {
        $this->seed(DatabaseSeeder::class);

        Livewire::test(Rencana::class)
            ->set('newName', 'Barang Yang Tidak Ada 123')
            ->call('addByName')
            ->assertHasErrors('newName')
            ->assertCount('items', 0);
    }

    public function test_scrape_all_button_queues_every_scraper_store(): void
    {
        $this->seed(DemoSeeder::class);
        $count = Store::where('active', true)->whereNotNull('scraper_key')->count();
        Bus::fake(); // jangan sampai tes menyentuh situs toko sungguhan

        Livewire::test(Harga::class)
            ->assertSee('Ambil semua')
            ->call('scrapeAll')
            ->assertDispatched('toast', message: "Mengambil data {$count} toko… muat ulang halaman dalam beberapa menit.");

        Bus::assertDispatchedAfterResponse(CallQueuedClosure::class);
    }

    public function test_add_store_with_scrape_url_from_price_page(): void
    {
        $this->seed(DemoSeeder::class);
        Http::fake(['*' => Http::response('<html></html>')]);

        Livewire::test(Harga::class)
            ->set('showStoreForm', true)
            ->assertSee('URL halaman harga')
            ->set('newStoreName', 'Toko Sembako Jaya')
            ->set('newStoreType', 'grosir')
            ->set('newStoreUrl', 'https://sembakojaya.example/promo')
            ->call('addStore')
            ->assertHasNoErrors()
            ->assertSet('showStoreForm', false)
            ->assertSee('Toko Sembako Jaya');

        $this->assertDatabaseHas('stores', [
            'name' => 'Toko Sembako Jaya', 'type' => 'grosir',
            'scraper_key' => ScraperRegistry::URL, 'url' => 'https://sembakojaya.example/promo',
        ]);
    }

    public function test_add_url_to_existing_manual_store_and_reject_bad_input(): void
    {
        $this->seed(DemoSeeder::class);
        Http::fake(['*' => Http::response('<html></html>')]);

        Livewire::test(Harga::class)
            ->set('newStoreName', 'Superindo')->call('addStore')->assertHasErrors('newStoreName')
            ->set('newStoreName', 'Alfamart')->set('newStoreUrl', '')->call('addStore')->assertHasErrors('newStoreUrl')
            ->set('newStoreUrl', 'ftp://alfa.example')->call('addStore')->assertHasErrors('newStoreUrl')
            ->set('newStoreUrl', 'https://alfagift.example/promo')->call('addStore')->assertHasNoErrors();

        $alfamart = Store::where('name', 'Alfamart')->sole();
        $this->assertSame(ScraperRegistry::URL, $alfamart->scraper_key);

        Livewire::test(Harga::class)->call('removeStoreUrl', $alfamart->id);
        $this->assertNull($alfamart->fresh()->scraper_key);
    }
}
