<?php

namespace App\Livewire;

use App\Services\BudgetService;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Tips belanja hemat dari berbagai negara, disusun jadi checklist yang bisa dicentang di toko.
 * Isi tips statis; yang dinamis hanya sisa uang belanja bulan ini.
 */
#[Title('Tips Belanja')]
class Tips extends Component
{
    /**
     * @return array<int, array{key: string, title: string, when: string, tips: array<int, array{id: string, text: string, why: string, from: string, link?: array{0: string, 1: string}}>}>
     */
    public static function sections(): array
    {
        return [
            [
                'key' => 'sebelum',
                'title' => 'Sebelum berangkat',
                'when' => 'Malam ini / pagi sebelum jalan',
                'tips' => [
                    ['id' => 'kakeibo', 'from' => 'Jepang · Kakeibo',
                        'text' => 'Jawab 4 pertanyaan kakeibo: uangnya ada berapa, mau disisihkan berapa, boleh dipakai berapa, dan apa yang mau diperbaiki dari belanja kemarin.',
                        'why' => 'Kakeibo (buku kas rumah tangga Jepang, sejak 1904) sengaja bikin lo mikir dulu sebelum keluar uang.'],
                    ['id' => 'stok', 'from' => 'Kebiasaan rumah',
                        'text' => 'Cek stok rumah dulu, termasuk kulkas dan lemari dapur.',
                        'why' => 'Barang dobel paling sering kebeli karena lupa masih ada di rumah.',
                        'link' => ['stok', 'Buka Stok']],
                    ['id' => 'daftar', 'from' => 'Riset konsumen',
                        'text' => 'Bikin daftar belanja dan janji ke diri sendiri: yang gak ada di daftar gak dibeli.',
                        'why' => 'Sebagian besar belanja supermarket ternyata gak direncanakan. Daftar adalah rem paling murah.',
                        'link' => ['daftar', 'Buka Daftar']],
                    ['id' => 'katalog', 'from' => 'Khusus Superindo',
                        'text' => 'Buka aplikasi My Super Indo atau katalog promo minggu ini. Cocokkan dengan daftar, bukan sebaliknya.',
                        'why' => 'Superindo punya promo mingguan dan promo weekday/akhir pekan dengan periode beda-beda. Promo cuma hemat kalau barangnya memang di daftar.',
                        'link' => ['harga', 'Lihat Harga']],
                    ['id' => 'amplop', 'from' => 'Eropa & Jepang · metode amplop',
                        'text' => 'Tentukan batas buat trip ini dan bawa/sisihkan segitu aja.',
                        'why' => 'Batas yang ditentukan di rumah jauh lebih kuat daripada niat di depan rak.'],
                    ['id' => 'kenyang', 'from' => 'Riset konsumen',
                        'text' => 'Makan dulu. Jangan belanja pas lapar.',
                        'why' => 'Orang lapar cenderung beli lebih banyak dari yang dibutuhkan, terutama camilan.'],
                ],
            ],
            [
                'key' => 'ditoko',
                'title' => 'Di toko',
                'when' => 'Selama di Superindo',
                'tips' => [
                    ['id' => 'keranjang', 'from' => 'Kebiasaan hemat',
                        'text' => 'Pakai keranjang tangan kalau belanjanya sedikit, bukan troli.',
                        'why' => 'Troli besar bikin belanjaan kelihatan sedikit, jadi gampang nambah.'],
                    ['id' => 'lorong', 'from' => 'Riset tata letak toko',
                        'text' => 'Langsung ke lorong barang yang ada di daftar. Lewati lorong lain.',
                        'why' => 'Penelitian tata letak toko: makin banyak lorong yang dilewati, makin banyak belanja impulsif.'],
                    ['id' => 'satuan', 'from' => 'Inggris & Jerman',
                        'text' => 'Bandingkan harga per satuan (per kg, per 100 g, per liter), bukan harga per bungkus.',
                        'why' => 'Kemasan besar gak selalu lebih murah, dan merek toko biasanya (tapi gak selalu) lebih murah.'],
                    ['id' => 'rak', 'from' => 'Riset konsumen',
                        'text' => 'Lirik rak atas dan bawah, jangan cuma yang setinggi mata.',
                        'why' => 'Rak setinggi mata biasanya diisi produk yang paling ingin dijual toko, belum tentu yang paling murah.'],
                    ['id' => 'stiker', 'from' => 'Jepang (hangaku) & Inggris (yellow sticker)',
                        'text' => 'Cek rak produk segar yang dipotong harga karena dekat tanggal. Ambil hanya yang langsung dimasak hari ini atau besok.',
                        'why' => 'Di Jepang stiker diskon muncul 1–3 jam sebelum tutup. Di Superindo jamnya gak pasti, jadi tanya petugas dengan sopan.'],
                    ['id' => 'grosir', 'from' => 'Riset konsumen',
                        'text' => 'Promo "beli 2" atau ukuran jumbo cuma diambil kalau barangnya awet dan pasti kepakai.',
                        'why' => 'Beli banyak cuma hemat kalau gak ada yang kebuang.'],
                    ['id' => 'tahan', 'from' => 'Aturan pribadi',
                        'text' => 'Ada yang menggoda di luar daftar? Catat namanya, jangan dibeli. Kalau minggu depan masih kepikiran, masukin ke daftar.',
                        'why' => 'Keinginan impulsif biasanya hilang setelah ditunda.'],
                ],
            ],
            [
                'key' => 'kasir',
                'title' => 'Di kasir',
                'when' => 'Sebelum bayar',
                'tips' => [
                    ['id' => 'member', 'from' => 'Khusus Superindo',
                        'text' => 'Tunjukkan barcode member My Super Indo.',
                        'why' => 'Member dapat poin dan harga/diskon khusus member.'],
                    ['id' => 'struk', 'from' => 'Kebiasaan hemat',
                        'text' => 'Cek struk: harga promo harus sama dengan label di rak. Kalau beda, minta dikoreksi.',
                        'why' => 'Label promo kadang belum masuk ke sistem kasir.'],
                    ['id' => 'foto', 'from' => 'Kebiasaan hemat',
                        'text' => 'Foto struknya.',
                        'why' => 'Struk kertas gampang luntur, padahal datanya mau dicatat di ShiEraChart.'],
                ],
            ],
            [
                'key' => 'pulang',
                'title' => 'Setelah pulang',
                'when' => 'Hari yang sama',
                'tips' => [
                    ['id' => 'catat', 'from' => 'Jepang · Kakeibo',
                        'text' => 'Catat belanjaan hari ini juga.',
                        'why' => 'Dicatat tangan sendiri bikin lo sadar uangnya ke mana. Data ini juga dipakai buat ngitung kebutuhan rumah.',
                        'link' => ['belanja', 'Catat belanja']],
                    ['id' => 'fifo', 'from' => 'Eropa · anti food waste',
                        'text' => 'Susun barang baru di belakang, yang lama di depan.',
                        'why' => 'Makanan yang kebuang sama aja kayak uang yang kebuang.'],
                    ['id' => 'refleksi', 'from' => 'Jepang · Kakeibo',
                        'text' => 'Akhir minggu: lihat lagi, apa yang ternyata gak perlu dibeli?',
                        'why' => 'Refleksi rutin bikin belanja berikutnya makin tepat.'],
                ],
            ],
        ];
    }

    public function render(BudgetService $budgets)
    {
        return view('livewire.tips', [
            'sections' => self::sections(),
            'summary' => $budgets->summary(BudgetService::monthKey()),
        ]);
    }
}
