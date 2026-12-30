<?php

namespace App\Livewire;

use App\Models\Product;
use App\Models\Purchase;
use App\Models\Store;
use App\Models\StorePrice;
use App\Services\PurchaseRecorder;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Catat Belanja')]
class CatatBelanja extends Component
{
    public $storeId = '';

    public string $date = '';

    public string $note = '';

    /** @var array<int, array{product_id:string|int, qty:string|float, unit_price:string|int}> */
    public array $items = [];

    public function mount(): void
    {
        $this->date = now()->toDateString();
        $this->storeId = (string) (Store::where('active', true)->orderBy('id')->value('id') ?? '');
        $this->addItem();
    }

    public function addItem(): void
    {
        $this->items[] = ['product_id' => '', 'qty' => 1, 'unit_price' => ''];
    }

    public function removeItem(int $index): void
    {
        unset($this->items[$index]);
        $this->items = array_values($this->items);
        if (! $this->items) {
            $this->addItem();
        }
    }

    /** Isi otomatis harga terakhir di toko ini saat produk dipilih. */
    public function updatedItems($value, string $key): void
    {
        [$index, $field] = explode('.', $key);
        if ($field !== 'product_id' || ! $value || ! $this->storeId) {
            return;
        }
        $last = StorePrice::where('product_id', $value)->where('store_id', $this->storeId)->latest('observed_at')->value('price');
        if ($last && blank($this->items[$index]['unit_price'])) {
            $this->items[$index]['unit_price'] = $last;
        }
    }

    public function save(PurchaseRecorder $recorder): void
    {
        $this->items = array_values(array_filter($this->items, fn ($i) => filled($i['product_id'])));
        $this->validate([
            'storeId' => 'required|exists:stores,id',
            'date' => 'required|date|before_or_equal:today',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|exists:products,id',
            'items.*.qty' => 'required|numeric|gt:0',
            'items.*.unit_price' => 'required|integer|min:0',
            'note' => 'nullable|string|max:255',
        ], [
            'items.required' => 'Tambahkan minimal satu barang.',
            'items.*.unit_price.required' => 'Harga wajib diisi.',
        ]);

        $purchase = $recorder->record((int) $this->storeId, $this->date, $this->items, $this->note ?: null);
        $saved = $purchase->items->sum('saved_amount');

        $this->items = [];
        $this->note = '';
        $this->addItem();
        $this->dispatch('toast', message: 'Tersimpan: '.rp($purchase->total).($saved > 0 ? ' · hemat '.rp($saved) : ''));
    }

    public function deletePurchase(int $id, PurchaseRecorder $recorder): void
    {
        $recorder->delete(Purchase::with('items')->findOrFail($id));
        $this->dispatch('toast', message: 'Catatan belanja dihapus.');
    }

    public function render()
    {
        $products = Product::orderBy('name')->get(['id', 'name', 'unit']);

        return view('livewire.catat-belanja', [
            'stores' => Store::where('active', true)->orderBy('name')->get(),
            'products' => $products,
            'units' => $products->pluck('unit', 'id'),
            'recent' => Purchase::with(['store', 'items.product'])->orderByDesc('purchased_at')->orderByDesc('id')->limit(10)->get(),
            'runningTotal' => collect($this->items)->sum(fn ($i) => (float) ($i['qty'] ?: 0) * (int) ($i['unit_price'] ?: 0)),
        ]);
    }
}
