<?php

namespace App\Livewire;

use App\Models\Product;
use App\Models\ShoppingListItem;
use App\Models\Store;
use App\Services\BudgetService;
use App\Services\ConsumptionService;
use App\Services\NextMonthPlanner;
use App\Services\ShoppingListPlanner;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Rencana Belanja')]
class Rencana extends Component
{
    public string $month;

    /**
     * Daftar belanja rutin; tersimpan di database setiap kali berubah.
     *
     * @var array<int, array{product_id:int, qty:int|float, store_id:int|string}> store_id '' = otomatis termurah
     */
    public array $items = [];

    public $newName = '';

    public $newQty = 1;

    public function mount(): void
    {
        $this->month = now()->startOfMonth()->addMonth()->format('Y-m');
        $this->items = ShoppingListItem::orderBy('id')->get()
            ->map(fn (ShoppingListItem $i) => [
                'product_id' => $i->product_id,
                'qty' => $this->tidyQty($i->qty),
                'store_id' => $i->store_id ?? '',
            ])
            ->all();
    }

    /** Jumlah atau pilihan toko diubah langsung di daftar. */
    public function updatedItems(): void
    {
        $this->saveList();
    }

    /** Tambah barang dari nama yang diketik. Cocokkan persis dulu, lalu sebagian. */
    public function addByName(): void
    {
        $this->validate([
            'newName' => 'required|string|max:100',
            'newQty' => 'required|numeric|min:0.01',
        ], attributes: ['newName' => 'nama barang', 'newQty' => 'jumlah']);

        $name = trim($this->newName);
        $product = Product::whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->first()
            ?? Product::where('name', 'like', '%'.$name.'%')->orderBy('name')->first();

        if (! $product) {
            $this->addError('newName', '"'.$name.'" belum terdaftar. Tambahkan dulu di Pengaturan → Barang.');

            return;
        }

        foreach ($this->items as $i => $row) {
            if ((int) $row['product_id'] === $product->id) {
                $this->items[$i]['qty'] = $this->tidyQty((float) $row['qty'] + (float) $this->newQty);
                $this->resetInput();
                $this->saveList();

                return;
            }
        }

        $this->items[] = ['product_id' => $product->id, 'qty' => $this->tidyQty((float) $this->newQty), 'store_id' => ''];
        $this->resetInput();
        $this->saveList();
    }

    public function bump(int $index, float $delta): void
    {
        if (! isset($this->items[$index])) {
            return;
        }
        $next = (float) $this->items[$index]['qty'] + $delta;
        if ($next <= 0) {
            $this->removeItem($index);

            return;
        }
        $this->items[$index]['qty'] = $this->tidyQty($next);
        $this->saveList();
    }

    public function removeItem(int $index): void
    {
        unset($this->items[$index]);
        $this->items = array_values($this->items);
        $this->saveList();
    }

    public function clear(): void
    {
        $this->items = [];
        $this->saveList();
    }

    /** Isi daftar dari kebutuhan rumah (laju pemakaian belanja bulan-bulan sebelumnya). */
    public function fillFromNeeds(ConsumptionService $consumption): void
    {
        $pins = collect($this->items)->pluck('store_id', 'product_id');
        $needs = $consumption->all()
            ->filter(fn ($u) => $u['monthly_need'] !== null)
            ->map(fn ($u) => [
                'product_id' => $u['product']->id,
                'qty' => NextMonthPlanner::roundNeed((float) $u['monthly_need']),
                'store_id' => $pins[$u['product']->id] ?? '',
            ])
            ->filter(fn ($row) => $row['qty'] > 0)
            ->values();

        if ($needs->isEmpty()) {
            $this->dispatch('toast', message: 'Belum ada data belanja untuk menghitung kebutuhan.');

            return;
        }

        $this->items = $needs->all();
        $this->saveList();
        $this->dispatch('toast', message: 'Diisi '.$needs->count().' barang dari kebutuhan rumah.');
    }

    /** Simpan daftar ke database; barang dengan jumlah 0 dan toko yang tidak dikenal diabaikan. */
    private function saveList(): void
    {
        $storeIds = Store::where('active', true)->pluck('id');
        $productIds = Product::whereIn('id', collect($this->items)->pluck('product_id'))->pluck('id');
        $rows = collect($this->items)
            ->filter(fn ($row) => (float) ($row['qty'] ?? 0) > 0 && $productIds->contains((int) $row['product_id']))
            ->unique('product_id')
            ->map(fn ($row) => [
                'product_id' => (int) $row['product_id'],
                'qty' => (float) $row['qty'],
                'store_id' => $storeIds->contains((int) ($row['store_id'] ?? 0)) ? (int) $row['store_id'] : null,
            ]);

        DB::transaction(function () use ($rows) {
            ShoppingListItem::query()->delete();
            foreach ($rows as $row) {
                ShoppingListItem::create($row);
            }
        });
    }

    private function resetInput(): void
    {
        $this->newName = '';
        $this->newQty = 1;
    }

    private function tidyQty(float $q): int|float
    {
        return $q == (int) $q ? (int) $q : round($q, 2);
    }

    public function render(ShoppingListPlanner $planner, BudgetService $budgets)
    {
        $products = Product::orderBy('name')->get(['id', 'name', 'unit']);
        $plan = $planner->plan($this->items);

        return view('livewire.rencana', [
            'plan' => $plan,
            'products' => $products,
            'productsById' => $products->keyBy('id'),
            'stores' => Store::where('active', true)->orderBy('name')->get(['id', 'name']),
            'budgetTotal' => (int) $budgets->forMonth($this->month)->total_amount,
            'monthStart' => BudgetService::monthStart($this->month),
        ]);
    }
}
