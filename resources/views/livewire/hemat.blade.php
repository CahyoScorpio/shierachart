<div class="space-y-4">
    <h1 class="h-page">Penghematan</h1>

    <div class="grid grid-cols-2 gap-3 sm:grid-cols-3">
        <div class="card col-span-2 sm:col-span-1">
            <p class="text-xs text-stone-500">Hemat {{ bulan($month) }}</p>
            <p @class(['money mt-1 text-2xl font-semibold', 'text-teal-700' => $realized >= 0, 'text-red-600' => $realized < 0])>{{ rp($realized) }}</p>
            <p class="mt-1 text-xs text-stone-500">Dibanding harga biasa tiap barang</p>
        </div>
        <div class="card">
            <p class="text-xs text-stone-500">Sudah dialokasikan</p>
            <p class="money mt-1 text-2xl font-semibold">{{ rp($allocated) }}</p>
        </div>
        <div class="card">
            <p class="text-xs text-stone-500">Bisa dipakai untuk kebutuhan lain</p>
            <p class="money mt-1 text-2xl font-semibold text-teal-700">{{ rp($unallocated) }}</p>
        </div>
    </div>

    <section class="card">
        <h2 class="h-card">Peluang hemat per barang</h2>
        <p class="mb-3 text-xs text-stone-500">Harga biasa = rata-rata yang kamu bayar 3 kali terakhir. Hemat per bulan = selisih × kebutuhan sebulan.</p>
        <ul class="divide-y divide-stone-100">
            @forelse ($opportunities as $o)
                <li class="flex items-start justify-between gap-3 py-3 text-sm">
                    <div class="min-w-0">
                        <p class="font-medium">{{ $o['product']->name }}</p>
                        <p class="text-xs text-stone-600">
                            Biasa <span class="money">{{ rp($o['reference_price']) }}</span> →
                            <span class="money font-medium">{{ rp($o['best']['price']) }}</span> di {{ $o['best']['store']->name }}@if($o['best']['is_promo']) <span class="badge bg-amber-100 text-amber-800">promo</span>@endif
                        </p>
                        <p class="text-xs text-stone-500">Hemat <span class="money">{{ rp($o['saving_per_unit']) }}</span>/{{ $o['product']->unit }} × butuh ±{{ qty($o['monthly_need']) }}/bulan{{ $o['needs_estimated'] ? ' (perkiraan)' : '' }}</p>
                        @if ($o['other_store'] && $o['trip_cost'] > 0)
                            <p @class(['text-xs', 'text-stone-500' => $o['worth_it_alone'], 'text-amber-700' => ! $o['worth_it_alone']])>
                                Ongkos ke {{ $o['best']['store']->name }} {{ rp($o['trip_cost']) }}
                                {{ $o['worth_it_alone'] ? '· tetap untung' : '· untung kalau sekalian beli barang lain di sana' }}
                            </p>
                        @endif
                    </div>
                    <div class="shrink-0 text-right">
                        <p class="money font-semibold text-teal-700">{{ rp($o['saving_per_month']) }}</p>
                        <p class="text-xs text-stone-500">/bulan</p>
                    </div>
                </li>
            @empty
                <li class="py-2 text-sm text-stone-500">Belum ada peluang hemat. Tambah harga dari toko lain di halaman Harga.</li>
            @endforelse
        </ul>
    </section>

    <div class="grid gap-4 md:grid-cols-2">
        <section class="card">
            <h2 class="h-card">Alokasikan hemat</h2>
            <form wire:submit="allocate" class="space-y-3">
                <div class="grid grid-cols-2 gap-2">
                    <div>
                        <label class="label">Untuk</label>
                        <select wire:model="goalId" class="input">
                            @foreach ($goals as $g)<option value="{{ $g->id }}">{{ $g->name }}</option>@endforeach
                        </select>
                    </div>
                    <div>
                        <label class="label">Jumlah</label>
                        <x-rupiah model="amount" />
                    </div>
                </div>
                @error('amount') <p class="text-xs text-red-600">{{ $message }}</p> @enderror
                <input type="text" wire:model="note" placeholder="Catatan (opsional)" class="input">
                <button class="btn" @disabled($unallocated <= 0)>Alokasikan</button>
            </form>
            <ul class="mt-4 space-y-1 text-sm">
                @foreach ($allocations as $a)
                    <li class="flex justify-between gap-2">
                        <span>{{ $a->goal->name }}@if($a->source === \App\Models\SavingsAllocation::SOURCE_SETORAN) <span class="rounded bg-stone-100 px-1 text-xs text-stone-600">uang luar</span>@endif @if($a->note) <span class="text-stone-400">· {{ $a->note }}</span>@endif</span>
                        <span class="money">{{ rp($a->amount) }} <button wire:click="deleteAllocation({{ $a->id }})" wire:confirm="Hapus alokasi ini?" class="ml-1 text-xs text-red-600" aria-label="Hapus">✕</button></span>
                    </li>
                @endforeach
            </ul>
            <div class="mt-4 border-t border-stone-100 pt-3 text-xs text-stone-500">
                Total terkumpul:
                @foreach ($goalTotals->filter(fn ($g) => $g->allocations_sum_amount > 0) as $g)
                    <span class="mr-2">{{ $g->name }} <b class="money">{{ rp($g->allocations_sum_amount) }}</b></span>
                @endforeach
            </div>
        </section>

        <section class="card">
            <h2 class="h-card">Tren hemat 6 bulan</h2>
            <div class="space-y-2">
                @foreach ($history as $h)
                    <div class="grid grid-cols-[5rem_1fr_6.5rem] items-center gap-2 text-sm">
                        <span class="text-stone-500">{{ \Illuminate\Support\Str::of(bulan($h['month']))->before(' ')->substr(0, 3) }}</span>
                        <div class="h-3 rounded bg-stone-100">
                            <div @class(['h-3 rounded', 'bg-teal-600' => $h['saved'] >= 0, 'bg-red-400' => $h['saved'] < 0]) style="width: {{ round(abs($h['saved']) / $historyMax * 100) }}%"></div>
                        </div>
                        <span class="money text-right">{{ rp($h['saved']) }}</span>
                    </div>
                @endforeach
            </div>
        </section>
    </div>
</div>
