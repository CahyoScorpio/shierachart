@php $err = fn ($k) => $errors->has($k) ? '<p class="mt-1 text-xs text-red-600">'.e($errors->first($k)).'</p>' : ''; @endphp
<div class="space-y-4">
    <h1 class="h-page">Pengaturan</h1>

    <div class="flex gap-1 overflow-x-auto rounded-lg bg-stone-100 p-1 text-sm">
        @foreach (['anggaran' => 'Anggaran', 'biaya' => 'Biaya tetap', 'toko' => 'Toko', 'barang' => 'Barang', 'tujuan' => 'Tujuan hemat'] as $key => $label)
            <button wire:click="$set('tab', '{{ $key }}')" @class(['whitespace-nowrap rounded-md px-3 py-1.5', 'bg-white font-medium shadow-sm' => $tab === $key, 'text-stone-600' => $tab !== $key])>{{ $label }}</button>
        @endforeach
    </div>

    @if ($tab === 'anggaran')
        <form wire:submit="saveBudgets" class="space-y-3">
            @foreach ($months as $m)
                <section class="card" wire:key="b-{{ $m }}">
                    <h2 class="font-semibold">{{ bulan($m) }}</h2>
                    <div class="mt-2 grid gap-2 sm:grid-cols-2">
                        <div>
                            <label class="label">Total anggaran</label>
                            <x-rupiah model="budgetTotals.{{ $m }}" />
                            {!! $err("budgetTotals.$m") !!}
                        </div>
                    </div>
                    <div class="mt-3 grid gap-2 sm:grid-cols-3">
                        @foreach ($budgetModels[$m]->fixedExpenses as $f)
                            <div>
                                <label class="label">{{ $f->name }}</label>
                                <x-rupiah model="monthFixed.{{ $f->id }}" />
                            </div>
                        @endforeach
                    </div>
                </section>
            @endforeach
            <p class="text-xs text-stone-500">Bulan yang belum diatur otomatis memakai angka bulan sebelumnya. Mengubah biaya tetap di sini hanya untuk bulan itu.</p>
            <button class="btn">Simpan anggaran</button>
        </form>
    @endif

    @if ($tab === 'biaya')
        <section class="card space-y-3">
            <p class="text-sm text-stone-500">Biaya rutin yang dipotong dari anggaran sebelum belanja harian. Perubahan berlaku mulai bulan ini; bulan lalu tidak berubah.</p>
            <form wire:submit="saveFixed" class="space-y-2">
                @foreach ($fixed as $id => $f)
                    <div wire:key="f-{{ $id }}" class="grid grid-cols-12 items-center gap-2">
                        <input type="text" wire:model="fixed.{{ $id }}.name" class="input col-span-6" aria-label="Nama biaya">
                        <x-rupiah model="fixed.{{ $id }}.amount" wrap="col-span-4" aria-label="Jumlah" />
                        <label class="col-span-2 flex items-center gap-1 text-xs"><input type="checkbox" wire:model="fixed.{{ $id }}.active"> Aktif</label>
                    </div>
                @endforeach
                <button class="btn">Simpan</button>
            </form>
            <form wire:submit="addFixed" class="grid grid-cols-12 gap-2 border-t border-stone-100 pt-3">
                <input type="text" wire:model="newFixed.name" placeholder="mis. Listrik" class="input col-span-6">
                <x-rupiah model="newFixed.amount" wrap="col-span-4" placeholder="Jumlah" />
                <button class="btn-ghost col-span-2">Tambah</button>
                <div class="col-span-12">{!! $err('newFixed.name') !!}{!! $err('newFixed.amount') !!}</div>
            </form>
        </section>
    @endif

    @if ($tab === 'toko')
        <section class="card space-y-3">
            <p class="text-sm text-stone-500"><b>Ongkos</b> = bensin + parkir sekali ke toko itu. Dipakai untuk menilai apakah toko murah yang jauh masih lebih hemat.</p>
            <form wire:submit="saveStores" class="space-y-2">
                @foreach ($stores as $id => $s)
                    <div wire:key="st-{{ $id }}" class="grid grid-cols-12 items-center gap-2">
                        <input type="text" wire:model="stores.{{ $id }}.name" class="input col-span-12 sm:col-span-4" aria-label="Nama toko">
                        <select wire:model="stores.{{ $id }}.type" class="input col-span-5 sm:col-span-3" aria-label="Jenis">
                            @foreach (['supermarket', 'grosir', 'minimarket', 'online', 'pasar', 'lainnya'] as $t)<option value="{{ $t }}">{{ ucfirst($t) }}</option>@endforeach
                        </select>
                        <x-rupiah model="stores.{{ $id }}.trip_cost" wrap="col-span-4 sm:col-span-3" aria-label="Ongkos" />
                        <label class="col-span-3 flex items-center gap-1 text-xs sm:col-span-2"><input type="checkbox" wire:model="stores.{{ $id }}.active"> Aktif</label>
                    </div>
                @endforeach
                <button class="btn">Simpan</button>
            </form>
            <form wire:submit="addStore" class="grid grid-cols-12 gap-2 border-t border-stone-100 pt-3">
                <input type="text" wire:model="newStore.name" placeholder="Nama toko baru" class="input col-span-12 sm:col-span-4">
                <select wire:model="newStore.type" class="input col-span-5 sm:col-span-3">
                    @foreach (['supermarket', 'grosir', 'minimarket', 'online', 'pasar', 'lainnya'] as $t)<option value="{{ $t }}">{{ ucfirst($t) }}</option>@endforeach
                </select>
                <x-rupiah model="newStore.trip_cost" wrap="col-span-4 sm:col-span-3" placeholder="Ongkos" />
                <button class="btn-ghost col-span-3 sm:col-span-2">Tambah</button>
                <div class="col-span-12">{!! $err('newStore.name') !!}</div>
            </form>
        </section>
    @endif

    @if ($tab === 'tujuan')
        <section class="card space-y-3">
            <p class="text-sm text-stone-500">Ke mana uang hasil hemat dialokasikan.</p>
            <ul class="divide-y divide-stone-100 text-sm">
                @foreach ($goals as $g)
                    <li class="flex justify-between py-2">{{ $g->name }} <button wire:click="deleteGoal({{ $g->id }})" wire:confirm="Hapus {{ $g->name }}?" class="text-xs text-red-600 hover:underline">Hapus</button></li>
                @endforeach
            </ul>
            <form wire:submit="addGoal" class="flex gap-2">
                <input type="text" wire:model="newGoal" placeholder="mis. Liburan" class="input">
                <button class="btn-ghost">Tambah</button>
            </form>
            {!! $err('newGoal') !!}
        </section>
    @endif
</div>
