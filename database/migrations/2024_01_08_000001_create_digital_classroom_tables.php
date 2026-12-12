<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subjects', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('name');
            $table->string('code');
            $table->enum('type', ['core', 'elective', 'activity'])->default('core');
            $table->timestamps();

            $table->index('tenant_id');
            $table->unique(['tenant_id', 'code']);
        });

        Schema::create('section_subject_teachers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignUuid('academic_year_id')->constrained('academic_years')->cascadeOnDelete();
            $table->foreignUuid('school_class_id')->constrained('school_classes')->cascadeOnDelete();
            $table->foreignUuid('section_id')->constrained('sections')->cascadeOnDelete();
            $table->foreignUuid('subject_id')->constrained('subjects')->cascadeOnDelete();
            $table->foreignUuid('teacher_id')->constrained('users')->cascadeOnDelete();
            $table->timestamps();

            $table->index('tenant_id');
            $table->unique(['tenant_id', 'academic_year_id', 'section_id', 'subject_id'], 'sst_tenant_year_sec_sub_unique');
        });

        Schema::create('syllabus_chapters', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignUuid('school_class_id')->constrained('school_classes')->cascadeOnDelete();
            $table->foreignUuid('subject_id')->constrained('subjects')->cascadeOnDelete();
            $table->integer('chapter_number');
            $table->string('title');
            $table->text('description')->nullable();
            $table->timestamps();

            $table->index('tenant_id');
            $table->index(['tenant_id', 'school_class_id', 'subject_id']);
        });

        Schema::create('lecture_notes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignUuid('academic_year_id')->constrained('academic_years')->cascadeOnDelete();
            $table->foreignUuid('school_class_id')->constrained('school_classes')->cascadeOnDelete();
            $table->foreignUuid('section_id')->constrained('sections')->cascadeOnDelete();
            $table->foreignUuid('subject_id')->constrained('subjects')->cascadeOnDelete();
            $table->foreignUuid('syllabus_chapter_id')->nullable()->constrained('syllabus_chapters')->nullOnDelete();
            $table->foreignUuid('teacher_id')->constrained('users')->cascadeOnDelete();
            $table->date('lecture_date');
            $table->string('topic_title');
            $table->longText('summary_markdown');
            $table->text('homework_text')->nullable();
            $table->date('homework_due_date')->nullable();
            $table->boolean('is_published')->default(true);
            $table->timestamps();

            $table->index('tenant_id');
            $table->index(['tenant_id', 'section_id', 'lecture_date']);
            $table->index(['tenant_id', 'academic_year_id', 'school_class_id', 'subject_id'], 'ln_vault_lookup_idx');
        });

        Schema::create('lecture_attachments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignUuid('lecture_note_id')->constrained('lecture_notes')->cascadeOnDelete();
            $table->enum('file_type', ['pdf', 'whiteboard_image', 'slides', 'audio_recap', 'other'])->default('other');
            $table->string('original_name');
            $table->string('file_path');
            $table->bigInteger('file_size_bytes')->default(0);
            $table->timestamps();

            $table->index('tenant_id');
        });

        Schema::create('absentee_catchup_packs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignUuid('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignUuid('attendance_record_id')->constrained('attendance_records')->cascadeOnDelete();
            $table->date('catchup_date');
            $table->enum('status', ['unread', 'viewed', 'completed'])->default('unread');
            $table->timestamp('viewed_at')->nullable();
            $table->timestamps();

            $table->index('tenant_id');
            $table->unique(['tenant_id', 'student_id', 'catchup_date'], 'acp_tenant_student_date_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('absentee_catchup_packs');
        Schema::dropIfExists('lecture_attachments');
        Schema::dropIfExists('lecture_notes');
        Schema::dropIfExists('syllabus_chapters');
        Schema::dropIfExists('section_subject_teachers');
        Schema::dropIfExists('subjects');
    }
};
