<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tabel batch bulk (per sekolah) untuk SIAP.
     *
     * Satu batch = satu sekolah, berisi daftar peserta (siap_bulk_batch_items).
     * Kode peserta hanya dibuat setelah admin mengonfirmasi pembayaran (status paid).
     */
    public function up(): void
    {
        Schema::create('siap_bulk_batches', function (Blueprint $table) {
            $table->id();
            $table->string('school_name');
            $table->string('contact_name')->nullable();
            $table->string('contact_phone', 32)->nullable();
            $table->unsignedInteger('price_per_seat_idr')->default(150000); // Harga per kursi hasil negosiasi
            $table->unsignedInteger('total_amount')->default(0); // price_per_seat_idr * quantity
            $table->unsignedInteger('quantity')->default(0); // Jumlah peserta dalam batch
            $table->string('status', 32)->default('pending_payment'); // pending_payment | paid | delivered
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
            $table->timestamp('paid_at')->nullable();
            $table->foreignId('paid_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('codes_generated_at')->nullable();
            $table->timestamp('csv_downloaded_at')->nullable();
            $table->timestamps();

            $table->index('status');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('siap_bulk_batches');
    }
};
