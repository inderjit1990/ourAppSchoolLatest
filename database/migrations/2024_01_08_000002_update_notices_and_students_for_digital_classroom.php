<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('students', function (Blueprint $table) {
            if (!Schema::hasColumn('students', 'user_id')) {
                $table->foreignUuid('user_id')->nullable()->after('tenant_id')->constrained('users')->nullOnDelete();
            }
        });

        Schema::table('notices', function (Blueprint $table) {
            if (!Schema::hasColumn('notices', 'body')) {
                $table->text('body')->nullable()->after('title');
            }
            if (!Schema::hasColumn('notices', 'audience')) {
                $table->enum('audience', ['all', 'teachers', 'parents_and_students', 'specific_class'])->default('all')->after('body');
            }
            if (!Schema::hasColumn('notices', 'school_class_id')) {
                $table->foreignUuid('school_class_id')->nullable()->after('audience')->constrained('school_classes')->nullOnDelete();
            }
            if (!Schema::hasColumn('notices', 'attachment_path')) {
                $table->string('attachment_path')->nullable()->after('school_class_id');
            }
            if (!Schema::hasColumn('notices', 'published_by')) {
                $table->foreignUuid('published_by')->nullable()->after('attachment_path')->constrained('users')->nullOnDelete();
            }
            if (!Schema::hasColumn('notices', 'published_at')) {
                $table->timestamp('published_at')->nullable()->after('published_by');
            }
        });
    }

    public function down(): void
    {
        Schema::table('students', function (Blueprint $table) {
            if (Schema::hasColumn('students', 'user_id')) {
                $table->dropConstrainedForeignId('user_id');
            }
        });

        Schema::table('notices', function (Blueprint $table) {
            foreach (['school_class_id', 'published_by'] as $fk) {
                if (Schema::hasColumn('notices', $fk)) {
                    $table->dropConstrainedForeignId($fk);
                }
            }
            foreach (['body', 'audience', 'attachment_path', 'published_at'] as $col) {
                if (Schema::hasColumn('notices', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
