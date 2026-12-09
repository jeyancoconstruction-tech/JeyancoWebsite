<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Whether a worker has government contributions yet (2026-12-10).
 *
 * A worker not yet registered with SSS, PhilHealth and Pag-IBIG has none to
 * pay, so payroll deducts none of the three while this is on. Off for
 * everybody as it lands — nobody's pay changes — except the Site D workers
 * added from the SM Naga DTR, who the office says have none yet.
 * Switched on the Edit Employee page, under Government IDs.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('employees', 'no_contributions')) {
            Schema::table('employees', function (Blueprint $table) {
                $table->boolean('no_contributions')->default(false)->after('overtime_allowed');
            });
        }

        try {
            DB::table('employees')->where('notes', 'like', 'Added from the SM Naga DTR%')
                ->update(['no_contributions' => true, 'updated_at' => now()]);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('employees', 'no_contributions')) {
            Schema::table('employees', function (Blueprint $table) {
                $table->dropColumn('no_contributions');
            });
        }
    }
};
