<?php

use Illuminate\Support\Facades\Schedule;

// Tiap 10 menit toko yang datanya sudah basi diambil lagi; yang gagal dicoba ulang setelah jeda retry.
// Cron: * * * * * cd /path/ke/app && php artisan schedule:run >> /dev/null 2>&1
Schedule::command('promo:scrape --due')->everyTenMinutes()->withoutOverlapping(120)->runInBackground();
