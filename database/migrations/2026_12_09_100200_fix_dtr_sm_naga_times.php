<?php

use App\Models\Attendance;
use App\Models\AuditLog;
use App\Models\Employee;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The SM Naga DTR days (Nov 12–18, 2026), as the DTR has them: 8:00–12:00 and
 * 1:00–5:00, eight hours at the DTR's own rate.
 *
 * The import before this one wrote them on the Day shift's clock, which on
 * this system is set to 2:00 AM – 4:02 PM, so the days showed a 2:00 AM time
 * in and were priced at the hourly rate × 8.4. The DTR has hours, not a
 * shift, so these days — and the DTR's workers — carry no shift: the day is
 * its hours, at the rate on the DTR. Only the rows marked 'dtr' and the
 * workers that import added are touched.
 */
return new class extends Migration
{
    public function up(): void
    {
        try {
            DB::transaction(function () {
                $rows = Attendance::where('source', 'dtr')->whereBetween('date', ['2026-11-12', '2026-11-18'])->get();

                foreach ($rows as $row) {
                    $date = substr((string) $row->date, 0, 10);
                    [$in, $out] = strtoupper((string) $row->session) === 'PM' ? ['13:00:00', '17:00:00'] : ['08:00:00', '12:00:00'];
                    DB::table('attendances')->where('id', $row->id)->update([
                        'shift_id'   => null,
                        'time_in'    => "$date $in",
                        'time_out'   => "$date $out",
                        'updated_at' => now(),
                    ]);
                }

                $workers = Employee::withTrashed()->where('notes', 'like', 'Added from the SM Naga DTR%')->pluck('id');
                DB::table('employees')->whereIn('id', $workers)->update(['shift_id' => null, 'updated_at' => now()]);

                try {
                    AuditLog::record('Attendance', 'updated', sprintf(
                        'SM Naga DTR days set to the DTR\'s hours: %d sessions at 8:00–12:00 / 1:00–5:00, no shift (%d workers).',
                        $rows->count(), $workers->count()
                    ));
                } catch (\Throwable $e) {
                    report($e);
                }
            });
        } catch (\Throwable $e) {
            report($e);
        }
    }

    public function down(): void
    {
        // Nothing to undo: the days are removed by the import's own down().
    }
};
