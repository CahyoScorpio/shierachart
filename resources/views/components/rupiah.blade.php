{{--
    Input nominal rupiah: tampil "1.500.000", yang terkirim ke Livewire tetap angka polos (1500000).
    Pakai: <x-rupiah model="form.amount" /> atau <x-rupiah model="items.0.unit_price" live /> untuk properti .live (debounce 400ms).
    Atribut lain (id, placeholder, aria-label) diteruskan ke input yang terlihat; kelas tata letak grid (col-span-*) lewat prop wrap.
--}}
@props(['model', 'live' => false, 'wrap' => ''])
<div @class(['relative', $wrap])
     x-data="{
        raw: $wire.$entangle(@js($model)),
        fmt(v) {
            const digits = String(v ?? '').replace(/\D/g, '').replace(/^0+(?=\d)/, '');
            return digits === '' ? '' : digits.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
        },
        ketik(e) {
            const el = e.target;
            const digitsAfterCaret = el.value.slice(el.selectionStart).replace(/\D/g, '').length;
            const digits = el.value.replace(/\D/g, '').replace(/^0+(?=\d)/, '');
            el.value = this.fmt(digits);
            let pos = el.value.length, seen = 0;
            while (pos > 0 && seen < digitsAfterCaret) { if (/\d/.test(el.value[pos - 1])) { seen++; } pos--; }
            el.setSelectionRange(pos, pos);
            this.raw = digits === '' ? '' : Number(digits);
        },
     }"
     x-init="$refs.f.value = fmt(raw); $watch('raw', v => { if (document.activeElement !== $refs.f) { $refs.f.value = fmt(v); } })">
    <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-sm text-stone-400">Rp</span>
    <input type="text" inputmode="numeric" autocomplete="off" x-ref="f"
           x-on:input="ketik($event)"
           @if ($live) x-on:input.debounce.400ms="$wire.$set(@js($model), raw)" @endif
           {{ $attributes->class(['input money w-full pl-10']) }}>
</div>
