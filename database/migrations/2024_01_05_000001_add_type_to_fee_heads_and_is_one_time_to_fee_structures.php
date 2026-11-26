<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('fee_heads') && !Schema::hasColumn('fee_heads', 'type')) {
            Schema::table('fee_heads', function (Blueprint $table) {
                $table->string('type', 20)->default('fee')->after('name');
            });
        }

        if (Schema::hasTable('fee_structures') && !Schema::hasColumn('fee_structures', 'is_one_time')) {
            Schema::table('fee_structures', function (Blueprint $table) {
                $table->boolean('is_one_time')->default(false)->after('is_admission_fee');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('fee_structures') && Schema::hasColumn('fee_structures', 'is_one_time')) {
            Schema::table('fee_structures', function (Blueprint $table) {
                $table->dropColumn('is_one_time');
            });
        }

        if (Schema::hasTable('fee_heads') && Schema::hasColumn('fee_heads', 'type')) {
            Schema::table('fee_heads', function (Blueprint $table) {
                $table->dropColumn('type');
            });
        }
    }
};
