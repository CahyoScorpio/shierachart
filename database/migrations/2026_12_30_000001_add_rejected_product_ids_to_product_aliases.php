<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_aliases', function (Blueprint $table) {
            // Produk yang pernah dilepas pengguna dari barang ini; tidak dicocokkan otomatis lagi.
            $table->json('rejected_product_ids')->nullable()->after('auto_matched');
        });
    }

    public function down(): void
    {
        Schema::table('product_aliases', function (Blueprint $table) {
            $table->dropColumn('rejected_product_ids');
        });
    }
};
