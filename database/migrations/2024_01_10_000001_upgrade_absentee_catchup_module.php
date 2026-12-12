<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('absentee_catchup_packs', function (Blueprint $table) {
            $table->string('status', 20)->default('unread')->change();
            if (!Schema::hasColumn('absentee_catchup_packs', 'completed_at')) {
                $table->timestamp('completed_at')->nullable()->after('viewed_at');
            }
        });

        Schema::create('absentee_catchup_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignUuid('catchup_pack_id')->constrained('absentee_catchup_packs')->cascadeOnDelete();
            $table->foreignUuid('subject_id')->constrained('subjects')->cascadeOnDelete();
            $table->enum('item_type', ['lecture_note', 'homework', 'online_test'])->default('lecture_note');
            $table->uuid('reference_id');
            $table->string('title');
            $table->boolean('is_acknowledged')->default(false);
            $table->timestamp('acknowledged_at')->nullable();
            $table->timestamps();

            $table->index('tenant_id');
            $table->unique(['catchup_pack_id', 'item_type', 'reference_id'], 'aci_pack_type_ref_unique');
        });

        Schema::create('catchup_doubts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignUuid('catchup_item_id')->constrained('absentee_catchup_items')->cascadeOnDelete();
            $table->foreignUuid('asked_by_user_id')->constrained('users')->cascadeOnDelete();
            $table->text('question');
            $table->text('teacher_reply')->nullable();
            $table->foreignUuid('replied_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('replied_at')->nullable();
            $table->timestamps();

            $table->index('tenant_id');
            $table->index(['tenant_id', 'catchup_item_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('catchup_doubts');
        Schema::dropIfExists('absentee_catchup_items');
        Schema::table('absentee_catchup_packs', function (Blueprint $table) {
            if (Schema::hasColumn('absentee_catchup_packs', 'completed_at')) {
                $table->dropColumn('completed_at');
            }
        });
    }
};
