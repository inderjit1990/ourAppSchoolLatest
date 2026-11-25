<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('academic_quarters', function (Blueprint $table) {
            $table->foreignUuid('fine_rule_id')
                ->nullable()
                ->after('due_date')
                ->constrained('fine_rules')
                ->nullOnDelete();
        });

        Schema::table('fee_structures', function (Blueprint $table) {
            $table->boolean('is_admission_fee')->default(false)->after('is_optional');
            $table->date('due_date')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('fee_structures', function (Blueprint $table) {
            $table->dropColumn('is_admission_fee');
            $table->date('due_date')->nullable(false)->change();
        });

        Schema::table('academic_quarters', function (Blueprint $table) {
            $table->dropForeign(['fine_rule_id']);
            $table->dropColumn('fine_rule_id');
        });
    }
};
