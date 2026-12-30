<?php

namespace App\Livewire;

use App\Models\BudgetFixedExpense;
use App\Models\Category;
use App\Models\FixedExpense;
use App\Models\Product;
use App\Models\SavingsGoal;
use App\Models\Store;
use App\Services\BudgetService;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Pengaturan')]
class Pengaturan extends Component
{
    public string $tab = 'anggaran';

    /** [month => total] */
    public array $budgetTotals = [];

    /** [budget_fixed_expense_id => amount] untuk override per bulan */
    public array $monthFixed = [];

    public array $fixed = [];          // [id => ['name','amount','active']]

    public array $newFixed = ['name' => '', 'amount' => ''];

    public array $stores = [];         // [id => ['name','type','trip_cost','active']]

    public array $newStore = ['name' => '', 'type' => 'supermarket', 'trip_cost' => 0];

    public array $newProduct = ['name' => '', 'category' => '', 'unit' => 'pcs', 'is_essential' => false, 'preferred_store_id' => ''];

    public ?int $editingProduct = null;

    public array $editProduct = [];

    public string $newGoal = '';

    public function mount(BudgetService $budgets): void
    {
        $this->loadBudgets($budgets);
        $this->fixed = FixedExpense::orderBy('id')->get()->mapWithKeys(fn ($f) => [$f->id => $f->only('name', 'amount', 'active')])->all();
        $this->stores = Store::orderBy('name')->get()->mapWithKeys(fn ($s) => [$s->id => $s->only('name', 'type', 'trip_cost', 'active')])->all();
    }

    private function months(): array
    {
        return collect(range(0, 2))->map(fn ($i) => now()->startOfMonth()->addMonths($i)->format('Y-m'))->all();
    }

    private function loadBudgets(BudgetService $budgets): void
    {
        foreach ($this->months() as $m) {
            $b = $budgets->forMonth($m)->load('fixedExpenses');
            $this->budgetTotals[$m] = $b->total_amount;
            foreach ($b->fixedExpenses as $f) {
                $this->monthFixed[$f->id] = $f->amount;
            }
        }
    }

    // ---- Anggaran per bulan
    public function saveBudgets(BudgetService $budgets): void
    {
        $this->validate([
            'budgetTotals.*' => 'required|integer|min:0',
            'monthFixed.*' => 'required|integer|min:0',
        ]);
        foreach ($this->budgetTotals as $month => $total) {
            if (in_array($month, $this->months(), true)) {
                $budgets->setTotal($month, (int) $total);
            }
        }
        foreach ($this->monthFixed as $id => $amount) {
            BudgetFixedExpense::whereKey($id)->update(['amount' => (int) $amount]);
        }
        $this->dispatch('toast', message: 'Anggaran disimpan.');
    }

    // ---- Biaya tetap (berlaku mulai bulan ini)
    public function saveFixed(BudgetService $budgets): void
    {
        $this->validate([
            'fixed.*.name' => 'required|string|max:100',
            'fixed.*.amount' => 'required|integer|min:0',
        ]);
        foreach ($this->fixed as $id => $f) {
            FixedExpense::whereKey($id)->update(['name' => $f['name'], 'amount' => (int) $f['amount'], 'active' => (bool) $f['active']]);
        }
        $budgets->syncFixedExpensesFrom(BudgetService::monthKey());
        $this->monthFixed = [];
        $this->loadBudgets($budgets);
        $this->dispatch('toast', message: 'Biaya tetap disimpan, berlaku mulai bulan ini.');
    }

    public function addFixed(BudgetService $budgets): void
    {
        $this->validate(['newFixed.name' => 'required|string|max:100|unique:fixed_expenses,name', 'newFixed.amount' => 'required|integer|min:0']);
        $f = FixedExpense::create(['name' => $this->newFixed['name'], 'amount' => (int) $this->newFixed['amount']]);
        $this->fixed[$f->id] = $f->only('name', 'amount', 'active');
        $this->newFixed = ['name' => '', 'amount' => ''];
        $budgets->syncFixedExpensesFrom(BudgetService::monthKey());
        $this->loadBudgets($budgets);
    }

    // ---- Toko
    public function saveStores(): void
    {
        $this->validate([
            'stores.*.name' => 'required|string|max:100',
            'stores.*.trip_cost' => 'required|integer|min:0',
        ]);
        foreach ($this->stores as $id => $s) {
            Store::whereKey($id)->update(['name' => $s['name'], 'type' => $s['type'], 'trip_cost' => (int) $s['trip_cost'], 'active' => (bool) $s['active']]);
        }
        $this->dispatch('toast', message: 'Toko disimpan.');
    }

    public function addStore(): void
    {
        $this->validate(['newStore.name' => 'required|string|max:100|unique:stores,name', 'newStore.trip_cost' => 'required|integer|min:0']);
        $s = Store::create($this->newStore);
        $this->stores[$s->id] = $s->only('name', 'type', 'trip_cost', 'active');
        $this->newStore = ['name' => '', 'type' => 'supermarket', 'trip_cost' => 0];
    }

    // ---- Produk
    public function addProduct(): void
    {
        $this->validate([
            'newProduct.name' => 'required|string|max:100|unique:products,name',
            'newProduct.unit' => 'required|string|max:20',
            'newProduct.preferred_store_id' => 'nullable|exists:stores,id',
        ]);
        $this->persistProduct(new Product, $this->newProduct);
        $this->newProduct = ['name' => '', 'category' => '', 'unit' => 'pcs', 'is_essential' => false, 'preferred_store_id' => ''];
        $this->dispatch('toast', message: 'Barang ditambahkan.');
    }

    public function startEdit(int $id): void
    {
        $p = Product::with('category')->findOrFail($id);
        $this->editingProduct = $id;
        $this->editProduct = [
            'name' => $p->name, 'category' => $p->category?->name ?? '', 'unit' => $p->unit,
            'is_essential' => $p->is_essential, 'preferred_store_id' => (string) ($p->preferred_store_id ?? ''),
        ];
    }

    public function updateProduct(): void
    {
        $this->validate([
            'editProduct.name' => ['required', 'string', 'max:100', Rule::unique('products', 'name')->ignore($this->editingProduct)],
            'editProduct.unit' => 'required|string|max:20',
            'editProduct.preferred_store_id' => 'nullable|exists:stores,id',
        ]);
        $this->persistProduct(Product::findOrFail($this->editingProduct), $this->editProduct);
        $this->editingProduct = null;
    }

    public function deleteProduct(int $id): void
    {
        $p = Product::withCount('purchaseItems')->findOrFail($id);
        if ($p->purchase_items_count > 0) {
            $this->dispatch('toast', message: 'Barang ini sudah ada di catatan belanja, tidak bisa dihapus.');

            return;
        }
        $p->delete();
    }

    private function persistProduct(Product $product, array $data): void
    {
        $category = filled($data['category']) ? Category::firstOrCreate(['name' => trim($data['category'])]) : null;
        $product->fill([
            'name' => trim($data['name']),
            'unit' => trim($data['unit']),
            'is_essential' => (bool) $data['is_essential'],
            'category_id' => $category?->id,
            'preferred_store_id' => $data['preferred_store_id'] ?: null,
        ])->save();
    }

    // ---- Tujuan hemat
    public function addGoal(): void
    {
        $this->validate(['newGoal' => 'required|string|max:100|unique:savings_goals,name']);
        SavingsGoal::create(['name' => trim($this->newGoal)]);
        $this->newGoal = '';
    }

    public function deleteGoal(int $id): void
    {
        $goal = SavingsGoal::withCount('allocations')->findOrFail($id);
        if ($goal->allocations_count > 0) {
            $this->dispatch('toast', message: 'Tujuan ini sudah punya alokasi, tidak bisa dihapus.');

            return;
        }
        $goal->delete();
    }

    public function render(BudgetService $budgets)
    {
        return view('livewire.pengaturan', [
            'months' => $this->months(),
            'budgetModels' => collect($this->months())->mapWithKeys(fn ($m) => [$m => $budgets->forMonth($m)->load('fixedExpenses')]),
            'products' => Product::with(['category', 'preferredStore'])->orderBy('name')->get(),
            'storeOptions' => Store::orderBy('name')->get(['id', 'name']),
            'categories' => Category::orderBy('name')->pluck('name'),
            'goals' => SavingsGoal::orderBy('id')->get(),
        ]);
    }
}
