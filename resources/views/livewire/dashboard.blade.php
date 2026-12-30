<div class="space-y-4">
    <div class="flex items-baseline justify-between">
        <h1 class="h-page mb-0">{{ bulan($month) }}</h1>
        <span class="text-sm text-stone-500">{{ $summary['days_left'] }} hari lagi</span>
    </div>

    @foreach ($failedScrapers as [$store, $run])
        <div class="rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900">
            Pengambilan harga <b>{{ $store->name }}</b> gagal ({{ $run->ran_at->diffForHumans() }}). Situsnya mungkin berubah; harga bisa diisi manual dulu.
        </div>
    @endforeach

    {{-- Anggaran --}}
    <section class="card">
        <div class="flex items-start justify-between gap-3">
            <div>
                <p class="text-xs text-stone-500">Sisa uang belanja</p>
                <p @class(['money text-3xl font-semibold', 'text-red-600' => $summary['remaining'] < 0, 'text-stone-900' => $summary['remaining'] >= 0])>{{ rp($summary['remaining']) }}</p>
                <p class="mt-1 text-sm text-stone-500">≈ <span class="money">{{ rp($summary['per_day']) }}</span> per hari</p>
            </div>
            <button wire:click="$toggle('editingBudget')" class="btn-ghost">Ubah anggaran</button>
        </div>

        @if ($editingBudget)
            <form wire:submit="saveBudget" class="mt-3 flex gap-2">
                <x-rupiah model="budgetTotal" aria-label="Total anggaran bulan ini" />
                <button class="btn">Simpan</button>
            </form>
            @error('budgetTotal') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
        @endif

        <div class="mt-4 h-2.5 overflow-hidden rounded-full bg-stone-100">
            <div @class(['h-full rounded-full', 'bg-teal-600' => $summary['used_pct'] < 85, 'bg-amber-500' => $summary['used_pct'] >= 85 && $summary['used_pct'] < 100, 'bg-red-500' => $summary['used_pct'] >= 100])
                 style="width: {{ $summary['used_pct'] }}%"></div>
        </div>
        <p class="mt-1 text-xs text-stone-500">Terpakai <span class="money">{{ rp($summary['spent']) }}</span> dari <span class="money">{{ rp($summary['shopping_budget']) }}</span> ({{ $summary['used_pct'] }}%)</p>

        <dl class="mt-4 grid grid-cols-1 gap-1 border-t border-stone-100 pt-3 text-sm sm:grid-cols-2">
            <div class="flex justify-between sm:col-span-2"><dt class="font-medium">Anggaran bulan ini</dt><dd class="money font-medium">{{ rp($summary['total']) }}</dd></div>
            @foreach ($summary['fixed_items'] as $fixed)
                <div class="flex justify-between text-stone-600 sm:col-span-2"><dt>− {{ $fixed->name }}</dt><dd class="money">{{ rp($fixed->amount) }}</dd></div>
            @endforeach
            <div class="flex justify-between border-t border-stone-100 pt-1 font-medium sm:col-span-2"><dt>Untuk kebutuhan sehari-hari</dt><dd class="money">{{ rp($summary['shopping_budget']) }}</dd></div>
        </dl>
    </section>

    <x-rumah-ketutup :coverage="$coverage" />

    <a href="{{ route('tips') }}" wire:navigate class="card flex items-center justify-between gap-3 transition hover:border-teal-300">
        <div>
            <p class="font-semibold">Mau belanja?</p>
            <p class="text-sm text-stone-500">Buka checklist tips hemat dari Jepang &amp; Eropa sebelum berangkat.</p>
        </div>
        <span class="text-teal-700">→</span>
    </a>

    {{-- Hemat --}}
    <div class="grid grid-cols-2 gap-3">
        <a href="{{ route('hemat') }}" wire:navigate class="card block hover:border-teal-300">
            <p class="text-xs text-stone-500">Sudah hemat bulan ini</p>
            <p @class(['money mt-1 text-xl font-semibold', 'text-teal-700' => $saved >= 0, 'text-red-600' => $saved < 0])>{{ rp($saved) }}</p>
            <p class="mt-1 text-xs text-stone-500">dibanding harga biasa</p>
        </a>
        <a href="{{ route('hemat') }}" wire:navigate class="card block hover:border-teal-300">
            <p class="text-xs text-stone-500">Potensi hemat</p>
            <p class="money mt-1 text-xl font-semibold text-amber-700">{{ rp($potential) }}</p>
            <p class="mt-1 text-xs text-stone-500">per bulan kalau pilih toko termurah</p>
        </a>
    </div>

    <div class="grid gap-4 md:grid-cols-2">
        <section class="card">
            <h2 class="h-card">Mau habis minggu ini</h2>
            @forelse ($runningOut as $row)
                <div class="flex items-center justify-between border-b border-stone-100 py-2 text-sm last:border-0">
                    <span>{{ $row['product']->name }}</span>
                    @if ($row['days_left'] === 0)
                        <span class="badge bg-red-100 text-red-700">Habis</span>
                    @else
                        <span class="badge bg-amber-100 text-amber-800">{{ $row['days_left'] }} hari lagi</span>
                    @endif
                </div>
            @empty
                <p class="text-sm text-stone-500">Belum ada. Data muncul setelah beberapa kali catat belanja.</p>
            @endforelse
            <a href="{{ route('stok') }}" wire:navigate class="mt-3 inline-block text-sm text-teal-700 hover:underline">Lihat semua stok →</a>
        </section>

        <section class="card">
            <h2 class="h-card">Promo terbaik</h2>
            @forelse ($promos as $promo)
                <div class="flex items-start justify-between gap-3 border-b border-stone-100 py-2 text-sm last:border-0">
                    <div>
                        <p>{{ $promo->product->name }}</p>
                        <p class="text-xs text-stone-500">{{ $promo->store->name }}@if($promo->valid_until) · s/d {{ $promo->valid_until->translatedFormat('j M') }}@endif</p>
                    </div>
                    <div class="text-right">
                        <p class="money font-medium">{{ rp($promo->price) }}</p>
                        @if ($promo->normal_price)<p class="money text-xs text-stone-400 line-through">{{ rp($promo->normal_price) }}</p>@endif
                    </div>
                </div>
            @empty
                <p class="text-sm text-stone-500">Belum ada promo. Ambil dari toko atau isi manual di halaman Harga.</p>
            @endforelse
            <a href="{{ route('harga') }}" wire:navigate class="mt-3 inline-block text-sm text-teal-700 hover:underline">Bandingkan harga →</a>
        </section>
    </div>
</div>
