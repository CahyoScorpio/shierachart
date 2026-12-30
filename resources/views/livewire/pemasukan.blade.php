@php $err = fn ($k) => $errors->has($k) ? '<p class="mt-1 text-xs text-red-600">'.e($errors->first($k)).'</p>' : ''; @endphp
<div class="space-y-4">
    <div class="flex items-center justify-between gap-2">
        <h1 class="h-page mb-0">Pemasukan</h1>
        <div class="flex items-center gap-1 text-sm">
            <button wire:click="shiftMonth(-1)" class="btn-ghost" aria-label="Bulan sebelumnya">‹</button>
            <span class="min-w-32 text-center font-medium">{{ bulan($month) }}</span>
            <button wire:click="shiftMonth(1)" class="btn-ghost" aria-label="Bulan berikutnya">›</button>
        </div>
    </div>

    <x-rumah-ketutup :coverage="$coverage" :show-link="false" />

    <div class="grid gap-4 md:grid-cols-2">
        {{-- Tambah pemasukan --}}
        <section class="card">
            <h2 class="font-semibold">Catat pemasukan</h2>
            <p class="mt-1 text-sm text-stone-500">Untuk pemasukan yang tidak tetap: sampingan, honor, tunjangan. Penggantian bensin/tol juga dicatat di sini tapi tidak dihitung pemasukan.</p>
            <form wire:submit="addIncome" class="mt-3 grid gap-2 sm:grid-cols-2">
                <div class="sm:col-span-2">
                    <label class="label" for="inc-name">Nama</label>
                    <input id="inc-name" type="text" wire:model="form.name" class="input" placeholder="mis. Proyek website sekolah">
                    {!! $err('form.name') !!}
                </div>
                <div>
                    <label class="label" for="inc-amount">Jumlah</label>
                    <x-rupiah model="form.amount" id="inc-amount" placeholder="0" />
                    {!! $err('form.amount') !!}
                </div>
                <div>
                    <label class="label" for="inc-kind">Jenis</label>
                    <select id="inc-kind" wire:model="form.kind" class="input">
                        @foreach (\App\Models\Income::KINDS as $key => $label)
                            <option value="{{ $key }}">{{ $label }}</option>
                        @endforeach
                    </select>
                    {!! $err('form.kind') !!}
                </div>
                <div>
                    <label class="label" for="inc-date">Tanggal diterima</label>
                    <input id="inc-date" type="date" wire:model="form.received_on" class="input">
                    {!! $err('form.received_on') !!}
                </div>
                <div>
                    <label class="label" for="inc-note">Catatan</label>
                    <input id="inc-note" type="text" wire:model="form.note" class="input" placeholder="opsional">
                </div>
                <div class="sm:col-span-2"><button class="btn">Simpan pemasukan</button></div>
            </form>
        </section>

        {{-- Gaji bulanan --}}
        <section class="card">
            <h2 class="font-semibold">Gaji bulanan</h2>
            <p class="mt-1 text-sm text-stone-500">Dicatat otomatis tiap bulan begitu tanggal gajian lewat. Kalau bulan tertentu beda, ubah catatannya di daftar.</p>
            <form wire:submit="saveSalary" class="mt-3 grid gap-2 sm:grid-cols-2">
                <div>
                    <label class="label" for="salary">Gaji bersih</label>
                    <x-rupiah model="salary" id="salary" />
                    {!! $err('salary') !!}
                </div>
                <div>
                    <label class="label" for="payday">Tanggal gajian</label>
                    <input id="payday" type="number" min="1" max="28" inputmode="numeric" wire:model="payday" class="input">
                    {!! $err('payday') !!}
                </div>
                <div class="sm:col-span-2"><button class="btn">Simpan gaji</button></div>
            </form>
        </section>
    </div>

    {{-- Daftar bulan ini --}}
    <section class="card">
        <h2 class="font-semibold">Catatan {{ bulan($month) }}</h2>
        @forelse ($entries as $entry)
            <div class="flex items-center justify-between gap-3 border-b border-stone-100 py-2 last:border-0" wire:key="inc-{{ $entry->id }}">
                <div class="min-w-0">
                    <p class="truncate font-medium">{{ $entry->name }}</p>
                    <p class="text-xs text-stone-500">{{ $entry->received_on->locale('id')->translatedFormat('j M Y') }} · {{ \App\Models\Income::KINDS[$entry->kind] ?? $entry->kind }}@if ($entry->note) · {{ $entry->note }}@endif</p>
                </div>
                <div class="flex items-center gap-2">
                    <span @class(['money whitespace-nowrap font-medium', 'text-stone-400 line-through' => ! $entry->countsAsIncome()])>{{ rp($entry->amount) }}</span>
                    <button wire:click="deleteIncome({{ $entry->id }})" wire:confirm="Hapus catatan ini?" class="text-xs text-red-600 hover:underline">Hapus</button>
                </div>
            </div>
        @empty
            <p class="mt-2 text-sm text-stone-500">Belum ada pemasukan di bulan ini{{ $isCurrentMonth ? ' (gaji tercatat otomatis setelah tanggal gajian)' : '' }}.</p>
        @endforelse
    </section>

    {{-- Riwayat --}}
    <section class="card">
        <h2 class="font-semibold">Riwayat per bulan</h2>
        <div class="mt-3 space-y-2">
            @foreach ($history as $row)
                <div class="grid grid-cols-[6.5rem_1fr_auto] items-center gap-3 text-sm" wire:key="h-{{ $row['month'] }}">
                    <span class="text-stone-600">{{ \App\Services\BudgetService::monthStart($row['month'])->locale('id')->translatedFormat('M Y') }}</span>
                    <div class="h-2 overflow-hidden rounded-full bg-stone-100">
                        <div @class(['h-full rounded-full', 'bg-teal-600' => $row['gap'] === 0, 'bg-amber-500' => $row['gap'] > 0]) style="width: {{ $row['covered_pct'] }}%"></div>
                    </div>
                    <span class="money w-28 text-right">{{ $row['gap'] === 0 ? 'Ketutup' : '−'.rp($row['gap']) }}</span>
                </div>
            @endforeach
        </div>
    </section>
</div>
