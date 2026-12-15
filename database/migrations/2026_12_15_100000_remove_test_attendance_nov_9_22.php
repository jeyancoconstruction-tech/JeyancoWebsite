<?php

use App\Models\AuditLog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Test scans out of the SM Naga DTR weeks (2026-12-15, at the team's request).
 *
 * Weeks 46 and 47 (Nov 9–22, 2026) hold the SM Naga DTR of Nov 12–18, which
 * the payroll is checked against (₱21,300). A few scans the team made while
 * testing the kiosk fell in those weeks and showed up beside it. Those rows —
 * every attendance in that range that is not from the DTR — are removed. The
 * workers stay, and nothing outside the two weeks is touched.
 */
return new class extends Migration
{
    public function up(): void
    {
        try {
            $rows = DB::table('attendances')
                ->where('date', '>=', '2026-11-09')->where('date', '<', '2026-11-23')
                ->where(fn ($q) => $q->whereNull('source')->orWhere('source', '!=', 'dtr'));

            $count  = (clone $rows)->count();
            $people = (clone $rows)->distinct()->count('employee_id');
            $rows->delete();

            try {
                AuditLog::record('Attendance', 'deleted', sprintf(
                    'Test attendance removed from Nov 9–22, 2026 (weeks of the SM Naga DTR): %d record(s) of %d worker(s) that were not from the DTR.',
                    $count, $people
                ));
            } catch (\Throwable $e) {
                report($e);
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }

    public function down(): void
    {
        // The rows are gone; nothing to put back.
    }
};
