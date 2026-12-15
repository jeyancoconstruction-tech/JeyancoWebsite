<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Overtime the Administrator schedules (RSC 2026-11-17: "the admin must
 * dynamically set for overtime (time/date & who are allowed for overtime)").
 *
 * A schedule names the days (a range, optionally only some weekdays), the
 * time window, the site, and the workers — or the whole site. Payroll pays
 * overtime on those days, to those workers, up to the window's length. The
 * workers' own requests live in overtime_requests (from 2026-09-08).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('overtime_schedules')) {
            Schema::create('overtime_schedules', function (Blueprint $table) {
                $table->id();
                $table->date('date_from');
                $table->date('date_to');
                $table->json('weekdays')->nullable();          // ISO 1–7; null = every day of the range
                $table->time('starts_at');
                $table->time('ends_at');
                $table->foreignId('site_id')->nullable()->constrained('sites')->nullOnDelete();
                $table->boolean('whole_site')->default(false);
                $table->string('reason', 255)->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('cancelled_at')->nullable();
                $table->timestamps();

                $table->index(['date_from', 'date_to']);
            });
        }

        if (! Schema::hasTable('overtime_schedule_employee')) {
            Schema::create('overtime_schedule_employee', function (Blueprint $table) {
                $table->id();
                $table->foreignId('overtime_schedule_id')->constrained('overtime_schedules')->cascadeOnDelete();
                $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
                $table->unique(['overtime_schedule_id', 'employee_id'], 'ot_sched_emp_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('overtime_schedule_employee');
        Schema::dropIfExists('overtime_schedules');
    }
};
