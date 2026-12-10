<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('siap_partners')) {
            Schema::create('siap_partners', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
                $table->foreignId('parent_id')->nullable()->constrained('siap_partners')->nullOnDelete();
                $table->string('path', 191)->index();
                $table->unsignedTinyInteger('depth')->default(0);
                $table->string('type', 24)->index(); // distributor | teacher
                $table->string('code', 32)->unique();
                $table->string('organization_name', 255);
                $table->string('organization_type', 64)->nullable();
                $table->string('pic_name', 255);
                $table->string('phone', 32)->nullable();
                $table->string('city', 100)->nullable();
                $table->text('address')->nullable();
                $table->string('verification_status', 24)->default('verified')->index();
                $table->boolean('can_view_child_results')->default(false);
                $table->date('mou_expires_at')->nullable();
                $table->json('metadata')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('siap_wallets')) {
            Schema::create('siap_wallets', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('siap_partner_id')->unique()->constrained('siap_partners')->cascadeOnDelete();
                $table->unsignedInteger('available_tokens')->default(0);
                $table->unsignedInteger('reserved_tokens')->default(0);
                $table->unsignedBigInteger('lifetime_purchased_tokens')->default(0);
                $table->unsignedBigInteger('lifetime_consumed_tokens')->default(0);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('siap_packages')) {
            Schema::create('siap_packages', function (Blueprint $table): void {
                $table->id();
                $table->string('slug', 100)->unique();
                $table->string('name', 255);
                $table->text('description')->nullable();
                $table->string('billing_type', 32); // token_pack | unlimited_annual
                $table->string('target_partner_type', 24)->default('any'); // any | distributor | teacher
                $table->unsignedInteger('token_amount')->nullable();
                $table->unsignedInteger('min_quantity')->default(1);
                $table->unsignedInteger('duration_days')->nullable();
                $table->unsignedBigInteger('price_idr');
                $table->string('scope', 24)->default('self_only'); // self_only | include_children
                $table->json('included_assessment_ids')->nullable();
                $table->unsignedInteger('max_participants_cap')->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('siap_partner_subscriptions')) {
            Schema::create('siap_partner_subscriptions', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('siap_partner_id')->constrained('siap_partners')->cascadeOnDelete();
                $table->foreignId('siap_package_id')->constrained('siap_packages')->cascadeOnDelete();
                $table->foreignId('payment_transaction_id')->nullable()->constrained('payment_transactions')->nullOnDelete();
                $table->foreignId('granted_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('status', 24)->default('active');
                $table->string('scope', 24)->default('self_only');
                $table->timestamp('starts_at')->nullable();
                $table->timestamp('expires_at')->nullable();
                $table->string('notes', 255)->nullable();
                $table->timestamps();

                $table->index(['siap_partner_id', 'status', 'expires_at'], 'siap_partner_subs_lookup_idx');
            });
        }

        if (! Schema::hasTable('siap_token_transactions')) {
            Schema::create('siap_token_transactions', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('siap_partner_id')->constrained('siap_partners')->cascadeOnDelete();
                $table->foreignId('counterparty_partner_id')->nullable()->constrained('siap_partners')->nullOnDelete();
                $table->string('type', 32);
                $table->integer('amount');
                $table->unsignedInteger('balance_after');
                $table->unsignedInteger('unit_price_idr')->nullable();
                $table->unsignedBigInteger('total_price_idr')->nullable();
                $table->string('reference_type', 64)->nullable();
                $table->unsignedBigInteger('reference_id')->nullable();
                $table->foreignId('payment_transaction_id')->nullable()->constrained('payment_transactions')->nullOnDelete();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->string('notes', 255)->nullable();
                $table->timestamp('created_at')->nullable();

                $table->index(['siap_partner_id', 'created_at']);
            });
        }

        if (! Schema::hasTable('siap_participants')) {
            Schema::create('siap_participants', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('siap_partner_id')->constrained('siap_partners')->cascadeOnDelete();
                $table->string('code', 32);
                $table->string('full_name', 255);
                $table->string('email', 191)->index();
                $table->string('phone', 32)->nullable();
                $table->date('birth_date')->nullable();
                $table->string('gender', 16)->default('male');
                $table->string('blood_type', 4)->nullable();
                $table->text('notes')->nullable();
                $table->string('activation_code', 32)->unique();
                $table->timestamp('activation_code_sent_at')->nullable();
                $table->timestamp('activation_code_expires_at')->nullable();
                $table->string('status', 24)->default('invited');
                $table->timestamps();

                $table->unique(['siap_partner_id', 'code']);
            });
        }

        if (! Schema::hasTable('siap_sessions')) {
            Schema::create('siap_sessions', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('siap_partner_id')->constrained('siap_partners')->cascadeOnDelete();
                $table->foreignId('siap_assessment_id')->constrained('siap_assessments')->cascadeOnDelete();
                $table->string('session_code', 32)->unique();
                $table->string('title', 255);
                $table->string('purpose', 255)->nullable();
                $table->text('description')->nullable();
                $table->timestamp('starts_at')->nullable();
                $table->timestamp('ends_at')->nullable();
                $table->unsignedSmallInteger('time_limit_minutes')->default(30);
                $table->unsignedTinyInteger('max_attempts')->default(1);
                $table->string('status', 24)->default('active');
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('siap_session_participants')) {
            Schema::create('siap_session_participants', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('siap_session_id')->constrained('siap_sessions')->cascadeOnDelete();
                $table->foreignId('siap_participant_id')->constrained('siap_participants')->cascadeOnDelete();
                $table->string('entitlement_source', 32)->default('token');
                $table->foreignId('token_transaction_id')->nullable()->constrained('siap_token_transactions')->nullOnDelete();
                $table->foreignId('siap_attempt_id')->nullable()->constrained('siap_attempts')->nullOnDelete();
                $table->string('status', 24)->default('not_started');
                $table->boolean('is_result_shared')->default(false);
                $table->timestamp('shared_at')->nullable();
                $table->string('access_ip', 45)->nullable();
                $table->string('access_location', 255)->nullable();
                $table->timestamps();

                $table->unique(['siap_session_id', 'siap_participant_id'], 'siap_sess_part_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('siap_session_participants');
        Schema::dropIfExists('siap_sessions');
        Schema::dropIfExists('siap_participants');
        Schema::dropIfExists('siap_token_transactions');
        Schema::dropIfExists('siap_partner_subscriptions');
        Schema::dropIfExists('siap_packages');
        Schema::dropIfExists('siap_wallets');
        Schema::dropIfExists('siap_partners');
    }
};
