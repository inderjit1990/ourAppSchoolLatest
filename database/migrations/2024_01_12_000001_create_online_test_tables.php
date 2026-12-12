<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('question_bank', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignUuid('school_class_id')->constrained('school_classes')->cascadeOnDelete();
            $table->foreignUuid('subject_id')->constrained('subjects')->cascadeOnDelete();
            $table->foreignUuid('syllabus_chapter_id')->nullable()->constrained('syllabus_chapters')->nullOnDelete();
            $table->foreignUuid('created_by')->constrained('users')->cascadeOnDelete();
            $table->enum('question_type', [
                'single_mcq',
                'multiple_mcq',
                'true_false',
                'fill_blank',
                'short_answer',
                'long_descriptive',
                'file_upload',
            ]);
            $table->enum('difficulty', ['easy', 'medium', 'hard'])->default('medium');
            $table->longText('question_text');
            $table->string('question_image_path')->nullable();
            $table->json('options')->nullable();
            $table->json('correct_answers')->nullable();
            $table->text('explanation')->nullable();
            $table->decimal('default_marks', 6, 2)->default(1.00);
            $table->decimal('negative_marks', 6, 2)->default(0.00);
            $table->timestamps();

            $table->index('tenant_id');
            $table->index(['tenant_id', 'school_class_id', 'subject_id']);
        });

        Schema::create('online_tests', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignUuid('academic_year_id')->constrained('academic_years')->cascadeOnDelete();
            $table->foreignUuid('school_class_id')->constrained('school_classes')->cascadeOnDelete();
            $table->foreignUuid('section_id')->nullable()->constrained('sections')->nullOnDelete();
            $table->foreignUuid('subject_id')->constrained('subjects')->cascadeOnDelete();
            $table->foreignUuid('created_by')->constrained('users')->cascadeOnDelete();
            $table->string('title');
            $table->enum('test_category', [
                'practice_quiz',
                'class_test',
                'mid_term',
                'final_exam',
                'olympiad_mock',
            ])->default('class_test');
            $table->text('instructions')->nullable();
            $table->decimal('total_marks', 8, 2)->default(0.00);
            $table->decimal('passing_marks', 8, 2)->default(0.00);
            $table->integer('duration_minutes');
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->integer('max_attempts')->default(1);
            $table->boolean('shuffle_questions')->default(false);
            $table->boolean('shuffle_options')->default(false);
            $table->boolean('show_results_immediately')->default(true);
            $table->boolean('proctoring_enabled')->default(false);
            $table->integer('max_tab_switches')->default(3);
            $table->enum('status', ['draft', 'published', 'archived'])->default('draft');
            $table->timestamps();
            $table->softDeletes();

            $table->index('tenant_id');
            $table->index(['tenant_id', 'school_class_id', 'status']);
        });

        Schema::create('online_test_questions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignUuid('online_test_id')->constrained('online_tests')->cascadeOnDelete();
            $table->foreignUuid('question_bank_id')->constrained('question_bank')->cascadeOnDelete();
            $table->integer('order_index')->default(0);
            $table->decimal('marks', 6, 2)->default(1.00);
            $table->decimal('negative_marks', 6, 2)->default(0.00);
            $table->timestamps();

            $table->index('tenant_id');
            $table->unique(['online_test_id', 'question_bank_id']);
        });

        Schema::create('test_attempts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignUuid('online_test_id')->constrained('online_tests')->cascadeOnDelete();
            $table->foreignUuid('student_id')->constrained('students')->cascadeOnDelete();
            $table->integer('attempt_number')->default(1);
            $table->timestamp('started_at');
            $table->timestamp('expires_at');
            $table->timestamp('submitted_at')->nullable();
            $table->enum('status', [
                'in_progress',
                'submitted',
                'evaluated',
                'auto_submitted_timeout',
                'auto_submitted_violation',
            ])->default('in_progress');
            $table->decimal('total_score', 8, 2)->nullable();
            $table->decimal('percentage', 5, 2)->nullable();
            $table->boolean('is_passed')->nullable();
            $table->integer('tab_switch_count')->default(0);
            $table->string('ip_address', 45)->nullable();
            $table->foreignUuid('evaluated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('evaluated_at')->nullable();
            $table->timestamps();

            $table->index('tenant_id');
            $table->index(['tenant_id', 'online_test_id', 'student_id']);
        });

        Schema::create('test_attempt_answers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignUuid('test_attempt_id')->constrained('test_attempts')->cascadeOnDelete();
            $table->foreignUuid('question_bank_id')->constrained('question_bank')->cascadeOnDelete();
            $table->json('selected_options')->nullable();
            $table->longText('text_answer')->nullable();
            $table->string('uploaded_file_path')->nullable();
            $table->boolean('is_correct')->nullable();
            $table->decimal('marks_awarded', 6, 2)->nullable();
            $table->text('teacher_remarks')->nullable();
            $table->boolean('is_marked_for_review')->default(false);
            $table->timestamps();

            $table->index('tenant_id');
            $table->unique(['test_attempt_id', 'question_bank_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('test_attempt_answers');
        Schema::dropIfExists('test_attempts');
        Schema::dropIfExists('online_test_questions');
        Schema::dropIfExists('online_tests');
        Schema::dropIfExists('question_bank');
    }
};
