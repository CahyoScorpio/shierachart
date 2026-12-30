<?php

namespace App\Console\Commands;

use App\Models\ScrapeRun;
use App\Models\Store;
use App\Services\PromoImporter;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('promo:scrape {store? : scraper_key toko, mis. indogrosir}
    {--due : Hanya toko yang datanya sudah basi (dipakai jadwal otomatis)}')]
#[Description('Ambil harga & promo terbaru dari toko yang punya scraper')]
class ScrapePromos extends Command
{
    public function handle(PromoImporter $importer): int
    {
        $stores = Store::where('active', true)
            ->whereNotNull('scraper_key')
            ->when($this->argument('store'), fn ($q, $key) => $q->where('scraper_key', $key))
            ->get();

        if ($this->option('due')) {
            $stores = $stores->filter(fn (Store $store) => $this->isDue($store))->values();
            if ($stores->isEmpty()) {
                $this->line('Semua data toko masih baru.');

                return self::SUCCESS;
            }
        }

        if ($stores->isEmpty()) {
            $this->warn('Tidak ada toko dengan scraper yang cocok.');

            return self::FAILURE;
        }

        $failed = false;
        foreach ($stores as $store) {
            $this->info("Mengambil data {$store->name} ...");
            $run = $importer->run($store);
            $failed = $failed || $run->status === 'failed';
            $this->line(match ($run->status) {
                'ok' => "  {$run->items_found} barang ditemukan, {$run->items_matched} sudah dicocokkan ke produk.",
                'catalog_only' => '  Katalog berupa gambar: '.count($store->fresh()->catalog_images ?? []).' gambar disimpan, harga diisi manual.',
                default => "  GAGAL: {$run->error}",
            });
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    /**
     * Perlu diambil lagi kalau belum ada pengambilan berhasil dalam `refresh_hours` terakhir,
     * kecuali baru saja dicoba (gagal) — tunggu `retry_minutes` supaya situs tidak dibombardir.
     */
    private function isDue(Store $store): bool
    {
        $runs = ScrapeRun::where('store_id', $store->id);
        $lastSuccess = (clone $runs)->where('status', '!=', 'failed')->max('ran_at');
        $lastAttempt = (clone $runs)->max('ran_at');

        $fresh = $lastSuccess && now()->subHours((int) config('belanja.scraper.refresh_hours'))->lt($lastSuccess);
        $justTried = $lastAttempt && now()->subMinutes((int) config('belanja.scraper.retry_minutes'))->lt($lastAttempt);

        return ! $fresh && ! $justTried;
    }
}
