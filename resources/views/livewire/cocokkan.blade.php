<div class="space-y-4">
    <div>
        <a href="{{ route('harga') }}" wire:navigate class="text-sm text-teal-700 hover:underline">← Harga & Promo</a>
        <h1 class="h-page mt-1">Cocokkan Barang Toko</h1>
        <p class="text-sm text-stone-500">Barang dari situs toko perlu dihubungkan sekali ke barang di daftar kamu. Isi <b>kemasan</b> = berapa unit barang kamu dalam 1 barang toko (mis. barang kamu "Telur" per kg, toko jual 1 tray 1,5 kg → 1,5). Setelah itu harganya masuk otomatis.</p>
    </div>

    <div class="flex flex-wrap gap-2">
        <input type="search" wire:model.live.debounce.400ms="search" placeholder="Cari nama barang toko…" class="input max-w-xs">
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" wire:model.live="showMatched"> Tampilkan yang sudah cocok</label>
        <button wire:click="autoMatch" wire:loading.attr="disabled" wire:target="autoMatch" class="btn-ghost ml-auto text-sm" title="Cocokkan barang yang nama & ukuran kemasannya jelas (mis. &quot;Beras Ramos 5Kg&quot; → Beras 5 kg)">Cocokkan otomatis</button>
    </div>

    <div class="space-y-2">
        @forelse ($aliases as $alias)
            <div wire:key="a-{{ $alias->id }}" class="card p-3">
                <div class="flex flex-wrap items-start justify-between gap-2">
                    <div>
                        <p class="text-sm font-medium">{{ $alias->raw_name }}</p>
                        <p class="text-xs text-stone-500">{{ $alias->store->name }} ·
                            <span class="money">{{ rp($alias->last_price) }}</span>
                            @if ($alias->last_normal_price)<span class="money line-through">{{ rp($alias->last_normal_price) }}</span> <span class="badge bg-amber-100 text-amber-800">Promo</span>@endif
                        </p>
                    </div>
                    @if ($alias->product)
                        <div class="text-right text-sm">
                            → {{ $alias->product->name }} <span class="text-stone-400">(× {{ qty($alias->qty_factor) }} {{ $alias->product->unit }})</span>
                            @if ($alias->auto_matched)<span class="badge ml-1 bg-sky-100 text-sky-800" title="Dicocokkan sistem; klik Lepas kalau salah">otomatis</span>@endif
                            <button wire:click="unmatch({{ $alias->id }})" class="ml-2 text-xs text-red-600 hover:underline">Lepas</button>
                        </div>
                    @endif
                </div>
                @unless ($alias->product)
                    <div class="mt-2 grid grid-cols-12 gap-2">
                        <select wire:model="choice.{{ $alias->id }}.product_id" class="input col-span-12 sm:col-span-6" aria-label="Barang yang cocok">
                            <option value="">Pilih barang…</option>
                            @foreach ($products as $p)<option value="{{ $p->id }}">{{ $p->name }} ({{ $p->unit }})</option>@endforeach
                        </select>
                        <input type="number" step="0.001" min="0" wire:model="choice.{{ $alias->id }}.qty_factor" class="input col-span-4 sm:col-span-2" aria-label="Kemasan">
                        <button wire:click="match({{ $alias->id }})" class="btn col-span-5 sm:col-span-2">Cocokkan</button>
                        <button wire:click="ignore({{ $alias->id }})" class="btn-ghost col-span-3 sm:col-span-2">Abaikan</button>
                    </div>
                    @error("choice.{$alias->id}") <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                @endunless
            </div>
        @empty
            <p class="card text-sm text-stone-500">Tidak ada barang. Jalankan "Ambil sekarang" di halaman Harga.</p>
        @endforelse
    </div>

    {{ $aliases->links() }}
</div>
