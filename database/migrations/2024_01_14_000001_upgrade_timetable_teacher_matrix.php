<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('teacher_workloads')) {
            Schema::create('teacher_workloads', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
                $table->foreignUuid('teacher_id')->constrained('users')->cascadeOnDelete();
                $table->string('employee_code')->nullable();
                $table->string('designation')->nullable();
                $table->integer('max_periods_per_day')->default(6);
                $table->integer('max_periods_per_week')->default(30);
                $table->json('qualified_subject_ids')->nullable();
                $table->timestamps();

                $table->index('tenant_id');
                $table->unique(['tenant_id', 'teacher_id'], 'tt_workload_tenant_teacher_unique');
            });
        }

        if (! Schema::hasColumn('teacher_leaves', 'leave_type')) {
            Schema::table('teacher_leaves', function (Blueprint $table) {
                $table->enum('leave_type', ['full_day', 'first_half', 'second_half'])
                    ->default('full_day')
                    ->after('reason');
            });
        }

        $driver = DB::getDriverName();

        if ($driver === 'mysql') {
            Schema::table('timetable_slots', function (Blueprint $table) {
                $table->dropForeign(['teacher_id']);
                $table->dropUnique('tt_slot_teacher_unique');
            });

            Schema::table('timetable_slots', function (Blueprint $table) {
                $table->uuid('teacher_id')->nullable()->change();
                $table->foreign('teacher_id')->references('id')->on('users')->nullOnDelete();
                $table->unique(
                    ['tenant_id', 'academic_year_id', 'teacher_id', 'day_of_week', 'timetable_period_id'],
                    'timetable_slots_teacher_period_unique'
                );
            });
        } else {
            // PostgreSQL & SQLite
            if ($driver === 'pgsql') {
                DB::statement('ALTER TABLE timetable_slots DROP CONSTRAINT IF EXISTS tt_slot_teacher_unique');
                DB::statement('DROP INDEX IF EXISTS tt_slot_teacher_unique');
            } else {
                Schema::table('timetable_slots', function (Blueprint $table) {
                    $table->dropUnique('tt_slot_teacher_unique');
                });
            }

            Schema::table('timetable_slots', function (Blueprint $table) {
                $table->uuid('teacher_id')->nullable()->change();
            });

            DB::statement(
                'CREATE UNIQUE INDEX timetable_slots_teacher_period_unique ON timetable_slots (tenant_id, academic_year_id, teacher_id, day_of_week, timetable_period_id) WHERE teacher_id IS NOT NULL'
            );
        }
    }

    public function down(): void
    {
        $driver = DB::getDriverName();

        if ($driver === 'mysql') {
            Schema::table('timetable_slots', function (Blueprint $table) {
                $table->dropForeign(['teacher_id']);
                $table->dropUnique('timetable_slots_teacher_period_unique');
            });
        } else {
            DB::statement('DROP INDEX IF EXISTS timetable_slots_teacher_period_unique');
        }

        Schema::table('timetable_slots', function (Blueprint $table) {
            $table->uuid('teacher_id')->nullable(false)->change();
            if ($driver === 'mysql') {
                $table->foreign('teacher_id')->references('id')->on('users')->cascadeOnDelete();
            }
            $table->unique(
                ['tenant_id', 'academic_year_id', 'teacher_id', 'day_of_week', 'timetable_period_id'],
                'tt_slot_teacher_unique'
            );
        });

        if (Schema::hasColumn('teacher_leaves', 'leave_type')) {
            Schema::table('teacher_leaves', function (Blueprint $table) {
                $table->dropColumn('leave_type');
            });
        }

        Schema::dropIfExists('teacher_workloads');
    }
};
