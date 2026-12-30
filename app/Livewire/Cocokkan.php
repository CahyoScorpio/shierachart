<?php

namespace App\Livewire;

use App\Models\Product;
use App\Models\ProductAlias;
use App\Services\ProductMatcher;
use App\Services\PromoImporter;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Title('Cocokkan Barang')]
class Cocokkan extends Component
{
    use WithPagination;

    public string $search = '';

    public bool $showMatched = false;

    /** Pilihan per alias: [alias_id => ['product_id' => .., 'qty_factor' => ..]] */
    public array $choice = [];

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingShowMatched(): void
    {
        $this->resetPage();
    }

    public function match(int $aliasId, PromoImporter $importer): void
    {
        $alias = ProductAlias::findOrFail($aliasId);
        $data = $this->choice[$aliasId] ?? [];
        $productId = $data['product_id'] ?? null;
        $factor = (float) ($data['qty_factor'] ?? 1);

        if (! $productId || ! Product::whereKey($productId)->exists() || $factor <= 0) {
            $this->addError("choice.$aliasId", 'Pilih barang dan isi kemasan (> 0).');

            return;
        }

        $alias->update(['product_id' => $productId, 'qty_factor' => $factor, 'ignored' => false, 'auto_matched' => false]);
        if ($alias->last_price) {
            $importer->recordPrice($alias->fresh());
        }
        unset($this->choice[$aliasId]);
        $this->dispatch('toast', message: 'Dicocokkan. Harga berikutnya masuk otomatis.');
    }

    public function autoMatch(PromoImporter $importer): void
    {
        $n = $importer->autoMatchPending();
        $this->dispatch('toast', message: $n ? "{$n} barang dicocokkan otomatis. Cek di \"Tampilkan yang sudah cocok\"." : 'Tidak ada yang bisa dicocokkan otomatis.');
    }

    public function ignore(int $aliasId): void
    {
        ProductAlias::whereKey($aliasId)->update(['ignored' => true, 'product_id' => null, 'auto_matched' => false]);
    }

    public function unmatch(int $aliasId, PromoImporter $importer): void
    {
        $alias = ProductAlias::findOrFail($aliasId);
        $importer->forgetPrices($alias); // harga dari pencocokan yang salah jangan ikut dibandingkan
        // Ingat produk yang ditolak, supaya scrape berikutnya tidak memasangkannya lagi.
        $rejected = collect($alias->rejected_product_ids)->push($alias->product_id)->filter()->unique()->values()->all();
        $alias->update(['product_id' => null, 'ignored' => false, 'auto_matched' => false, 'rejected_product_ids' => $rejected]);
    }

    public function render(ProductMatcher $matcher)
    {
        $aliases = ProductAlias::with(['store', 'product'])
            ->when(! $this->showMatched, fn ($q) => $q->whereNull('product_id')->where('ignored', false))
            ->when($this->showMatched, fn ($q) => $q->whereNotNull('product_id'))
            ->when($this->search, fn ($q) => $q->where('raw_name', 'like', '%'.$this->search.'%'))
            ->orderBy('raw_name')
            ->paginate(20);

        // Saran otomatis untuk yang belum dicocokkan
        foreach ($aliases as $alias) {
            if ($alias->product_id || isset($this->choice[$alias->id])) {
                continue;
            }
            $suggested = $matcher->suggest($alias->raw_name);
            $this->choice[$alias->id] = [
                'product_id' => $suggested?->id ?? '',
                'qty_factor' => $suggested ? $matcher->guessFactor($alias->raw_name, $suggested) : 1,
            ];
        }

        return view('livewire.cocokkan', [
            'aliases' => $aliases,
            'products' => Product::orderBy('name')->get(['id', 'name', 'unit']),
        ]);
    }
}
