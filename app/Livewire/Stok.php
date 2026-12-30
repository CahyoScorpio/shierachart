<?php

namespace App\Livewire;

use App\Models\Product;
use App\Models\StockEvent;
use App\Services\ConsumptionService;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Stok')]
class Stok extends Component
{
    public string $sort = 'days_left'; // days_left | cycle | name

    public function markOut(int $productId): void
    {
        $product = Product::findOrFail($productId);
        StockEvent::create(['product_id' => $product->id, 'type' => 'habis', 'occurred_at' => now()]);
        $this->dispatch('toast', message: "{$product->name} ditandai habis.");
    }

    public function undoOut(int $productId): void
    {
        StockEvent::where('product_id', $productId)->latest('occurred_at')->first()?->delete();
        $this->dispatch('toast', message: 'Tanda habis dibatalkan.');
    }

    public function render(ConsumptionService $consumption)
    {
        $rows = $consumption->all()->filter(fn ($r) => $r['last_purchase'] !== null);
        $rows = match ($this->sort) {
            'cycle' => $rows->sortBy(fn ($r) => $r['cycle_days'] ?? PHP_INT_MAX),
            'name' => $rows->sortBy(fn ($r) => $r['product']->name),
            default => $rows->sortBy(fn ($r) => $r['days_left'] ?? PHP_INT_MAX),
        };

        return view('livewire.stok', [
            'rows' => $rows->values(),
            'neverBought' => Product::whereDoesntHave('purchaseItems')->orderBy('name')->pluck('name'),
        ]);
    }
}
