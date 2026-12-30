<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('savings_allocations', function (Blueprint $table) {
            // hemat = dibagi dari hemat belanja; setoran = uang dari luar anggaran (mis. dana darurat)
            $table->string('source')->default('hemat')->after('amount');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('savings_allocations', function (Blueprint $table) {
            $table->dropColumn('source');
        });
    }
};
