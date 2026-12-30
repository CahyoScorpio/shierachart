<?php

namespace App\Livewire;

use App\Models\Product;
use App\Services\ConsumptionService;
use App\Services\NextMonthPlanner;
use App\Services\ShoppingListPlanner;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Daftar Belanja')]
class DaftarBelanja extends Component
{
    /** @var array<int, array{product_id:string|int, qty:string|float}> */
    public array $items = [];

    public function mount(): void
    {
        $this->addItem();
    }

    public function addItem(): void
    {
        $this->items[] = ['product_id' => '', 'qty' => 1];
    }

    public function removeItem(int $index): void
    {
        unset($this->items[$index]);
        $this->items = array_values($this->items);
        if (! $this->items) {
            $this->addItem();
        }
    }

    public function clear(): void
    {
        $this->items = [];
        $this->addItem();
    }

    /** Isi daftar dari kebutuhan rumah, dihitung dari laju pemakaian belanja bulan-bulan sebelumnya. */
    public function fillFromNeeds(ConsumptionService $consumption): void
    {
        $needs = $consumption->all()
            ->filter(fn ($u) => $u['monthly_need'] !== null)
            ->map(fn ($u) => [
                'product_id' => $u['product']->id,
                'qty' => NextMonthPlanner::roundNeed((float) $u['monthly_need']),
            ])
            ->filter(fn ($row) => $row['qty'] > 0)
            ->values();

        if ($needs->isEmpty()) {
            $this->dispatch('toast', message: 'Belum ada data belanja untuk menghitung kebutuhan.');

            return;
        }

        $this->items = $needs->all();
        $this->dispatch('toast', message: 'Diisi '.$needs->count().' barang dari kebutuhan rumah.');
    }

    public function render(ShoppingListPlanner $planner)
    {
        $products = Product::orderBy('name')->get(['id', 'name', 'unit']);

        return view('livewire.daftar-belanja', [
            'products' => $products,
            'units' => $products->pluck('unit', 'id'),
            'plan' => $planner->plan($this->items),
        ]);
    }
}
