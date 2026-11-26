<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('student_fee_ledgers') && !Schema::hasColumn('student_fee_ledgers', 'parent_ledger_id')) {
            Schema::table('student_fee_ledgers', function (Blueprint $table) {
                $table->foreignUuid('parent_ledger_id')
                    ->nullable()
                    ->after('student_id')
                    ->constrained('student_fee_ledgers')
                    ->cascadeOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('student_fee_ledgers') && Schema::hasColumn('student_fee_ledgers', 'parent_ledger_id')) {
            Schema::table('student_fee_ledgers', function (Blueprint $table) {
                $table->dropForeign(['parent_ledger_id']);
                $table->dropColumn('parent_ledger_id');
            });
        }
    }
};
