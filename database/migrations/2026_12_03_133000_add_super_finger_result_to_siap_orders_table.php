<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('siap_orders', function (Blueprint $table) {
            $table->json('super_finger_result')->nullable()->after('fulfillment_notes');
            $table->timestamp('super_finger_scanned_at')->nullable()->after('super_finger_result');
        });
    }

    public function down(): void
    {
        Schema::table('siap_orders', function (Blueprint $table) {
            $table->dropColumn(['super_finger_result', 'super_finger_scanned_at']);
        });
    }
};
