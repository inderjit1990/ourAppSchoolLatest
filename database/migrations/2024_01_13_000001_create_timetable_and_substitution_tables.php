<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('timetable_periods', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('name');
            $table->integer('period_number');
            $table->time('start_time');
            $table->time('end_time');
            $table->boolean('is_break')->default(false);
            $table->timestamps();

            $table->index('tenant_id');
            $table->unique(['tenant_id', 'period_number'], 'tt_period_tenant_num_unique');
        });

        Schema::create('timetable_slots', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignUuid('academic_year_id')->constrained('academic_years')->cascadeOnDelete();
            $table->foreignUuid('school_class_id')->constrained('school_classes')->cascadeOnDelete();
            $table->foreignUuid('section_id')->constrained('sections')->cascadeOnDelete();
            $table->tinyInteger('day_of_week');
            $table->foreignUuid('timetable_period_id')->constrained('timetable_periods')->cascadeOnDelete();
            $table->foreignUuid('subject_id')->constrained('subjects')->cascadeOnDelete();
            $table->foreignUuid('teacher_id')->constrained('users')->cascadeOnDelete();
            $table->string('room_number')->nullable();
            $table->timestamps();

            $table->index('tenant_id');
            $table->unique(
                ['tenant_id', 'academic_year_id', 'section_id', 'day_of_week', 'timetable_period_id'],
                'tt_slot_section_unique'
            );
            $table->unique(
                ['tenant_id', 'academic_year_id', 'teacher_id', 'day_of_week', 'timetable_period_id'],
                'tt_slot_teacher_unique'
            );
        });

        Schema::create('teacher_leaves', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignUuid('teacher_id')->constrained('users')->cascadeOnDelete();
            $table->date('leave_date');
            $table->string('reason')->nullable();
            $table->enum('status', ['approved', 'pending', 'cancelled'])->default('approved');
            $table->foreignUuid('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('tenant_id');
            $table->index(['tenant_id', 'leave_date', 'status'], 'tt_leave_date_status_idx');
        });

        Schema::create('teacher_substitutions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignUuid('timetable_slot_id')->constrained('timetable_slots')->cascadeOnDelete();
            $table->date('substitution_date');
            $table->foreignUuid('absent_teacher_id')->constrained('users')->cascadeOnDelete();
            $table->foreignUuid('substitute_teacher_id')->constrained('users')->cascadeOnDelete();
            $table->foreignUuid('assigned_by')->constrained('users')->cascadeOnDelete();
            $table->string('notes')->nullable();
            $table->timestamps();

            $table->index('tenant_id');
            $table->unique(['tenant_id', 'timetable_slot_id', 'substitution_date'], 'tt_sub_slot_date_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('teacher_substitutions');
        Schema::dropIfExists('teacher_leaves');
        Schema::dropIfExists('timetable_slots');
        Schema::dropIfExists('timetable_periods');
    }
};
