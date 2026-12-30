<?php

namespace Database\Seeders;

use App\Models\Product;
use App\Models\StockEvent;
use App\Models\Store;
use App\Models\StorePrice;
use App\Services\PurchaseRecorder;
use Illuminate\Database\Seeder;

/**
 * Data contoh 3 bulan untuk mencoba aplikasi: php artisan db:seed --class=DemoSeeder
 * Semua angka karangan. Jangan dijalankan di data asli.
 */
class DemoSeeder extends Seeder
{
    public function run(PurchaseRecorder $recorder): void
    {
        $this->call(DatabaseSeeder::class);

        $store = fn (string $name) => Store::where('name', $name)->value('id');
        Store::where('name', 'Superindo')->update(['trip_cost' => 10_000]);
        Store::where('name', 'Indogrosir')->update(['trip_cost' => 20_000]);
        Store::where('name', 'Grosir Lokal')->update(['trip_cost' => 5_000]);

        // [produk, toko, tiap N hari, jumlah, harga per unit]
        $habits = [
            ['Beras 5 kg', 'Superindo', 15, 1, 75_000],
            ['Minyak goreng 2 L', 'Superindo', 20, 1, 38_000],
            ['Gula pasir 1 kg', 'Superindo', 20, 1, 18_000],
            ['Telur', 'Pasar', 7, 1, 29_000],
            ['Susu UHT 1 L', 'Superindo', 7, 4, 19_500],
            ['Ayam', 'Pasar', 7, 1, 38_000],
            ['Sayur mayur', 'Pasar', 4, 3, 5_000],
            ['Bawang merah', 'Pasar', 14, 0.5, 40_000],
            ['Air galon', 'Indomaret', 5, 1, 21_000],
            ['Sabun cuci piring', 'Superindo', 21, 1, 16_000],
            ['Deterjen', 'Superindo', 25, 1, 24_000],
            ['Gas LPG', 'Grosir Lokal', 12, 1, 22_000],
            ['Mi instan', 'Grosir Lokal', 14, 5, 3_200],
        ];

        $today = now()->startOfDay();
        $start = $today->copy()->subMonths(3)->startOfMonth();
        $trips = [];
        foreach ($habits as $i => [$name, $storeName, $every, $qty, $price]) {
            $product = Product::where('name', $name)->firstOrFail();
            $product->update(['preferred_store_id' => $store($storeName)]);
            for ($d = $start->copy()->addDays($i % 4); $d->lte($today); $d->addDays($every)) {
                $trips[$storeName][$d->toDateString()][] = [
                    'product_id' => $product->id,
                    'qty' => $qty,
                    'unit_price' => $price + (($d->month % 2 === 0) ? (int) round($price * 0.03) : 0),
                ];
            }
            // Tandai "habis" sehari sebelum pembelian terakhir, untuk siklus terakhir
            StockEvent::create(['product_id' => $product->id, 'occurred_at' => $d->copy()->subDays($every + 1)]);
        }

        ksort($trips);
        foreach ($trips as $storeName => $byDate) {
            ksort($byDate);
            foreach ($byDate as $date => $items) {
                $recorder->record($store($storeName), $date, $items);
            }
        }

        // Harga toko lain yang sedang berlaku (contoh promo)
        $prices = [
            ['Beras 5 kg', 'Grosir Lokal', 68_000, null],
            ['Beras 5 kg', 'Indogrosir', 70_500, null],
            ['Minyak goreng 2 L', 'Indogrosir', 33_900, 38_900],
            ['Gula pasir 1 kg', 'Grosir Lokal', 16_500, null],
            ['Susu UHT 1 L', 'Indogrosir', 17_900, 19_900],
            ['Deterjen', 'Grosir Lokal', 21_000, null],
            ['Sabun cuci piring', 'Indogrosir', 13_900, 15_900],
            ['Mi instan', 'Superindo', 3_400, null],
        ];
        foreach ($prices as [$name, $storeName, $price, $normal]) {
            StorePrice::create([
                'product_id' => Product::where('name', $name)->value('id'),
                'store_id' => $store($storeName),
                'price' => $price,
                'normal_price' => $normal,
                'is_promo' => $normal !== null,
                'valid_until' => $normal ? $today->copy()->addDays(7) : null,
                'source' => 'manual',
                'observed_at' => $today->copy()->subDay(),
            ]);
        }
    }
}
