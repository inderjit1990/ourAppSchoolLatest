<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenant_sms_wallets', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->unique()->constrained('tenants')->cascadeOnDelete();
            $table->integer('sms_balance')->default(0);
            $table->integer('whatsapp_balance')->default(0);
            $table->string('sender_id', 11)->nullable();
            $table->string('dlt_entity_id')->nullable();
            $table->enum('active_provider', ['log', 'twilio', 'msg91', 'custom_webhook'])->default('log');
            $table->text('provider_credentials')->nullable();
            $table->integer('low_balance_threshold')->default(100);
            $table->timestamps();

            $table->index('tenant_id');
        });

        Schema::create('sms_templates', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('name');
            $table->enum('channel', ['sms', 'whatsapp'])->default('sms');
            $table->enum('category', ['attendance', 'fee_reminder', 'fee_receipt', 'exam_result', 'emergency', 'general'])->default('general');
            $table->string('dlt_template_id')->nullable();
            $table->text('body');
            $table->boolean('is_active')->default(true);
            $table->softDeletes();
            $table->timestamps();

            $table->index('tenant_id');
        });

        Schema::create('sms_campaigns', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignUuid('created_by')->constrained('users')->cascadeOnDelete();
            $table->foreignUuid('sms_template_id')->nullable()->constrained('sms_templates')->nullOnDelete();
            $table->enum('channel', ['sms', 'whatsapp'])->default('sms');
            $table->enum('audience_type', ['all_parents', 'specific_class', 'specific_section', 'fee_defaulters', 'all_staff', 'custom_numbers']);
            $table->json('audience_filters')->nullable();
            $table->integer('total_recipients')->default(0);
            $table->integer('sent_count')->default(0);
            $table->integer('failed_count')->default(0);
            $table->integer('credits_deducted')->default(0);
            $table->enum('status', ['draft', 'queued', 'processing', 'completed', 'failed'])->default('queued');
            $table->timestamp('scheduled_at')->nullable();
            $table->timestamps();

            $table->index('tenant_id');
            $table->index(['tenant_id', 'status']);
        });

        Schema::create('sms_logs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignUuid('sms_campaign_id')->nullable()->constrained('sms_campaigns')->nullOnDelete();
            $table->string('recipient_phone')->index();
            $table->string('recipient_name')->nullable();
            $table->enum('channel', ['sms', 'whatsapp'])->default('sms');
            $table->text('message_body');
            $table->integer('segments_count')->default(1);
            $table->integer('credits_used')->default(1);
            $table->string('provider_message_id')->nullable();
            $table->enum('status', ['queued', 'sent', 'delivered', 'failed'])->default('queued');
            $table->string('error_message')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->index('tenant_id');
            $table->index(['tenant_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sms_logs');
        Schema::dropIfExists('sms_campaigns');
        Schema::dropIfExists('sms_templates');
        Schema::dropIfExists('tenant_sms_wallets');
    }
};
