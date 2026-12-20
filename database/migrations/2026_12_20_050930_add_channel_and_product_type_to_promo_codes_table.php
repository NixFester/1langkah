<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Menambahkan scoping channel & produk pada promo codes.
     *
     * - channel: 'store' (default, kode marketing toko kursus) atau 'siap' (kode voucher SIAP)
     * - product_type: produk SIAP yang berlaku (assessment_full | super_finger | bundle_siap)
     */
    public function up(): void
    {
        Schema::table('promo_codes', function (Blueprint $table): void {
            $table->string('channel', 32)->default('store')->after('type');
            $table->string('product_type', 32)->nullable()->after('channel');
        });

        Schema::table('promo_codes', function (Blueprint $table): void {
            $table->index(['channel', 'product_type']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('promo_codes', function (Blueprint $table): void {
            $table->dropIndex(['channel', 'product_type']);
            $table->dropColumn(['channel', 'product_type']);
        });
    }
};
