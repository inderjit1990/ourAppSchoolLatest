<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subjects', function (Blueprint $table) {
            if (! Schema::hasColumn('subjects', 'color_hex')) {
                $table->string('color_hex', 20)->default('#2563EB')->after('type');
            }
            $table->string('type', 30)->default('core')->change();
        });

        if (! Schema::hasTable('class_subject_allocations')) {
            Schema::create('class_subject_allocations', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
                $table->foreignUuid('academic_year_id')->constrained('academic_years')->cascadeOnDelete();
                $table->foreignUuid('school_class_id')->constrained('school_classes')->cascadeOnDelete();
                $table->foreignUuid('subject_id')->constrained('subjects')->cascadeOnDelete();
                $table->integer('periods_per_week')->default(5);
                $table->boolean('requires_double_period')->default(false);
                $table->timestamps();

                $table->index('tenant_id');
                $table->unique(
                    ['tenant_id', 'academic_year_id', 'school_class_id', 'subject_id'],
                    'csa_tenant_year_class_subj_unique'
                );
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('class_subject_allocations');

        if (Schema::hasColumn('subjects', 'color_hex')) {
            Schema::table('subjects', function (Blueprint $table) {
                $table->dropColumn('color_hex');
            });
        }
    }
};
