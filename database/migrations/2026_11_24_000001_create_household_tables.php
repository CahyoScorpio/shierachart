<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Semua nominal uang disimpan sebagai integer rupiah.

        Schema::create('budgets', function (Blueprint $table) {
            $table->id();
            $table->char('month', 7)->unique(); // YYYY-MM
            $table->unsignedBigInteger('total_amount');
            $table->timestamps();
        });

        Schema::create('fixed_expenses', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->unsignedBigInteger('amount');
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        // Snapshot biaya tetap per bulan, supaya mengubah biaya tetap tidak mengubah riwayat.
        Schema::create('budget_fixed_expenses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('budget_id')->constrained()->cascadeOnDelete();
            $table->foreignId('fixed_expense_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->unsignedBigInteger('amount');
            $table->timestamps();
            $table->unique(['budget_id', 'fixed_expense_id']);
        });

        Schema::create('stores', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('type')->default('supermarket'); // supermarket | grosir | pasar | lainnya
            $table->string('scraper_key')->nullable();
            $table->string('url')->nullable();
            $table->string('catalog_url')->nullable(); // halaman katalog promo (kalau promo berupa gambar/PDF)
            $table->json('catalog_images')->nullable(); // daftar gambar katalog terakhir
            $table->unsignedInteger('trip_cost')->default(0); // bensin + parkir per sekali belanja
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->timestamps();
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->foreignId('category_id')->nullable()->constrained()->nullOnDelete();
            $table->string('unit')->default('pcs'); // pcs, kg, liter, pak, karung
            $table->boolean('is_essential')->default(false);
            $table->foreignId('preferred_store_id')->nullable()->constrained('stores')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('product_aliases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->string('raw_name');
            $table->foreignId('product_id')->nullable()->constrained()->cascadeOnDelete(); // null = belum dicocokkan
            $table->decimal('qty_factor', 10, 3)->default(1); // 1 barang toko = berapa unit produk (mis. beras 5kg → 5 kg)
            $table->boolean('ignored')->default(false);
            $table->unsignedBigInteger('last_price')->nullable();
            $table->unsignedBigInteger('last_normal_price')->nullable();
            $table->date('last_valid_until')->nullable();
            $table->timestamps();
            $table->unique(['store_id', 'raw_name']);
        });

        Schema::create('store_prices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('price'); // harga per 1 unit produk
            $table->unsignedBigInteger('normal_price')->nullable(); // harga coret saat promo
            $table->boolean('is_promo')->default(false);
            $table->date('valid_from')->nullable();
            $table->date('valid_until')->nullable();
            $table->string('source')->default('manual'); // manual | scraper
            $table->timestamp('observed_at');
            $table->timestamps();
            $table->index(['product_id', 'store_id', 'observed_at']);
        });

        Schema::create('purchases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->constrained()->restrictOnDelete();
            $table->date('purchased_at');
            $table->unsignedBigInteger('total')->default(0);
            $table->string('note')->nullable();
            $table->timestamps();
            $table->index('purchased_at');
        });

        Schema::create('purchase_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->decimal('qty', 10, 2);
            $table->unsignedBigInteger('unit_price');
            $table->unsignedBigInteger('subtotal');
            $table->unsignedBigInteger('reference_price')->nullable(); // harga acuan saat dicatat
            $table->bigInteger('saved_amount')->default(0); // (acuan - harga) * qty, bisa negatif
            $table->timestamps();
            $table->index(['product_id', 'created_at']);
        });

        Schema::create('stock_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('type')->default('habis');
            $table->timestamp('occurred_at');
            $table->timestamps();
            $table->index(['product_id', 'occurred_at']);
        });

        Schema::create('scrape_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->string('status'); // ok | failed | catalog_only
            $table->unsignedInteger('items_found')->default(0);
            $table->unsignedInteger('items_matched')->default(0);
            $table->text('error')->nullable();
            $table->timestamp('ran_at');
            $table->timestamps();
        });

        Schema::create('savings_goals', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique(); // Tabungan, Dana darurat, Jajan anak, ...
            $table->timestamps();
        });

        Schema::create('savings_allocations', function (Blueprint $table) {
            $table->id();
            $table->char('month', 7);
            $table->foreignId('savings_goal_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('amount');
            $table->string('note')->nullable();
            $table->timestamps();
            $table->index('month');
        });
    }

    public function down(): void
    {
        foreach ([
            'savings_allocations', 'savings_goals', 'scrape_runs', 'stock_events', 'purchase_items',
            'purchases', 'store_prices', 'product_aliases', 'products', 'categories', 'stores',
            'budget_fixed_expenses', 'fixed_expenses', 'budgets',
        ] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
