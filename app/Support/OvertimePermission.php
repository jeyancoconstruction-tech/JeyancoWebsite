<?php

namespace App\Support;

use App\Models\EmployeeChange;
use Throwable;

/**
 * Who may take overtime, on which day.
 *
 * The office chooses the workers who may (the Allow overtime action on the
 * Employees page). For everybody else the hours past their regular hours are
 * not recorded: worked or not, they are neither overtime nor pay.
 *
 * Two things keep that from reaching into what was already paid:
 *
 *   - There is no rule until somebody is allowed. Before the day the first
 *     allowance took effect, overtime is counted for anybody who worked it,
 *     as it always was — so nothing changed for anyone on the day this was
 *     built, and nothing before that day ever will.
 *   - Each change is dated. A worker allowed from the 20th is not allowed on
 *     the 19th, and one stopped from the 20th keeps the overtime of the 19th.
 *
 * It reads the dated record of the changes (EmployeeChange, kind "overtime"),
 * not the worker's own row, so a day is answered by what was true on it.
 */
final class OvertimePermission
{
    /** The day the first allowance took effect, or null while there is no rule. */
    private ?string $startsOn = null;

    /** @var array<int, list<array{on: string, allowed: bool}>> oldest first */
    private array $changes = [];

    /** Overtime schedules in force (RSC 2026-11-17): days, window length, who. */
    private array $schedules = [];

    /** Approved overtime requests: [employee id][date] => hours. */
    private array $requests = [];

    /** The site of each worker, for the schedules that name a whole site. */
    private array $siteOf = [];

    public static function load(): self
    {
        $me = new self;

        try {
            $rows = EmployeeChange::query()
                ->where('kind', EmployeeChange::OVERTIME)
                ->whereNotNull('applied_at')
                ->orderBy('effective_on')->orderBy('id')
                ->get(['employee_id', 'effective_on', 'to_id']);
        } catch (Throwable $e) {
            // A deploy is live for the minutes before its migration is run.
            // No table is no rule, and overtime is counted as it always was.
            return $me;
        }

        foreach ($rows as $row) {
            $on = $row->effective_on->toDateString();

            $me->startsOn ??= $on;
            $me->changes[$row->employee_id][] = ['on' => $on, 'allowed' => (bool) $row->to_id];
        }

        // The Administrator's schedules and the approved requests also allow
        // overtime, on their days. The rule starts the day the first of them
        // was made, never earlier, so no week already paid changes.
        try {
            $first = null;
            foreach (\App\Models\OvertimeSchedule::with('employees')->whereNull('cancelled_at')->get() as $sch) {
                $me->schedules[] = [
                    'from' => $sch->date_from->toDateString(), 'to' => $sch->date_to->toDateString(),
                    'weekdays' => array_map('intval', $sch->weekdays ?? []), 'hours' => $sch->hours(),
                    'site' => $sch->site_id ? (int) $sch->site_id : null, 'whole' => (bool) $sch->whole_site,
                    'emps' => array_flip($sch->employees->pluck('id')->map(fn ($v) => (int) $v)->all()),
                ];
                $made = $sch->created_at?->toDateString();
                if ($made && ($first === null || $made < $first)) { $first = $made; }
            }
            foreach (\App\Models\OvertimeRequest::where('status', \App\Models\OvertimeRequest::APPROVED)->get(['employee_id', 'date', 'hours', 'created_at']) as $req) {
                $d = $req->date->toDateString();
                $me->requests[(int) $req->employee_id][$d] = ($me->requests[(int) $req->employee_id][$d] ?? 0) + (float) $req->hours;
                $made = $req->created_at?->toDateString();
                if ($made && ($first === null || $made < $first)) { $first = $made; }
            }
            if (collect($me->schedules)->contains(fn ($x) => $x['whole'])) {
                $me->siteOf = \App\Models\Employee::withTrashed()->pluck('site_id', 'id')->map(fn ($v) => (int) $v)->all();
            }
            if ($first !== null && ($me->startsOn === null || $first < $me->startsOn)) {
                $me->startsOn = $first;
            }
        } catch (Throwable $e) {
            // Before the migration runs: the schedules are not there yet.
        }

        return $me;
    }

    /** Hours of overtime a schedule or an approved request gives this worker on this day (0 if none). */
    private function grantedHours(int $employeeId, string $date): float
    {
        $hours = (float) ($this->requests[$employeeId][$date] ?? 0);
        $wd = (int) date('N', strtotime($date));
        foreach ($this->schedules as $x) {
            if ($date < $x['from'] || $date > $x['to'] || ($x['weekdays'] && ! in_array($wd, $x['weekdays'], true))) {
                continue;
            }
            $names = isset($x['emps'][$employeeId]) || ($x['whole'] && $x['site'] && ($this->siteOf[$employeeId] ?? null) === $x['site']);
            if ($names) {
                $hours = max($hours, $x['hours']);
            }
        }

        return $hours;
    }

    /** Whether the standing "Allow overtime" switch is on for this worker on this day. */
    private function standing(int $employeeId, string $date): bool
    {
        $allowed = false;
        foreach ($this->changes[$employeeId] ?? [] as $change) {
            if ($change['on'] > $date) {
                break;
            }
            $allowed = $change['allowed'];
        }

        return $allowed;
    }

    /**
     * The most overtime hours payroll may count for this worker on this day:
     * null for no limit (before the rule, or the standing switch is on),
     * otherwise what the schedule's window or the approved request gives.
     */
    public function capOn(int $employeeId, string $date): ?float
    {
        if ($this->startsOn === null || $date < $this->startsOn || $this->standing($employeeId, $date)) {
            return null;
        }
        $h = $this->grantedHours($employeeId, $date);

        return $h > 0 ? $h : null;
    }

    /** The day from which only the workers allowed take overtime; null while everybody still does. */
    public function startsOn(): ?string
    {
        return $this->startsOn;
    }

    /** Whether hours past the regular hours count as overtime for this worker on this day. */
    public function allowedOn(int $employeeId, string $date): bool
    {
        if ($this->startsOn === null || $date < $this->startsOn) {
            return true;   // before there was a rule
        }

        // The standing switch, or a schedule / approved request for that day.
        return $this->standing($employeeId, $date) || $this->grantedHours($employeeId, $date) > 0;
    }
}
