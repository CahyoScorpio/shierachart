<div class="space-y-4">
    <h1 class="h-page">Harga & Promo</h1>

    <section class="card space-y-3">
        <form wire:submit="searchBank">
            <label class="label" for="bankQuery">Mau beli apa? Cari di mana paling murah</label>
            <div class="flex gap-2">
                <input id="bankQuery" type="search" wire:model.live.debounce.400ms="bankQuery" class="input" placeholder="mis. minyak goreng 2 L, susu uht, sabun cuci piring" autocomplete="off">
                <button class="btn shrink-0" wire:loading.attr="disabled" wire:target="searchBank">
                    <span wire:loading.remove wire:target="searchBank">Cari</span>
                    <span wire:loading wire:target="searchBank">Mencari…</span>
                </button>
            </div>
            <p class="mt-1 text-xs text-stone-500">Dari semua harga yang pernah diambil dari situs toko. Tekan Cari untuk sekalian mengecek langsung ke Tip Top.</p>
        </form>

        @if ($bank)
            @php $top = $bank['stores']->first(); @endphp
            @if (! $top)
                <p class="text-sm text-stone-500">Belum ada harga untuk "{{ $bankQuery }}". Tekan Cari untuk mengecek Tip Top, atau coba kata yang lebih umum.</p>
            @else
                @php $best = $top['offers']->first(); @endphp
                <div class="rounded-lg border border-teal-200 bg-teal-50 p-3 text-sm">
                    <p class="font-medium text-teal-900">Beli di {{ $top['store']->name }}</p>
                    <p class="text-teal-800">
                        {{ $best['name'] }} — <span class="money font-medium">{{ rp($best['price']) }}</span>
                        @if ($best['unit_price']) <span class="text-xs">({{ rp($best['unit_price']) }}/{{ $bank['unit_label'] }})</span> @endif
                        @if ($best['is_promo']) <span class="badge ml-1 bg-amber-100 text-amber-800">Promo</span> @endif
                    </p>
                    @if ($bank['stores']->count() < 2)
                        <p class="mt-1 text-xs text-teal-700">Baru satu toko yang punya data barang ini.</p>
                    @endif
                </div>

                <div class="divide-y divide-stone-100">
                    @foreach ($bank['stores'] as $i => $row)
                        <div class="py-2">
                            <p class="text-sm font-medium">
                                {{ $row['store']->name }}
                                @if ($i === 0)<span class="badge ml-1 bg-teal-100 text-teal-800">Termurah</span>@endif
                            </p>
                            <ul class="mt-1 space-y-1">
                                @foreach ($row['offers'] as $offer)
                                    <li class="flex flex-wrap items-baseline justify-between gap-x-3 text-sm">
                                        <span class="text-stone-700">{{ $offer['name'] }}</span>
                                        <span class="money whitespace-nowrap">
                                            <span class="font-medium">{{ rp($offer['price']) }}</span>
                                            @if ($offer['normal_price'])<span class="ml-1 text-xs text-stone-400 line-through">{{ rp($offer['normal_price']) }}</span>@endif
                                            @if ($offer['unit_price'])<span class="ml-1 text-xs text-stone-500">{{ rp($offer['unit_price']) }}/{{ $bank['unit_label'] }}</span>@endif
                                        </span>
                                        <span class="w-full text-xs text-stone-500">
                                            @if ($offer['is_promo'])<span class="text-amber-700">Promo</span>@if ($offer['valid_until']) s/d {{ $offer['valid_until']->translatedFormat('j M') }}@endif · @endif
                                            dilihat {{ $offer['seen_at']->diffForHumans() }}
                                        </span>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @endforeach
                </div>
                @if ($bank['basis'] === 'unit')
                    <p class="text-xs text-stone-500">Dibandingkan per {{ $bank['unit_label'] }} supaya kemasan beda ukuran adil. Sebut ukurannya (mis. "2 L") untuk membandingkan kemasan yang sama saja.</p>
                @endif
            @endif
        @endif
    </section>

    <section class="card space-y-4">
        <div>
            <label class="label" for="product">Bandingkan harga</label>
            <select id="product" wire:model.live="productId" class="input">
                @foreach ($products as $p)
                    <option value="{{ $p->id }}">{{ $p->name }}</option>
                @endforeach
            </select>
        </div>

        @if ($product)
            <div class="overflow-x-auto">
                <table class="table-x">
                    <thead><tr><th>Toko</th><th>Harga / {{ $product->unit }}</th><th>Selisih dari biasa</th><th>Sumber</th></tr></thead>
                    <tbody>
                        @forelse ($comparison as $i => $row)
                            <tr>
                                <td>
                                    {{ $row['store']->name }}
                                    @if ($i === 0)<span class="badge ml-1 bg-teal-100 text-teal-800">Termurah</span>@endif
                                    @if ($row['is_promo'])<span class="badge ml-1 bg-amber-100 text-amber-800">Promo</span>@endif
                                </td>
                                <td class="money font-medium">
                                    {{ rp($row['price']) }}
                                    @if ($row['normal_price'])<span class="ml-1 text-xs text-stone-400 line-through">{{ rp($row['normal_price']) }}</span>@endif
                                </td>
                                <td class="money">
                                    @if ($reference)
                                        @php $diff = $reference - $row['price']; @endphp
                                        <span @class(['text-teal-700' => $diff > 0, 'text-red-600' => $diff < 0, 'text-stone-500' => $diff === 0])>
                                            {{ $diff > 0 ? 'hemat '.rp($diff) : ($diff < 0 ? 'lebih mahal '.rp(-$diff) : 'sama') }}
                                        </span>
                                    @else — @endif
                                </td>
                                <td class="text-xs text-stone-500">
                                    {{ ['manual' => 'Input manual', 'scraper' => 'Situs toko', 'struk' => 'Struk belanja'][$row['source']] ?? $row['source'] }}
                                    · {{ $row['observed_at']->diffForHumans() }}
                                    @if ($row['valid_until']) · s/d {{ $row['valid_until']->translatedFormat('j M') }} @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="text-stone-500">Belum ada data harga yang masih berlaku.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($reference)
                <p class="text-xs text-stone-500">Harga biasa (rata-rata 3 pembelian terakhir): <span class="money font-medium">{{ rp($reference) }}</span></p>
            @endif

            <form wire:submit="savePrice" class="grid grid-cols-2 gap-3 border-t border-stone-100 pt-4 sm:grid-cols-5">
                <p class="col-span-2 text-sm font-medium sm:col-span-5">Tambah harga {{ $product->name }} (per {{ $product->unit }})</p>
                <div class="col-span-2 sm:col-span-1">
                    <label class="label">Toko</label>
                    <select wire:model="formStoreId" class="input">
                        <option value="">Pilih…</option>
                        @foreach ($stores as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach
                    </select>
                    @error('formStoreId') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="label">Harga</label>
                    <x-rupiah model="formPrice" />
                    @error('formPrice') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="label">Harga normal <span class="text-stone-400">(kalau promo)</span></label>
                    <x-rupiah model="formNormalPrice" />
                    @error('formNormalPrice') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="label">Promo s/d</label>
                    <input type="date" wire:model="formValidUntil" class="input">
                    @error('formValidUntil') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                </div>
                <div class="flex items-end"><button class="btn w-full">Simpan</button></div>
            </form>
        @endif
    </section>

    <section class="card">
        <div class="flex items-center justify-between">
            <div class="flex flex-wrap items-center gap-2">
                <h2 class="h-card mb-0">Ambil dari situs toko</h2>
                <button type="button" wire:click="scrapeAll" wire:loading.attr="disabled" wire:target="scrapeAll" class="btn text-xs">
                    <span wire:loading.remove wire:target="scrapeAll">Ambil semua</span>
                    <span wire:loading wire:target="scrapeAll">Memulai…</span>
                </button>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                @if ($unmatched > 0)
                    <a href="{{ route('harga.cocokkan') }}" wire:navigate class="badge bg-amber-100 text-amber-800 hover:bg-amber-200">{{ $unmatched }} barang perlu dicocokkan →</a>
                @else
                    <a href="{{ route('harga.cocokkan') }}" wire:navigate class="text-sm text-teal-700 hover:underline">Pencocokan barang</a>
                @endif
                <button type="button" wire:click="$toggle('showStoreForm')" class="btn-ghost text-xs" aria-expanded="{{ $showStoreForm ? 'true' : 'false' }}">
                    {{ $showStoreForm ? 'Batal' : '+ Tambah toko' }}
                </button>
            </div>
        </div>

        @if ($showStoreForm)
            <form wire:submit="addStore" class="mt-3 grid grid-cols-2 gap-3 rounded-lg border border-stone-200 bg-stone-50 p-3 sm:grid-cols-6">
                <div class="col-span-2">
                    <label class="label" for="newStoreName">Nama toko</label>
                    <input id="newStoreName" type="text" wire:model="newStoreName" list="manualStores" class="input" placeholder="mis. Alfamart" autofocus>
                    <datalist id="manualStores">@foreach ($manualStoreNames as $n)<option value="{{ $n }}">@endforeach</datalist>
                    @error('newStoreName') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                </div>
                <div class="col-span-2 sm:col-span-1">
                    <label class="label" for="newStoreType">Jenis</label>
                    <select id="newStoreType" wire:model="newStoreType" class="input">
                        @foreach (\App\Livewire\Harga::STORE_TYPES as $t)<option value="{{ $t }}">{{ ucfirst($t) }}</option>@endforeach
                    </select>
                </div>
                <div class="col-span-2 sm:col-span-3">
                    <label class="label" for="newStoreUrl">URL halaman harga/promo <span class="text-stone-400">(opsional)</span></label>
                    <input id="newStoreUrl" type="url" wire:model="newStoreUrl" class="input" placeholder="https://toko.example/promo" inputmode="url">
                    @error('newStoreUrl') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                </div>
                <p class="col-span-2 text-xs text-stone-500 sm:col-span-5">Harga dibaca dari data produk di halaman itu. Kosongkan URL kalau harganya mau diisi manual. Nama toko yang sudah ada akan dipasangi URL.</p>
                <div class="col-span-2 flex items-end sm:col-span-1">
                    <button class="btn w-full" wire:loading.attr="disabled" wire:target="addStore">Simpan toko</button>
                </div>
            </form>
        @endif
        <div class="mt-3 divide-y divide-stone-100">
            @foreach ($scraperStores as $s)
                <div class="flex flex-wrap items-center justify-between gap-2 py-2 text-sm">
                    <div>
                        <p class="font-medium">{{ $s->name }}</p>
                        <p class="text-xs text-stone-500">
                            @if (! $s->lastRun) Belum pernah diambil
                            @elseif ($s->lastRun->status === 'ok') {{ $s->lastRun->items_found }} barang, {{ $s->lastRun->items_matched }} cocok · {{ $s->lastRun->ran_at->diffForHumans() }}
                            @elseif ($s->lastRun->status === 'catalog_only') Katalog gambar ({{ count($s->catalog_images ?? []) }} halaman) · {{ $s->lastRun->ran_at->diffForHumans() }}
                            @else <span class="text-red-600">Gagal: {{ \Illuminate\Support\Str::limit($s->lastRun->error, 80) }}</span>
                            @endif
                        </p>
                    </div>
                    <div class="flex items-center gap-2">
                        @if ($s->scraper_key === \App\Scrapers\ScraperRegistry::URL)
                            <a href="{{ $s->url }}" target="_blank" rel="noopener noreferrer" class="max-w-48 truncate text-xs text-stone-500 hover:underline" title="{{ $s->url }}">{{ parse_url($s->url, PHP_URL_HOST) }}</a>
                            <button wire:click="removeStoreUrl({{ $s->id }})" wire:confirm="Berhenti mengambil harga {{ $s->name }} dari situsnya?" class="text-xs text-stone-500 hover:text-red-600">Lepas URL</button>
                        @endif
                        <button wire:click="scrape({{ $s->id }})" class="btn-ghost text-xs">Ambil sekarang</button>
                    </div>
                </div>
            @endforeach
        </div>
        <p class="mt-2 text-xs text-stone-500">Otomatis diambil lagi selama jadwal (cron) berjalan, kalau datanya sudah lebih dari {{ config('belanja.scraper.refresh_hours') }} jam; yang gagal dicoba ulang {{ config('belanja.scraper.retry_minutes') / 60 }} jam kemudian. Toko tanpa situs (mis. Grosir Lokal) diisi manual di atas.</p>
    </section>

    @foreach ($catalogStores as $s)
        <section class="card">
            <div class="flex items-center justify-between">
                <h2 class="h-card mb-0">Katalog promo {{ $s->name }}</h2>
                <button wire:click="$set('showCatalogOf', {{ $showCatalogOf === $s->id ? 'null' : $s->id }})" class="text-sm text-teal-700 hover:underline">
                    {{ $showCatalogOf === $s->id ? 'Tutup' : 'Lihat '.count($s->catalog_images).' halaman' }}
                </button>
            </div>
            @if ($showCatalogOf === $s->id)
                <p class="mt-2 text-xs text-stone-500">Promo di katalog ini berupa gambar. Lihat harganya, lalu isi lewat form "Tambah harga" di atas.</p>
                <div class="mt-3 grid grid-cols-2 gap-2 sm:grid-cols-3">
                    @foreach ($s->catalog_images as $img)
                        <a href="{{ $img }}" target="_blank" rel="noopener noreferrer" class="block overflow-hidden rounded-lg border border-stone-200">
                            <img src="{{ $img }}" loading="lazy" alt="Halaman katalog {{ $s->name }}" class="w-full" referrerpolicy="no-referrer">
                        </a>
                    @endforeach
                </div>
            @endif
        </section>
    @endforeach
</div>
