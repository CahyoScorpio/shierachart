<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#0f766e">
    <title>{{ $title ?? 'Beranda' }} · {{ config('app.name') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="min-h-screen bg-stone-50 text-stone-800 antialiased">
@php
    $nav = [
        ['dashboard', 'Beranda', 'M3 12l9-9 9 9M5 10v10h5v-6h4v6h5V10'],
        ['pemasukan', 'Masuk', 'M12 3v12m0 0l-4-4m4 4l4-4M4 17v2a2 2 0 002 2h12a2 2 0 002-2v-2'],
        ['belanja', 'Catat', 'M12 5v14M5 12h14'],
        ['daftar', 'Daftar', 'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-5 7l2 2 4-4'],
        ['stok', 'Stok', 'M4 7l8-4 8 4-8 4-8-4zm0 5l8 4 8-4M4 17l8 4 8-4'],
        ['harga', 'Harga', 'M7 7h.01M3 11l8.5 8.5a2 2 0 002.8 0l5.2-5.2a2 2 0 000-2.8L11 3H3v8z'],
        ['hemat', 'Hemat', 'M12 8c-2 0-3 1-3 2s1 2 3 2 3 1 3 2-1 2-3 2m0-8V6m0 10v2'],
        ['rencana', 'Rencana', 'M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01'],
        ['pengaturan', 'Atur', 'M12 15a3 3 0 100-6 3 3 0 000 6zM19.4 15a1.7 1.7 0 00.3 1.8l.1.1a2 2 0 11-2.8 2.8l-.1-.1a1.7 1.7 0 00-1.8-.3 1.7 1.7 0 00-1 1.5V21a2 2 0 11-4 0v-.1a1.7 1.7 0 00-1.1-1.5 1.7 1.7 0 00-1.8.3l-.1.1a2 2 0 11-2.8-2.8l.1-.1a1.7 1.7 0 00.3-1.8 1.7 1.7 0 00-1.5-1H3a2 2 0 110-4h.1a1.7 1.7 0 001.5-1.1 1.7 1.7 0 00-.3-1.8l-.1-.1a2 2 0 112.8-2.8l.1.1a1.7 1.7 0 001.8.3H9a1.7 1.7 0 001-1.5V3a2 2 0 114 0v.1a1.7 1.7 0 001 1.5 1.7 1.7 0 001.8-.3l.1-.1a2 2 0 112.8 2.8l-.1.1a1.7 1.7 0 00-.3 1.8V9a1.7 1.7 0 001.5 1H21a2 2 0 110 4h-.1a1.7 1.7 0 00-1.5 1z'],
    ];
@endphp

<header class="sticky top-0 z-20 border-b border-stone-200 bg-white/90 backdrop-blur print:hidden">
    <div class="flex w-full items-center gap-6 px-4 py-3 md:px-8">
        <a href="{{ route('dashboard') }}" wire:navigate class="flex items-center gap-2 font-semibold text-teal-800">
            <span class="grid h-8 w-8 place-items-center rounded-lg bg-teal-700 text-sm font-bold text-white">SE</span>
            {{ config('app.name') }}
        </a>
        <nav class="hidden flex-1 gap-1 md:flex">
            @foreach ($nav as [$route, $label])
                <a href="{{ route($route) }}" wire:navigate
                   @class(['rounded-md px-3 py-1.5 text-sm transition',
                           'bg-teal-50 font-medium text-teal-800' => request()->routeIs($route.'*'),
                           'text-stone-600 hover:bg-stone-100' => ! request()->routeIs($route.'*')])>{{ $label }}</a>
            @endforeach
        </nav>
    </div>
</header>

<main class="w-full px-4 pb-28 pt-5 md:px-8 md:pb-10">
    {{ $slot }}
</main>

<nav class="fixed inset-x-0 bottom-0 z-20 grid grid-cols-9 border-t border-stone-200 bg-white pb-[env(safe-area-inset-bottom)] md:hidden print:hidden">
    @foreach ($nav as [$route, $label, $icon])
        <a href="{{ route($route) }}" wire:navigate
           @class(['flex min-w-0 flex-col items-center gap-0.5 py-2 text-[9px] leading-tight tracking-tight',
                   'font-semibold text-teal-700' => request()->routeIs($route.'*'),
                   'text-stone-500' => ! request()->routeIs($route.'*')])>
            <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="{{ $icon }}"/></svg>
            <span class="w-full truncate text-center">{{ $label }}</span>
        </a>
    @endforeach
</nav>

<div x-data="{ show: false, msg: '' }"
     x-on:toast.window="msg = $event.detail.message ?? $event.detail[0]?.message ?? $event.detail; show = true; clearTimeout(window.__t); window.__t = setTimeout(() => show = false, 2500)"
     x-show="show" x-transition x-cloak
     class="fixed inset-x-4 bottom-20 z-30 mx-auto max-w-sm rounded-lg bg-stone-900 px-4 py-3 text-sm text-white shadow-lg md:bottom-6"
     x-text="msg"></div>

@livewireScripts
</body>
</html>
