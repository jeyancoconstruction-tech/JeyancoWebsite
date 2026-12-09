<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Payroll Check (RSC 2026-12: "deploy at least 1 week and check that the
 * generated payroll matches the existing Excel payroll").
 *
 * One row per Excel payroll the Administrator uploads for a week. The file
 * itself is kept (as evidence of what the system was compared with), with the
 * rows read off it and any worker the Administrator paired by hand. Nothing
 * here is ever written back to the payroll: the comparison is read-only.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('payroll_checks')) {
            return;
        }

        Schema::create('payroll_checks', function (Blueprint $table) {
            $table->id();
            $table->date('week_start');                       // the Monday of the pay week
            $table->foreignId('site_id')->nullable()->constrained('sites')->nullOnDelete();
            $table->string('file_name', 191);
            $table->string('file_type', 10);                  // csv | xls | xlsx
            $table->longText('file_data');                    // the upload, base64 — kept as evidence
            $table->string('file_hash', 64);
            $table->json('columns');                          // heading → column found
            $table->json('rows');                             // the rows read off the file
            $table->json('pairs')->nullable();                // Excel row → employee id, picked by hand
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['week_start', 'site_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payroll_checks');
    }
};
