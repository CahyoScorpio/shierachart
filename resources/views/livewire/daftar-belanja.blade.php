<div class="space-y-4">
    <div class="flex items-center justify-between gap-2">
        <h1 class="h-page">Daftar Belanja</h1>
        <div class="flex flex-wrap justify-end gap-2">
        <a href="{{ route('tips') }}" wire:navigate class="btn-ghost text-sm">Tips belanja</a>
        <button type="button" wire:click="fillFromNeeds" wire:loading.attr="disabled"
                class="btn-ghost text-sm">↻ Isi dari kebutuhan rumah</button>
        </div>
    </div>
    <p class="-mt-2 text-sm text-stone-500">Tulis apa yang mau dibeli — sistem carikan toko termurah, kelompokkan belanjanya, tinggal berangkat.</p>

    <div class="grid gap-4 lg:grid-cols-2">
        {{-- Input --}}
        <section class="card space-y-3">
            <h2 class="h-card">Mau beli apa?</h2>
            @foreach ($items as $i => $item)
                <div wire:key="row-{{ $i }}" class="grid grid-cols-12 gap-2 rounded-lg bg-stone-50 p-2">
                    <div class="col-span-7 sm:col-span-8">
                        <label class="label">Barang</label>
                        <select wire:model.live="items.{{ $i }}.product_id" class="input">
                            <option value="">Pilih barang…</option>
                            @foreach ($products as $product)
                                <option value="{{ $product->id }}">{{ $product->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-span-3">
                        <label class="label">Jumlah @if($item['product_id'])<span class="text-stone-400">({{ $units[$item['product_id']] ?? '' }})</span>@endif</label>
                        <input type="number" step="0.01" min="0" inputmode="decimal" wire:model.live.debounce.400ms="items.{{ $i }}.qty" class="input">
                    </div>
                    <div class="col-span-2 flex items-end sm:col-span-1">
                        <button type="button" wire:click="removeItem({{ $i }})" class="btn-ghost w-full px-0 text-red-600" aria-label="Hapus baris">✕</button>
                    </div>
                </div>
            @endforeach
            <div class="flex items-center justify-between">
                <button type="button" wire:click="addItem" class="btn-ghost">+ Tambah barang</button>
                <button type="button" wire:click="clear" class="text-xs text-stone-400 hover:text-red-600">Kosongkan</button>
            </div>
        </section>

        {{-- Hasil --}}
        <section class="space-y-4">
            @if ($plan['groups']->isEmpty() && $plan['unpriced']->isEmpty())
                <div class="card text-sm text-stone-500">Pilih barang di sebelah kiri untuk melihat rekomendasi toko.</div>
            @else
                {{-- Kesimpulan --}}
                @if ($plan['groups']->isNotEmpty())
                    <div class="card border-teal-100 bg-teal-50/60">
                        <h2 class="h-card text-teal-900">Kesimpulan belanja</h2>
                        <p class="text-sm text-teal-900">
                            Belanja di <strong>{{ $plan['store_count'] }} toko</strong>:
                            {{ $plan['groups']->map(fn ($g) => $g['store']->name)->join(', ', ' dan ') }}.
                        </p>
                        <div class="mt-3 grid grid-cols-3 gap-2 text-center">
                            <div><p class="text-xs text-stone-500">Barang</p><p class="money font-semibold">{{ rp($plan['goods_total']) }}</p></div>
                            <div><p class="text-xs text-stone-500">Ongkos</p><p class="money font-semibold">{{ rp($plan['trip_total']) }}</p></div>
                            <div><p class="text-xs text-stone-500">Total</p><p class="money font-semibold text-teal-800">{{ rp($plan['grand_total']) }}</p></div>
                        </div>
                        @if ($plan['saving_total'] > 0)
                            <p class="mt-2 text-center text-xs text-teal-700">Hemat ± {{ rp($plan['saving_total']) }} dibanding harga biasa.</p>
                        @endif
                    </div>
                @endif

                {{-- Rincian per toko --}}
                @foreach ($plan['groups'] as $g)
                    <div wire:key="store-{{ $g['store']->id }}" class="card">
                        <div class="flex items-center justify-between">
                            <h3 class="font-semibold text-stone-800">{{ $g['store']->name }}</h3>
                            <span class="money text-sm font-medium">{{ rp($g['subtotal']) }}</span>
                        </div>
                        <ul class="mt-2 divide-y divide-stone-100">
                            @foreach ($g['items'] as $line)
                                <li class="flex items-start justify-between gap-2 py-2 text-sm" x-data="{ done: false }">
                                    <label class="flex cursor-pointer items-start gap-2">
                                        <input type="checkbox" x-model="done" class="mt-0.5 rounded border-stone-300 text-teal-600 focus:ring-teal-500">
                                        <span :class="done && 'text-stone-400 line-through'">
                                            {{ $line['product']->name }} × {{ qty($line['qty']) }}
                                            @if ($line['is_promo'])<span class="ml-1 rounded bg-rose-100 px-1 text-xs text-rose-700">promo</span>@endif
                                            @if ($line['source'] === 'acuan')<span class="ml-1 text-xs text-stone-400">(perkiraan)</span>@endif
                                            <span class="block text-xs text-stone-400">
                                                {{ rp($line['unit_price']) }}/{{ $line['product']->unit }}@if($line['alt_count'] > 0) · termurah dari {{ $line['alt_count'] + 1 }} toko @endif
                                            </span>
                                        </span>
                                    </label>
                                    <span class="money whitespace-nowrap">{{ rp($line['subtotal']) }}</span>
                                </li>
                            @endforeach
                        </ul>
                        @if ($g['trip_cost'] > 0)
                            <p class="mt-2 text-right text-xs text-stone-400">+ ongkos {{ rp($g['trip_cost']) }}</p>
                        @endif
                    </div>
                @endforeach

                {{-- Barang belum ada harga --}}
                @if ($plan['unpriced']->isNotEmpty())
                    <div class="card border-amber-100 bg-amber-50/50">
                        <h3 class="font-semibold text-amber-900">Belum ada data harga</h3>
                        <p class="text-xs text-amber-800">Isi harga lewat halaman Harga atau catat sekali belanja — nanti otomatis ikut direkomendasikan.</p>
                        <ul class="mt-2 space-y-0.5 text-sm text-amber-900">
                            @foreach ($plan['unpriced'] as $u)
                                <li>• {{ $u['product']->name }} × {{ qty($u['qty']) }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            @endif
        </section>
    </div>
</div>
