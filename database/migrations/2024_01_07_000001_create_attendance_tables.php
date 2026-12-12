<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendance_sessions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignUuid('academic_year_id')->constrained('academic_years')->cascadeOnDelete();
            $table->foreignUuid('school_class_id')->constrained('school_classes')->cascadeOnDelete();
            $table->foreignUuid('section_id')->constrained('sections')->cascadeOnDelete();
            $table->date('attendance_date');
            $table->foreignUuid('taken_by')->constrained('users')->cascadeOnDelete();
            $table->timestamp('submitted_at');
            $table->string('notes')->nullable();
            $table->timestamps();

            $table->index('tenant_id');
            $table->unique(['tenant_id', 'section_id', 'attendance_date'], 'att_sessions_tenant_section_date_unique');
        });

        Schema::create('attendance_records', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignUuid('attendance_session_id')->constrained('attendance_sessions')->cascadeOnDelete();
            $table->foreignUuid('student_id')->constrained('students')->cascadeOnDelete();
            $table->enum('status', ['present', 'absent', 'late', 'half_day', 'excused'])->default('present');
            $table->string('remarks')->nullable();
            $table->timestamp('notified_at')->nullable();
            $table->enum('notification_status', ['pending', 'sent', 'failed', 'skipped'])->default('skipped');
            $table->timestamps();

            $table->index('tenant_id');
            $table->index(['tenant_id', 'student_id']);
            $table->unique(['attendance_session_id', 'student_id'], 'att_records_session_student_unique');
        });

        Schema::create('tenant_notification_settings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->unique()->constrained('tenants')->cascadeOnDelete();
            $table->boolean('enable_absence_email')->default(true);
            $table->boolean('enable_absence_sms_webhook')->default(false);
            $table->string('sms_webhook_url')->nullable();
            $table->string('sms_webhook_secret')->nullable();
            $table->text('absence_template')->nullable();
            $table->timestamps();

            $table->index('tenant_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_notification_settings');
        Schema::dropIfExists('attendance_records');
        Schema::dropIfExists('attendance_sessions');
    }
};
