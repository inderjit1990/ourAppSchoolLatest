<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Change fine_type enum to varchar(30) to support 'tiered' and future types
        $driver = DB::getDriverName();
        if ($driver === 'mysql') {
            DB::statement("ALTER TABLE fine_rules MODIFY COLUMN fine_type VARCHAR(30) NOT NULL");
        } elseif ($driver === 'pgsql') {
            DB::statement("ALTER TABLE fine_rules ALTER COLUMN fine_type TYPE VARCHAR(30)");
        }

        Schema::table('fine_rules', function (Blueprint $table) {
            $table->json('slabs')->nullable()->after('max_fine_cap');
        });
    }

    public function down(): void
    {
        Schema::table('fine_rules', function (Blueprint $table) {
            $table->dropColumn('slabs');
        });

        $driver = DB::getDriverName();
        if ($driver === 'mysql') {
            DB::statement("ALTER TABLE fine_rules MODIFY COLUMN fine_type ENUM('fixed', 'per_day', 'percentage') NOT NULL");
        }
    }
};
