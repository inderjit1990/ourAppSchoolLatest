<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('import_batches', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignUuid('uploaded_by')->constrained('users')->cascadeOnDelete();
            $table->enum('import_type', [
                'students_and_parents',
                'staff',
                'fee_structures',
                'opening_fee_dues',
            ]);
            $table->string('file_name');
            $table->string('file_path');
            $table->enum('status', [
                'validated',
                'validation_failed',
                'processing',
                'completed',
                'failed',
            ])->default('validated');
            $table->integer('total_rows')->default(0);
            $table->integer('valid_rows')->default(0);
            $table->integer('error_rows')->default(0);
            $table->integer('imported_count')->default(0);
            $table->json('options')->nullable();
            $table->timestamp('committed_at')->nullable();
            $table->timestamps();

            $table->index('tenant_id');
            $table->index(['tenant_id', 'import_type']);
            $table->index(['tenant_id', 'status']);
        });

        Schema::create('import_row_errors', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignUuid('import_batch_id')->constrained('import_batches')->cascadeOnDelete();
            $table->integer('row_number');
            $table->string('identifier')->nullable();
            $table->json('raw_data')->nullable();
            $table->json('errors');
            $table->timestamps();

            $table->index('tenant_id');
            $table->index(['import_batch_id', 'row_number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('import_row_errors');
        Schema::dropIfExists('import_batches');
    }
};
