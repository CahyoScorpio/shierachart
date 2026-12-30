<?php

return [
    // Anggaran awal kalau belum ada bulan sebelumnya.
    'default_budget' => (int) env('BELANJA_DEFAULT_BUDGET', 5_000_000),

    // Berapa siklus pembelian terakhir yang dirata-rata untuk laju pemakaian.
    'consumption_cycles' => 3,

    // Harga normal (non-promo) dianggap basi setelah sekian hari.
    'price_max_age_days' => 60,

    'scraper' => [
        'user_agent' => env('SCRAPE_USER_AGENT', 'Mozilla/5.0 (compatible; ShiEraChartBot/1.0; personal use)'),
        'timeout' => 20,
        'delay_ms' => 1500,
        // Toko diambil lagi kalau data terakhir lebih tua dari ini; yang gagal dicoba lagi setelah jeda ini.
        'refresh_hours' => (int) env('SCRAPE_REFRESH_HOURS', 20),
        'retry_minutes' => (int) env('SCRAPE_RETRY_MINUTES', 120),
    ],

    // Harga Tip Top berlaku per outlet, jadi ID outlet wajib diisi. Lihat TipTopScraper.
    'tiptop' => [
        'outlet_id' => env('TIPTOP_OUTLET_ID', ''),
        'per_keyword' => (int) env('TIPTOP_PER_KEYWORD', 50),
        'max_keywords' => (int) env('TIPTOP_MAX_KEYWORDS', 40),
        'keywords' => array_values(array_filter(array_map('trim', explode(',', (string) env('TIPTOP_KEYWORDS', ''))))),
    ],
];
