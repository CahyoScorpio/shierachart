<?php

use App\Livewire;
use Illuminate\Support\Facades\Route;

Route::get('/', Livewire\Dashboard::class)->name('dashboard');
Route::get('/tips', Livewire\Tips::class)->name('tips');
Route::get('/pemasukan', Livewire\Pemasukan::class)->name('pemasukan');
Route::get('/belanja', Livewire\CatatBelanja::class)->name('belanja');
Route::get('/daftar', Livewire\DaftarBelanja::class)->name('daftar');
Route::get('/stok', Livewire\Stok::class)->name('stok');
Route::get('/harga', Livewire\Harga::class)->name('harga');
Route::get('/harga/cocokkan', Livewire\Cocokkan::class)->name('harga.cocokkan');
Route::get('/hemat', Livewire\Hemat::class)->name('hemat');
Route::get('/rencana', Livewire\Rencana::class)->name('rencana');
Route::get('/pengaturan', Livewire\Pengaturan::class)->name('pengaturan');
