<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\FixedExpense;
use App\Models\Product;
use App\Models\SavingsGoal;
use App\Models\Store;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /** Data awal (contoh): biaya tetap, toko, kategori & produk umum rumah tangga. Aman dijalankan ulang. */
    public function run(): void
    {
        foreach ([['Listrik', 300_000], ['Internet', 200_000]] as [$name, $amount]) {
            FixedExpense::firstOrCreate(['name' => $name], ['amount' => $amount]);
        }

        $stores = [
            ['Superindo', 'supermarket', 'superindo', 'https://www.superindo.co.id'],
            ['Indogrosir', 'grosir', 'indogrosir', 'https://klikindogrosir.com'],
            ['Grosir Lokal', 'grosir', null, null],
            ['Indomaret', 'minimarket', null, null],
            ['Tip Top', 'supermarket', 'tiptop', 'https://shop.tiptop.co.id'],
            ['Hari Hari Swalayan', 'supermarket', 'harihari', 'https://www.hemat.id/katalog-hari-hari/'],
            ['Alfamart', 'minimarket', null, null],
            ['Shopee', 'online', null, null],
            ['Tokopedia', 'online', null, null],
            ['Pasar', 'pasar', null, null],
        ];
        foreach ($stores as [$name, $type, $key, $url]) {
            Store::firstOrCreate(['name' => $name], ['type' => $type, 'scraper_key' => $key, 'url' => $url]);
        }

        // [kategori => [[nama, unit, pokok?], ...]]
        $catalog = [
            'Sembako' => [
                ['Beras 5 kg', 'karung', true], ['Minyak goreng 2 L', 'pouch', true], ['Gula pasir 1 kg', 'pak', true],
                ['Telur', 'kg', true], ['Tepung terigu 1 kg', 'pak', false], ['Garam', 'pak', true],
                ['Kecap manis', 'botol', false], ['Saus sambal', 'botol', false], ['Mi instan', 'bungkus', false],
            ],
            'Susu & Bayi' => [
                ['Susu UHT 1 L', 'kotak', true], ['Susu formula', 'kotak', true], ['Popok', 'pak', true],
                ['Tisu basah', 'pak', false],
            ],
            'Lauk & Sayur' => [
                ['Ayam', 'kg', true], ['Daging sapi', 'kg', false], ['Ikan', 'kg', false],
                ['Tahu', 'pak', false], ['Tempe', 'pak', false], ['Sayur mayur', 'ikat', true],
                ['Bawang merah', 'kg', true], ['Bawang putih', 'kg', true], ['Cabai', 'kg', false], ['Buah', 'kg', false],
            ],
            'Minuman' => [
                ['Air galon', 'galon', true], ['Kopi', 'pak', false], ['Teh celup', 'kotak', false],
            ],
            'Kebersihan' => [
                ['Sabun mandi', 'pcs', true], ['Sampo', 'botol', false], ['Pasta gigi', 'pcs', true],
                ['Deterjen', 'pak', true], ['Pewangi pakaian', 'pak', false], ['Sabun cuci piring', 'pouch', true],
                ['Pembersih lantai', 'pouch', false], ['Tisu', 'pak', false],
            ],
            'Rumah' => [
                ['Gas LPG', 'tabung', true], ['Token listrik', 'kali', true],
            ],
        ];

        foreach ($catalog as $categoryName => $products) {
            $category = Category::firstOrCreate(['name' => $categoryName]);
            foreach ($products as [$name, $unit, $essential]) {
                Product::firstOrCreate(['name' => $name], [
                    'category_id' => $category->id, 'unit' => $unit, 'is_essential' => $essential,
                ]);
            }
        }

        foreach (['Tabungan', 'Dana darurat', 'Kebutuhan anak', 'Jajan keluarga'] as $goal) {
            SavingsGoal::firstOrCreate(['name' => $goal]);
        }
    }
}
