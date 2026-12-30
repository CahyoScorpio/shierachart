@props(['coverage', 'showLink' => true])
@php $c = $coverage; $full = $c['gap'] === 0; @endphp
<section {{ $attributes->class('card') }}>
    <div class="flex items-start justify-between gap-3">
        <div>
            <p class="text-xs text-stone-500">Kebutuhan rumah ditutup dari pemasukanmu</p>
            <p @class(['money text-3xl font-semibold', 'text-teal-700' => $full, 'text-red-600' => ! $full])>{{ $c['covered_pct'] }}%</p>
            <p class="mt-1 text-sm">
                @if ($full)
                    <span class="font-medium text-teal-700">Ketutup penuh</span>
                    @if ($c['surplus'] > 0) · lebih <span class="money">{{ rp($c['surplus']) }}</span> @endif
                @else
                    Kurang <span class="money font-semibold text-red-600">{{ rp($c['gap']) }}</span>
                @endif
            </p>
        </div>
        @if ($showLink)
            <a href="{{ route('pemasukan') }}" wire:navigate class="btn-ghost">Pemasukan</a>
        @endif
    </div>

    <div class="mt-4 h-2.5 overflow-hidden rounded-full bg-stone-100">
        <div @class(['h-full rounded-full', 'bg-teal-600' => $full, 'bg-amber-500' => ! $full && $c['covered_pct'] >= 80, 'bg-red-500' => ! $full && $c['covered_pct'] < 80])
             style="width: {{ $c['covered_pct'] }}%"></div>
    </div>

    <dl class="mt-3 grid gap-1 text-sm">
        <div class="flex justify-between"><dt>Pemasukanmu</dt><dd class="money font-medium">{{ rp($c['income']) }}</dd></div>
        <div class="flex justify-between text-stone-600"><dt>Kebutuhan rumah</dt><dd class="money">{{ rp($c['needs']) }}</dd></div>
        @if ($c['reimbursed'] > 0)
            <div class="flex justify-between text-stone-500"><dt>Penggantian bensin/tol (tidak dihitung)</dt><dd class="money">{{ rp($c['reimbursed']) }}</dd></div>
        @endif
    </dl>
</section>
