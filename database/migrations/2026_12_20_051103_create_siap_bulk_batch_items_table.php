<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tabel item peserta per batch bulk SIAP.
     *
     * Satu baris = satu peserta sekolah. `code` dibuat unik per peserta saat
     * admin mengonfirmasi pembayaran, dan hanya bisa dipakai satu kali.
     */
    public function up(): void
    {
        Schema::create('siap_bulk_batch_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('siap_bulk_batch_id')->constrained('siap_bulk_batches')->cascadeOnDelete();
            $table->string('participant_name');
            $table->foreignId('siap_assessment_id')->nullable()->constrained('siap_assessments')->nullOnDelete();
            $table->string('code', 32)->nullable()->unique(); // Kode sekali pakai
            $table->string('status', 32)->default('pending'); // pending | issued | used
            $table->timestamp('used_at')->nullable();
            $table->foreignId('used_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('siap_order_id')->nullable()->constrained('siap_orders')->nullOnDelete();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['siap_bulk_batch_id', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('siap_bulk_batch_items');
    }
};
