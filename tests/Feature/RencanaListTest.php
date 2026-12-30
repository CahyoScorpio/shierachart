<?php

namespace Tests\Feature;

use App\Livewire\Rencana;
use App\Models\Product;
use App\Models\ShoppingListItem;
use App\Models\Store;
use App\Models\StorePrice;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class RencanaListTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function price(string $store, string $product, int $price): void
    {
        StorePrice::create([
            'product_id' => Product::where('name', $product)->sole()->id,
            'store_id' => Store::where('name', $store)->sole()->id,
            'price' => $price,
            'source' => 'manual',
            'observed_at' => now(),
        ]);
    }

    public function test_list_is_saved_and_comes_back_on_the_next_visit(): void
    {
        $superindo = Store::where('name', 'Superindo')->sole();

        Livewire::test(Rencana::class)
            ->set('newName', 'Beras 5 kg')->call('addByName')
            ->set('newName', 'Telur')->set('newQty', 1.5)->call('addByName')
            ->set('items.1.store_id', (string) $superindo->id)
            ->call('bump', 0, 1);

        Livewire::test(Rencana::class)
            ->assertSet('items', [
                ['product_id' => Product::where('name', 'Beras 5 kg')->sole()->id, 'qty' => 2, 'store_id' => ''],
                ['product_id' => Product::where('name', 'Telur')->sole()->id, 'qty' => 1.5, 'store_id' => $superindo->id],
            ])
            ->call('removeItem', 0);

        $this->assertSame(['Telur'], ShoppingListItem::with('product')->get()->pluck('product.name')->all());
    }

    public function test_chosen_store_is_kept_even_when_another_store_is_cheaper(): void
    {
        $this->price('Tip Top', 'Telur', 26_700);
        $this->price('Superindo', 'Telur', 24_200);
        Store::where('name', 'Tip Top')->update(['trip_cost' => 10_000]);
        $tipTop = Store::where('name', 'Tip Top')->sole();
        ShoppingListItem::create(['product_id' => Product::where('name', 'Telur')->sole()->id, 'qty' => 1, 'store_id' => $tipTop->id]);
        // Superindo tetap dikunjungi untuk beras, jadi tanpa pilihan pengguna telur akan dipindah ke sana.
        $this->price('Superindo', 'Beras 5 kg', 74_000);
        ShoppingListItem::create(['product_id' => Product::where('name', 'Beras 5 kg')->sole()->id, 'qty' => 1]);

        Livewire::test(Rencana::class)
            ->assertSee('pilihanmu')
            ->assertSee('Di Superindo lebih murah')
            ->assertViewHas('plan', fn (array $plan) => $plan['groups']
                ->first(fn ($g) => $g['items']->contains(fn ($l) => $l['product']->name === 'Telur'))['store']->is($tipTop));
    }

    public function test_automatic_items_still_go_to_the_cheapest_store(): void
    {
        $this->price('Tip Top', 'Telur', 26_700);
        $this->price('Superindo', 'Telur', 24_200);
        ShoppingListItem::create(['product_id' => Product::where('name', 'Telur')->sole()->id, 'qty' => 1]);

        Livewire::test(Rencana::class)
            ->assertViewHas('plan', fn (array $plan) => $plan['groups']->sole()['store']->name === 'Superindo');
    }

    public function test_warns_when_a_promo_ends_before_the_planned_month(): void
    {
        $this->travelTo('2026-12-05');
        StorePrice::create([
            'product_id' => Product::where('name', 'Minyak goreng 2 L')->sole()->id,
            'store_id' => Store::where('name', 'Superindo')->sole()->id,
            'price' => 36_900, 'normal_price' => 42_950, 'is_promo' => true,
            'valid_until' => '2026-12-06', 'source' => 'manual', 'observed_at' => now(),
        ]);
        ShoppingListItem::create(['product_id' => Product::where('name', 'Minyak goreng 2 L')->sole()->id, 'qty' => 1]);

        Livewire::test(Rencana::class)
            ->assertSee('promo s/d 6 Des')
            ->assertSee('Promonya habis 6 Des')
            ->assertSee('Rp 42.950');
    }
}
