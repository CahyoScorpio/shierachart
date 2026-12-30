<?php

namespace App\Services;

use App\Models\Product;
use App\Models\Purchase;
use App\Models\StorePrice;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class PurchaseRecorder
{
    public function __construct(private SavingsService $savings) {}

    /**
     * Simpan satu kali belanja. Setiap item dibandingkan dengan harga acuan untuk menghitung hemat,
     * dan harganya disimpan sebagai data harga toko (sumber "struk").
     *
     * @param  array<int, array{product_id:int, qty:float|int|string, unit_price:int|string}>  $items
     */
    public function record(int $storeId, Carbon|string $date, array $items, ?string $note = null): Purchase
    {
        $date = Carbon::parse($date)->startOfDay();

        return DB::transaction(function () use ($storeId, $date, $items, $note) {
            $purchase = Purchase::create([
                'store_id' => $storeId,
                'purchased_at' => $date,
                'note' => $note,
            ]);

            $total = 0;
            foreach ($items as $item) {
                $qty = (float) $item['qty'];
                $price = (int) $item['unit_price'];
                if ($qty <= 0) {
                    continue;
                }

                $product = Product::findOrFail($item['product_id']);
                $reference = $this->savings->referencePrice($product, $purchase->id);
                $subtotal = (int) round($qty * $price);

                $purchase->items()->create([
                    'product_id' => $product->id,
                    'qty' => $qty,
                    'unit_price' => $price,
                    'subtotal' => $subtotal,
                    'reference_price' => $reference,
                    'saved_amount' => $reference ? (int) round(($reference - $price) * $qty) : 0,
                ]);

                StorePrice::create([
                    'product_id' => $product->id,
                    'store_id' => $storeId,
                    'price' => $price,
                    'is_promo' => false,
                    'source' => 'struk',
                    'observed_at' => $date,
                ]);

                $total += $subtotal;
            }

            $purchase->update(['total' => $total]);

            return $purchase->load('items.product', 'store');
        });
    }

    /** Hapus satu kali belanja beserta harga "struk" yang dicatat darinya, supaya tidak ikut dibandingkan lagi. */
    public function delete(Purchase $purchase): void
    {
        DB::transaction(function () use ($purchase) {
            foreach ($purchase->items as $item) {
                StorePrice::where('source', 'struk')
                    ->where('store_id', $purchase->store_id)
                    ->where('product_id', $item->product_id)
                    ->where('price', $item->unit_price)
                    ->whereDate('observed_at', $purchase->purchased_at)
                    ->limit(1)
                    ->delete();
            }
            $purchase->delete();
        });
    }
}
