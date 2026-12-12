<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('grading_scales', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('name');
            $table->boolean('is_default')->default(false);
            $table->timestamps();

            $table->index('tenant_id');
        });

        Schema::create('grading_scale_bands', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignUuid('grading_scale_id')->constrained('grading_scales')->cascadeOnDelete();
            $table->decimal('min_percentage', 5, 2);
            $table->decimal('max_percentage', 5, 2);
            $table->string('grade_label', 20);
            $table->decimal('grade_point', 4, 2)->nullable();
            $table->string('remark')->nullable();
            $table->timestamps();

            $table->index('tenant_id');
        });

        Schema::create('exam_terms', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignUuid('academic_year_id')->constrained('academic_years')->cascadeOnDelete();
            $table->foreignUuid('grading_scale_id')->constrained('grading_scales')->cascadeOnDelete();
            $table->string('name');
            $table->timestamp('result_published_at')->nullable();
            $table->boolean('is_published')->default(false);
            $table->timestamps();

            $table->index('tenant_id');
        });

        Schema::create('exams', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignUuid('exam_term_id')->constrained('exam_terms')->cascadeOnDelete();
            $table->string('name');
            $table->string('exam_type', 40)->default('written');
            $table->decimal('weightage_percentage', 5, 2)->default(100.00);
            $table->date('start_date');
            $table->date('end_date');
            $table->timestamps();

            $table->index('tenant_id');
        });

        Schema::create('exam_subject_configs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignUuid('exam_id')->constrained('exams')->cascadeOnDelete();
            $table->foreignUuid('school_class_id')->constrained('school_classes')->cascadeOnDelete();
            $table->foreignUuid('subject_id')->constrained('subjects')->cascadeOnDelete();
            $table->decimal('max_theory_marks', 6, 2)->default(100.00);
            $table->decimal('max_practical_marks', 6, 2)->default(0.00);
            $table->decimal('total_max_marks', 6, 2);
            $table->decimal('passing_marks', 6, 2);
            $table->date('exam_date')->nullable();
            $table->timestamps();

            $table->index('tenant_id');
            $table->unique(
                ['tenant_id', 'exam_id', 'school_class_id', 'subject_id'],
                'esc_tenant_exam_class_subj_unique'
            );
        });

        Schema::create('exam_marks', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignUuid('exam_subject_config_id')->constrained('exam_subject_configs')->cascadeOnDelete();
            $table->foreignUuid('student_id')->constrained('students')->cascadeOnDelete();
            $table->decimal('theory_marks_obtained', 6, 2)->nullable();
            $table->decimal('practical_marks_obtained', 6, 2)->nullable();
            $table->decimal('total_marks_obtained', 6, 2)->default(0.00);
            $table->string('attendance_status', 30)->default('present');
            $table->string('teacher_remark')->nullable();
            $table->foreignUuid('entered_by')->constrained('users')->cascadeOnDelete();
            $table->timestamps();

            $table->index('tenant_id');
            $table->unique(['exam_subject_config_id', 'student_id'], 'em_config_student_unique');
        });

        Schema::create('student_term_results', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignUuid('exam_term_id')->constrained('exam_terms')->cascadeOnDelete();
            $table->foreignUuid('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignUuid('section_id')->constrained('sections')->cascadeOnDelete();
            $table->decimal('total_max_marks', 8, 2);
            $table->decimal('total_obtained_marks', 8, 2);
            $table->decimal('overall_percentage', 5, 2);
            $table->string('overall_grade', 20);
            $table->decimal('gpa', 4, 2)->nullable();
            $table->integer('class_rank')->nullable();
            $table->integer('attendance_days_present')->default(0);
            $table->integer('attendance_total_days')->default(0);
            $table->string('result_status', 30)->default('pass');
            $table->text('class_teacher_remark')->nullable();
            $table->text('principal_remark')->nullable();
            $table->timestamp('compiled_at');
            $table->timestamps();

            $table->index('tenant_id');
            $table->unique(['exam_term_id', 'student_id'], 'str_term_student_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_term_results');
        Schema::dropIfExists('exam_marks');
        Schema::dropIfExists('exam_subject_configs');
        Schema::dropIfExists('exams');
        Schema::dropIfExists('exam_terms');
        Schema::dropIfExists('grading_scale_bands');
        Schema::dropIfExists('grading_scales');
    }
};
