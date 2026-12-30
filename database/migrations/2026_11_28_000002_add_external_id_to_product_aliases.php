<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_aliases', function (Blueprint $table) {
            // ID produk di toko asal.
            $table->string('external_id')->nullable()->after('raw_name');
        });
    }

    public function down(): void
    {
        Schema::table('product_aliases', function (Blueprint $table) {
            $table->dropColumn('external_id');
        });
    }
};
