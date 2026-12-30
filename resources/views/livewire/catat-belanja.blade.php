<div class="space-y-4">
    <h1 class="h-page">Catat Belanja</h1>

    <form wire:submit="save" class="card space-y-4">
        <div class="grid grid-cols-2 gap-3">
            <div>
                <label class="label" for="store">Toko</label>
                <select id="store" wire:model.live="storeId" class="input">
                    @foreach ($stores as $store)
                        <option value="{{ $store->id }}">{{ $store->name }}</option>
                    @endforeach
                </select>
                @error('storeId') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="label" for="date">Tanggal</label>
                <input id="date" type="date" wire:model="date" max="{{ now()->toDateString() }}" class="input">
                @error('date') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
            </div>
        </div>

        <div class="space-y-3">
            @foreach ($items as $i => $item)
                <div wire:key="item-{{ $i }}" class="grid grid-cols-12 gap-2 rounded-lg bg-stone-50 p-2">
                    <div class="col-span-12 sm:col-span-6">
                        <label class="label">Barang</label>
                        <select wire:model.live="items.{{ $i }}.product_id" class="input">
                            <option value="">Pilih barang…</option>
                            @foreach ($products as $product)
                                <option value="{{ $product->id }}">{{ $product->name }}</option>
                            @endforeach
                        </select>
                        @error("items.$i.product_id") <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <div class="col-span-4 sm:col-span-2">
                        <label class="label">Jumlah @if($item['product_id'])<span class="text-stone-400">({{ $units[$item['product_id']] ?? '' }})</span>@endif</label>
                        <input type="number" step="0.01" min="0" inputmode="decimal" wire:model.live.debounce.400ms="items.{{ $i }}.qty" class="input">
                    </div>
                    <div class="col-span-6 sm:col-span-3">
                        <label class="label">Harga satuan</label>
                        <x-rupiah model="items.{{ $i }}.unit_price" live />
                        @error("items.$i.unit_price") <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <div class="col-span-2 flex items-end sm:col-span-1">
                        <button type="button" wire:click="removeItem({{ $i }})" class="btn-ghost w-full px-0 text-red-600" aria-label="Hapus baris">✕</button>
                    </div>
                </div>
            @endforeach
            @error('items') <p class="text-xs text-red-600">{{ $message }}</p> @enderror
            <button type="button" wire:click="addItem" class="btn-ghost">+ Tambah barang</button>
        </div>

        <div>
            <label class="label" for="note">Catatan (opsional)</label>
            <input id="note" type="text" wire:model="note" class="input" maxlength="255">
        </div>

        <div class="flex items-center justify-between border-t border-stone-100 pt-3">
            <p class="text-sm">Total <span class="money ml-1 text-lg font-semibold">{{ rp($runningTotal) }}</span></p>
            <button class="btn" wire:loading.attr="disabled">Simpan belanja</button>
        </div>
    </form>

    <section class="card">
        <h2 class="h-card">Belanja terakhir</h2>
        @forelse ($recent as $purchase)
            <details wire:key="p-{{ $purchase->id }}" class="border-b border-stone-100 py-2 last:border-0">
                <summary class="flex cursor-pointer items-center justify-between gap-2 text-sm">
                    <span>{{ $purchase->purchased_at->translatedFormat('j M') }} · {{ $purchase->store->name }} <span class="text-stone-400">({{ $purchase->items->count() }} barang)</span></span>
                    <span class="money font-medium">{{ rp($purchase->total) }}</span>
                </summary>
                <ul class="mt-2 space-y-1 pl-3 text-sm text-stone-600">
                    @foreach ($purchase->items as $it)
                        <li class="flex justify-between gap-2">
                            <span>{{ $it->product->name }} × {{ qty($it->qty) }}</span>
                            <span class="money">{{ rp($it->subtotal) }}
                                @if ($it->saved_amount > 0)<span class="text-xs text-teal-700">(hemat {{ rp($it->saved_amount) }})</span>@endif
                            </span>
                        </li>
                    @endforeach
                </ul>
                <button wire:click="deletePurchase({{ $purchase->id }})" wire:confirm="Hapus catatan belanja ini?" class="mt-2 text-xs text-red-600 hover:underline">Hapus catatan</button>
            </details>
        @empty
            <p class="text-sm text-stone-500">Belum ada catatan belanja.</p>
        @endforelse
    </section>
</div>
