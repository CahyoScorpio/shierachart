<div class="space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h1 class="h-page mb-0">Rencana Belanja</h1>
        <div class="flex items-center gap-2 print:hidden">
            <button type="button" wire:click="fillFromNeeds" wire:confirm="Ganti daftar rutin dengan hitungan kebutuhan rumah?" wire:loading.attr="disabled" class="btn-ghost text-sm">↻ Isi dari kebutuhan rumah</button>
            <button onclick="window.print()" class="btn-ghost text-sm">Cetak / PDF</button>
        </div>
    </div>
    <p class="-mt-2 text-sm text-stone-500">Daftar ini tersimpan sebagai belanja rutin — bulan depan tinggal tambah yang mau dibeli. Tiap barang otomatis dicarikan toko termurah, atau pilih sendiri mau beli di mana.</p>

    <div class="grid gap-4 lg:grid-cols-2">
        {{-- Input bebas --}}
        <section class="card space-y-3 print:hidden">
            <h2 class="h-card">Mau beli apa?</h2>

            <div class="flex items-end gap-2">
                <div class="flex-1">
                    <label class="label" for="newName">Nama barang</label>
                    <input id="newName" type="text" list="product-names" autocomplete="off"
                        wire:model="newName" wire:keydown.enter.prevent="addByName"
                        placeholder="mis. beras, minyak goreng…" class="input">
                    <datalist id="product-names">
                        @foreach ($products as $p)<option value="{{ $p->name }}"></option>@endforeach
                    </datalist>
                </div>
                <div class="w-20">
                    <label class="label" for="newQty">Jumlah</label>
                    <input id="newQty" type="number" step="0.01" min="0.01" inputmode="decimal"
                        wire:model="newQty" wire:keydown.enter.prevent="addByName" class="input">
                </div>
                <button type="button" wire:click="addByName" class="btn">Tambah</button>
            </div>
            @error('newName') <p class="-mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
            @error('newQty') <p class="-mt-1 text-xs text-red-600">{{ $message }}</p> @enderror

            @if ($items)
                <ul class="divide-y divide-stone-100 border-t border-stone-100 pt-1">
                    @foreach ($items as $i => $item)
                        @php $prod = $productsById[(int) $item['product_id']] ?? null; @endphp
                        <li wire:key="row-{{ $i }}-{{ $item['product_id'] }}" class="flex flex-wrap items-center justify-between gap-x-2 gap-y-1 py-2">
                            <div class="min-w-0 flex-1">
                                <span class="block truncate text-sm">{{ $prod?->name ?? 'Barang #'.$item['product_id'] }}</span>
                                <label class="sr-only" for="store-{{ $i }}">Beli di</label>
                                <select id="store-{{ $i }}" wire:model.live="items.{{ $i }}.store_id"
                                    class="mt-0.5 max-w-full rounded border-0 bg-transparent py-0 pl-0 pr-6 text-xs text-stone-500 focus:ring-1 focus:ring-teal-500">
                                    <option value="">Beli di: otomatis termurah</option>
                                    @foreach ($stores as $s)<option value="{{ $s->id }}">Beli di: {{ $s->name }}</option>@endforeach
                                </select>
                            </div>
                            <div class="inline-flex items-center rounded border border-stone-300">
                                <button type="button" wire:click="bump({{ $i }}, -1)" class="px-2 py-0.5 leading-none text-stone-600 hover:bg-stone-100" aria-label="Kurangi">−</button>
                                <input type="number" step="0.01" min="0" inputmode="decimal"
                                    wire:model.live.debounce.500ms="items.{{ $i }}.qty"
                                    class="w-12 border-x border-stone-300 bg-transparent py-0.5 text-center text-sm tabular-nums focus:outline-none">
                                <button type="button" wire:click="bump({{ $i }}, 1)" class="px-2 py-0.5 leading-none text-stone-600 hover:bg-stone-100" aria-label="Tambah">+</button>
                            </div>
                            <span class="w-10 shrink-0 text-xs text-stone-400">{{ $prod?->unit }}</span>
                            <button type="button" wire:click="removeItem({{ $i }})" class="px-1 text-red-500 hover:text-red-700" aria-label="Hapus">✕</button>
                        </li>
                    @endforeach
                </ul>
                <div class="text-right">
                    <button type="button" wire:click="clear" wire:confirm="Kosongkan seluruh daftar belanja rutin?" class="text-xs text-stone-400 hover:text-red-600">Kosongkan daftar</button>
                </div>
            @else
                <p class="py-6 text-center text-sm text-stone-400">Daftar masih kosong. Ketik barang di atas, atau klik “Isi dari kebutuhan rumah”.</p>
            @endif
        </section>

        {{-- Hasil: termurah beli di mana --}}
        <section class="space-y-4">
            @if ($plan['groups']->isEmpty() && $plan['unpriced']->isEmpty())
                <div class="card text-sm text-stone-500">Tambahkan barang di sebelah kiri — hasilnya “beli termurah di mana” muncul di sini.</div>
            @else
                @if ($plan['groups']->isNotEmpty())
                    <div class="card border-teal-100 bg-teal-50/60">
                        <h2 class="h-card text-teal-900">Kesimpulan: beli di mana</h2>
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
                        @if ($budgetTotal > 0)
                            @php $sisa = $budgetTotal - $plan['grand_total']; @endphp
                            <p class="mt-2 border-t border-teal-100 pt-2 text-center text-xs {{ $sisa < 0 ? 'text-red-600' : 'text-teal-700' }}">
                                Anggaran {{ bulan($month) }} {{ rp($budgetTotal) }} · {{ $sisa < 0 ? 'lewat '.rp(-$sisa) : 'sisa '.rp($sisa) }}
                            </p>
                        @endif
                    </div>
                @endif

                @foreach ($plan['groups'] as $g)
                    <div wire:key="store-{{ $g['store']->id }}" class="card break-inside-avoid">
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
                                            @if ($line['is_promo'])<span class="ml-1 rounded bg-rose-100 px-1 text-xs text-rose-700">promo{{ $line['valid_until'] ? ' s/d '.$line['valid_until']->translatedFormat('j M') : '' }}</span>@endif
                                            @if ($line['source'] === 'acuan')<span class="ml-1 text-xs text-stone-400">(perkiraan)</span>@endif
                                            <span class="block text-xs text-stone-400">
                                                {{ rp($line['unit_price']) }}/{{ $line['product']->unit }}@if ($line['pinned']) · pilihanmu @elseif ($line['alt_count'] > 0) · termurah dari {{ $line['alt_count'] + 1 }} toko @endif
                                            </span>
                                            @if ($line['is_promo'] && $line['valid_until'] && $line['valid_until']->lt($monthStart))
                                                <span class="block text-xs text-amber-700">Promonya habis {{ $line['valid_until']->translatedFormat('j M') }} — kalau belanja {{ bulan($month) }}, siapkan harga normal {{ $line['normal_price'] ? rp($line['normal_price']) : '' }}</span>
                                            @endif
                                            @if ($line['cheaper'])
                                                <span class="block text-xs text-amber-700">Di {{ $line['cheaper']['store']->name }} lebih murah: {{ rp($line['cheaper']['price']) }}/{{ $line['product']->unit }}</span>
                                            @endif
                                            @if ($line['offer_name'])
                                                <span class="block text-xs text-stone-500">{{ $line['offer_name'] }}</span>
                                            @endif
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
