<?php

use Illuminate\Support\Carbon;

if (! function_exists('rp')) {
    /** Format rupiah: 1500000 → "Rp 1.500.000". */
    function rp(int|float|null $amount): string
    {
        $amount = (int) round($amount ?? 0);
        $sign = $amount < 0 ? '−' : '';

        return $sign.'Rp '.number_format(abs($amount), 0, ',', '.');
    }
}

if (! function_exists('qty')) {
    /** Format jumlah: 2.0 → "2", 0.5 → "0,5". */
    function qty(int|float|null $value): string
    {
        $value = (float) ($value ?? 0);

        return rtrim(rtrim(number_format($value, 2, ',', '.'), '0'), ',');
    }
}

if (! function_exists('bulan')) {
    /** "2026-12" → "Desember 2026". */
    function bulan(string $month): string
    {
        return Carbon::createFromFormat('Y-m-d', $month.'-01')->locale('id')->translatedFormat('F Y');
    }
}
