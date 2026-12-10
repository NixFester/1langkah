<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('siap_assessments', 'category_name')) {
            Schema::table('siap_assessments', function (Blueprint $table): void {
                $table->string('category_name', 100)->default('Psikologi & Kepribadian')->after('subtitle');
                $table->unsignedSmallInteger('token_cost')->default(1)->after('unlock_price');
                $table->string('license_status', 32)->default('validated')->after('token_cost');
                $table->string('target_audience', 150)->nullable()->after('license_status');
                $table->boolean('requires_biometric')->default(false)->after('target_audience');
            });
        }

        if (! Schema::hasColumn('siap_attempts', 'siap_partner_id')) {
            Schema::table('siap_attempts', function (Blueprint $table): void {
                $table->foreignId('siap_partner_id')->nullable()->after('siap_assessment_id')->constrained('siap_partners')->nullOnDelete();
                $table->foreignId('siap_participant_id')->nullable()->after('siap_partner_id')->constrained('siap_participants')->nullOnDelete();
                $table->foreignId('siap_session_id')->nullable()->after('siap_participant_id')->constrained('siap_sessions')->nullOnDelete();
                $table->boolean('is_shared_with_participant')->default(false)->after('is_full_unlocked');
                $table->timestamp('shared_at')->nullable()->after('is_shared_with_participant');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('siap_attempts', 'siap_partner_id')) {
            Schema::table('siap_attempts', function (Blueprint $table): void {
                $table->dropConstrainedForeignId('siap_session_id');
                $table->dropConstrainedForeignId('siap_participant_id');
                $table->dropConstrainedForeignId('siap_partner_id');
                $table->dropColumn(['is_shared_with_participant', 'shared_at']);
            });
        }

        if (Schema::hasColumn('siap_assessments', 'category_name')) {
            Schema::table('siap_assessments', function (Blueprint $table): void {
                $table->dropColumn(['category_name', 'token_cost', 'license_status', 'target_audience', 'requires_biometric']);
            });
        }
    }
};
