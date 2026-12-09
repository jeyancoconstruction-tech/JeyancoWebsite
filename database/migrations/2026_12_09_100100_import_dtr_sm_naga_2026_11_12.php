<?php

use App\Models\Attendance;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\Site;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The SM Naga Daily Time Record for November 12–18, 2026, put in the system
 * (2026-12-09), so the payroll the system computes for those days can be set
 * beside the payroll the office paid from the same DTR.
 *
 * Read from database/data/dtr_sm_naga_2026-11-12.json, a transcription of
 * the DTR sheet: who, their job title and rate, and the hours each day. The
 * DTR has hours, not times, so an 8-hour day is written as the Day shift's
 * own morning and afternoon (no lateness, no overtime).
 *
 * Every row is marked source = 'dtr' — not a kiosk scan, and the screens say
 * so. The site and the workers are added only if they are not there yet, and
 * the days only if that worker has nothing on that date already, so running
 * it twice adds nothing. Nothing else is touched: no setting, no rate table,
 * no other worker.
 */
return new class extends Migration
{
    private const FILE = 'data/dtr_sm_naga_2026-11-12.json';

    public function up(): void
    {
        $path = database_path(self::FILE);
        if (! is_file($path)) {
            return;
        }
        $dtr = json_decode((string) file_get_contents($path), true);
        if (! is_array($dtr) || empty($dtr['workers'])) {
            return;
        }

        // Never in the way of a deploy: if anything here fails, nothing of it
        // is kept (one transaction) and the site starts as it would have.
        try {
            $this->import($dtr);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    private function import(array $dtr): void
    {
        DB::transaction(function () use ($dtr) {
            // The site: an existing Naga site if there is one, else a new one.
            $site = Site::where('name', $dtr['site'])->first()
                 ?? Site::where('name', 'like', '%Naga%')->first()
                 ?? Site::withoutEvents(fn () => Site::forceCreate(['name' => $dtr['site'], 'location' => 'Naga City']));

            $shift = DB::table('shifts')->where('name', 'Day')->first() ?? DB::table('shifts')->orderBy('id')->first();
            $am = [substr((string) ($shift->am_starts_at ?? '08:00:00'), 0, 8), substr((string) ($shift->am_ends_at ?? '12:00:00'), 0, 8)];
            $pm = [substr((string) ($shift->pm_starts_at ?? '13:00:00'), 0, 8), substr((string) ($shift->pm_ends_at ?? '17:00:00'), 0, 8)];

            $addedWorkers = 0;
            $addedDays = 0;
            foreach ($dtr['workers'] as $w) {
                $name = trim($w['first'] . ' ' . $w['last'] . (isset($w['suffix']) ? ' ' . $w['suffix'] : ''));

                $emp = Employee::withTrashed()->where('name', $name)->first();
                if (! $emp) {
                    $emp = Employee::withoutEvents(fn () => Employee::forceCreate([
                        'name'            => $name,
                        'first_name'      => $w['first'],
                        'last_name'       => $w['last'],
                        'name_suffix'     => $w['suffix'] ?? null,
                        'position'        => $w['job'],
                        'job_title'       => $w['job'],
                        'rate_per_hour'   => $w['hourly'],
                        'site_id'         => $site->id,
                        'shift_id'        => $shift?->id,
                        'status'          => Employee::STATUS_ACTIVE,
                        'employment_type' => Employee::EMPLOYMENT_DAILY,
                        'notes'           => 'Added from the SM Naga DTR (Nov 12–18, 2026), no. ' . $w['no'] . '. Daily rate ' . number_format($w['daily'], 2) . '.',
                    ]));
                    $addedWorkers++;
                }

                foreach ($w['days'] as $date => $hours) {
                    if ((float) $hours <= 0 || Attendance::where('employee_id', $emp->id)->whereDate('date', $date)->exists()) {
                        continue;
                    }
                    $sessions = (float) $hours > 4 ? ['AM' => $am, 'PM' => $pm] : ['AM' => $am];
                    foreach ($sessions as $session => [$in, $out]) {
                        Attendance::withoutEvents(fn () => Attendance::forceCreate([
                            'employee_id' => $emp->id,
                            'shift_id'    => $shift?->id,
                            'site_id'     => $site->id,
                            'date'        => $date,
                            'session'     => $session,
                            'time_in'     => Carbon::parse("$date $in")->format('Y-m-d H:i:s'),
                            'time_out'    => Carbon::parse("$date $out")->format('Y-m-d H:i:s'),
                            'source'      => 'dtr',
                        ]));
                    }
                    $addedDays++;
                }
            }

            try {
                AuditLog::record('Attendance', 'created', sprintf(
                    'SM Naga DTR (Nov 12–18, 2026) put in the system: %d workers added, %d workdays from the DTR (marked "DTR", not kiosk scans).',
                    $addedWorkers, $addedDays
                ));
            } catch (\Throwable $e) {
                report($e);
            }
        });
    }

    public function down(): void
    {
        // The days it wrote; the workers stay, as they are on the DTR.
        Attendance::where('source', 'dtr')->whereBetween('date', ['2026-11-12', '2026-11-18'])->delete();
    }
};
