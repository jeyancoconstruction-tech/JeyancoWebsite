<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Where an attendance row came from. Null is the kiosk (every row until now);
 * 'dtr' is a day typed in from a paper Daily Time Record, so the screens can
 * say so instead of passing it off as a scan.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('attendances', 'source')) {
            return;
        }

        Schema::table('attendances', function (Blueprint $table) {
            $table->string('source', 20)->nullable()->after('kiosk_id');
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('attendances', 'source')) {
            Schema::table('attendances', function (Blueprint $table) {
                $table->dropColumn('source');
            });
        }
    }
};
