<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('siap_simulation_accounts', function (Blueprint $table) {
            $table->string('redirect_target', 32)->default('siap')->after('login_token');
        });
    }

    public function down(): void
    {
        Schema::table('siap_simulation_accounts', function (Blueprint $table) {
            $table->dropColumn('redirect_target');
        });
    }
};
