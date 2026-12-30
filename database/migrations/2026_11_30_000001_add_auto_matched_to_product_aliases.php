<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_aliases', function (Blueprint $table) {
            // true = dicocokkan otomatis oleh sistem (belum dicek pengguna).
            $table->boolean('auto_matched')->default(false)->after('ignored');
        });
    }

    public function down(): void
    {
        Schema::table('product_aliases', function (Blueprint $table) {
            $table->dropColumn('auto_matched');
        });
    }
};
