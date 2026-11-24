<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('academic_quarters', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignUuid('academic_year_id')->constrained('academic_years')->cascadeOnDelete();
            $table->string('name'); // e.g. "Quarter 1", "Term 1"
            $table->string('code')->nullable(); // e.g. "Q1", "Q2", "Q3", "Q4"
            $table->date('start_date');
            $table->date('end_date');
            $table->date('due_date')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['tenant_id', 'academic_year_id']);
        });

        Schema::table('fee_structures', function (Blueprint $table) {
            $table->foreignUuid('academic_quarter_id')
                ->nullable()
                ->after('academic_year_id')
                ->constrained('academic_quarters')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('fee_structures', function (Blueprint $table) {
            $table->dropForeign(['academic_quarter_id']);
            $table->dropColumn('academic_quarter_id');
        });

        Schema::dropIfExists('academic_quarters');
    }
};
