@php $total = collect($sections)->sum(fn ($s) => count($s['tips'])); @endphp
<div class="space-y-4"
     x-data="{
        key: 'shiera-tips-' + new Date().toISOString().slice(0, 10),
        done: {},
        init() { try { this.done = JSON.parse(localStorage.getItem(this.key) || '{}'); } catch (e) { this.done = {}; } },
        toggle(id) { this.done[id] = ! this.done[id]; localStorage.setItem(this.key, JSON.stringify(this.done)); },
        get count() { return Object.values(this.done).filter(Boolean).length; },
        reset() { this.done = {}; localStorage.removeItem(this.key); },
     }">
    <div class="flex items-center justify-between gap-2">
        <h1 class="h-page mb-0">Tips Belanja</h1>
        <button type="button" x-on:click="reset()" class="btn-ghost">Ulang dari awal</button>
    </div>
    <p class="-mt-2 text-sm text-stone-500">Kumpulan kebiasaan hemat dari Jepang, Eropa, dan riset konsumen. Centang satu-satu selama belanja; centangannya tersimpan di HP ini untuk hari ini aja.</p>

    {{-- Bekal --}}
    <section class="card grid gap-3 sm:grid-cols-3">
        <div>
            <p class="text-xs text-stone-500">Sisa uang belanja bulan ini</p>
            <p @class(['money text-2xl font-semibold', 'text-red-600' => $summary['remaining'] < 0])>{{ rp($summary['remaining']) }}</p>
        </div>
        <div>
            <p class="text-xs text-stone-500">Jatah per hari</p>
            <p class="money text-2xl font-semibold">{{ rp($summary['per_day']) }}</p>
        </div>
        <div>
            <p class="text-xs text-stone-500">Checklist</p>
            <p class="money text-2xl font-semibold"><span x-text="count">0</span>/{{ $total }}</p>
            <div class="mt-1 h-1.5 overflow-hidden rounded-full bg-stone-100">
                <div class="h-full rounded-full bg-teal-600 transition-all" x-bind:style="'width:' + (count / {{ $total }} * 100) + '%'"></div>
            </div>
        </div>
    </section>

    @foreach ($sections as $n => $section)
        <section class="card" wire:key="sec-{{ $section['key'] }}">
            <div class="mb-2 flex items-baseline justify-between gap-2">
                <h2 class="font-semibold"><span class="text-teal-700">{{ $n + 1 }}.</span> {{ $section['title'] }}</h2>
                <span class="text-xs text-stone-500">{{ $section['when'] }}</span>
            </div>
            <ul class="divide-y divide-stone-100">
                @foreach ($section['tips'] as $tip)
                    <li class="flex gap-3 py-3" wire:key="tip-{{ $tip['id'] }}">
                        <input type="checkbox" id="tip-{{ $tip['id'] }}"
                               class="mt-0.5 h-5 w-5 shrink-0 rounded border-stone-300 text-teal-600 focus:ring-teal-500"
                               x-bind:checked="done['{{ $tip['id'] }}']" x-on:change="toggle('{{ $tip['id'] }}')">
                        <div class="min-w-0 flex-1">
                            <label for="tip-{{ $tip['id'] }}" class="block cursor-pointer font-medium leading-snug"
                                   x-bind:class="done['{{ $tip['id'] }}'] && 'text-stone-400 line-through'">{{ $tip['text'] }}</label>
                            <p class="mt-1 text-sm text-stone-500">{{ $tip['why'] }}</p>
                            <div class="mt-1.5 flex flex-wrap items-center gap-2">
                                <span class="rounded-full bg-stone-100 px-2 py-0.5 text-[11px] text-stone-600">{{ $tip['from'] }}</span>
                                @isset($tip['link'])
                                    <a href="{{ route($tip['link'][0]) }}" wire:navigate class="text-xs font-medium text-teal-700 hover:underline">{{ $tip['link'][1] }} →</a>
                                @endisset
                            </div>
                        </div>
                    </li>
                @endforeach
            </ul>
        </section>
    @endforeach

    <p class="text-xs text-stone-500">Jadwal promo dan jam diskon tiap gerai bisa beda. Selalu cek di aplikasi My Super Indo atau tanya petugas toko.</p>
</div>
