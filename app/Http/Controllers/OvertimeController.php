<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\OvertimeRequest;
use App\Models\OvertimeSchedule;
use App\Models\Site;
use Carbon\Carbon;
use Illuminate\Http\Request;

/**
 * Workforce › Overtime (RSC 2026-11-17).
 *
 *   Schedules — the Administrator sets the days, the time, the site and who
 *               may work overtime ("time/date & who are allowed").
 *   Requests  — overtime a worker asked for at the kiosk (or the office filed
 *               for them), approved or rejected here ("request for overtime").
 *
 * Payroll reads both through App\Support\OvertimePermission: overtime is paid
 * on a scheduled or approved day, up to the hours it gives.
 */
class OvertimeController extends Controller
{
    public function index(Request $request)
    {
        $tab   = in_array($request->query('tab'), ['schedules', 'requests', 'history'], true) ? $request->query('tab') : 'schedules';
        $sites = Site::orderBy('name')->get(['id', 'name']);
        $employees = Employee::active()->orderBy('name')->get(['id', 'name', 'site_id', 'position']);

        $schedules = OvertimeSchedule::with(['employees:employees.id,employees.name', 'site:id,name', 'creator:id,name'])
            ->orderByRaw('cancelled_at is not null')->orderByDesc('date_from')->limit(60)->get();
        $pending = OvertimeRequest::with(['employee:id,name,position,site_id', 'site:id,name', 'filer:id,name'])
            ->where('status', OvertimeRequest::PENDING)->orderBy('date')->orderBy('id')->get();
        $history = OvertimeRequest::with(['employee:id,name,position', 'decider:id,name', 'site:id,name'])
            ->where('status', '!=', OvertimeRequest::PENDING)->orderByDesc('approved_at')->limit(100)->get();

        return view('overtime.index', compact('tab', 'sites', 'employees', 'schedules', 'pending', 'history'));
    }

    public function storeSchedule(Request $request)
    {
        $data = $request->validate([
            'date_from'   => 'required|date',
            'date_to'     => 'required|date|after_or_equal:date_from',
            'weekdays'    => 'nullable|array',
            'weekdays.*'  => 'integer|between:1,7',
            'starts_at'   => 'required|date_format:H:i',
            'ends_at'     => 'required|date_format:H:i|different:starts_at',
            'site_id'     => 'nullable|integer|exists:sites,id',
            'whole_site'  => 'nullable|boolean',
            'employees'   => 'nullable|array',
            'employees.*' => 'integer|exists:employees,id',
            'reason'      => 'nullable|string|max:255',
        ], [
            'date_to.after_or_equal' => 'The last day cannot be before the first day.',
            'ends_at.different'      => 'The overtime has to end at a different time than it starts.',
        ]);

        $whole = $request->boolean('whole_site');
        if ($whole && empty($data['site_id'])) {
            return back()->withInput()->withErrors(['site_id' => 'Choose the site whose workers may take this overtime.']);
        }
        if (! $whole && empty($data['employees'])) {
            return back()->withInput()->withErrors(['employees' => 'Choose the workers who may take this overtime, or the whole site.']);
        }

        $schedule = OvertimeSchedule::create([
            'date_from'  => $data['date_from'],
            'date_to'    => $data['date_to'],
            'weekdays'   => ! empty($data['weekdays']) ? array_values(array_map('intval', $data['weekdays'])) : null,
            'starts_at'  => $data['starts_at'],
            'ends_at'    => $data['ends_at'],
            'site_id'    => $data['site_id'] ?? null,
            'whole_site' => $whole,
            'reason'     => isset($data['reason']) ? trim(strip_tags($data['reason'])) : null,
            'created_by' => auth()->id(),
        ]);
        if (! $whole) {
            $schedule->employees()->sync($data['employees']);
        }

        $who = $whole ? 'the whole site ' . optional($schedule->site)->name : count($data['employees']) . ' worker(s)';
        AuditLog::record('Overtime', 'created', sprintf('Overtime scheduled %s – %s, %s, for %s%s.',
            $schedule->date_from->format('M j, Y'), $schedule->date_to->format('M j, Y'), $schedule->window(), $who,
            $schedule->reason ? ' (' . $schedule->reason . ')' : ''), $schedule);

        return redirect()->route('overtime.index', ['tab' => 'schedules'])->with('success', 'Overtime scheduled.');
    }

    public function cancelSchedule(OvertimeSchedule $schedule)
    {
        if (! $schedule->cancelled_at) {
            $schedule->update(['cancelled_at' => now()]);
            AuditLog::record('Overtime', 'updated', sprintf('Overtime schedule #%d (%s – %s, %s) cancelled.', $schedule->id,
                $schedule->date_from->format('M j'), $schedule->date_to->format('M j, Y'), $schedule->window()), $schedule);
        }

        return redirect()->route('overtime.index', ['tab' => 'schedules'])->with('success', 'Schedule cancelled.');
    }

    /** The office files a request for a worker (e.g. a crew without a kiosk). */
    public function storeRequest(Request $request)
    {
        $data = $request->validate([
            'employee_id' => 'required|integer|exists:employees,id',
            'date'        => 'required|date',
            'starts_at'   => 'required|date_format:H:i',
            'ends_at'     => 'required|date_format:H:i|different:starts_at',
            'reason'      => 'nullable|string|max:255',
        ]);

        $req = self::fileRequest(Employee::findOrFail($data['employee_id']), $data['date'], $data['starts_at'], $data['ends_at'],
            $data['reason'] ?? null, auth()->id());

        AuditLog::record('Overtime', 'created', sprintf('Overtime request filed for %s on %s, %s.',
            $req->employee->name, $req->date->format('M j, Y'), $req->window()), $req);

        return redirect()->route('overtime.index', ['tab' => 'requests'])->with('success', 'Request filed.');
    }

    public function decide(Request $request, OvertimeRequest $overtimeRequest)
    {
        $data = $request->validate([
            'decision' => 'required|in:approve,reject',
            'note'     => 'nullable|string|max:255',
        ]);

        $overtimeRequest->update([
            'status'        => $data['decision'] === 'approve' ? OvertimeRequest::APPROVED : OvertimeRequest::REJECTED,
            'approved_by'   => auth()->id(),
            'approved_at'   => now(),
            'decision_note' => $data['note'] ?? null,
        ]);

        AuditLog::record('Overtime', 'updated', sprintf('Overtime request of %s on %s (%s) %s.',
            $overtimeRequest->employee->name, $overtimeRequest->date->format('M j, Y'), $overtimeRequest->window(),
            $data['decision'] === 'approve' ? 'approved' : 'rejected'), $overtimeRequest);

        return redirect()->route('overtime.index', ['tab' => 'requests'])
            ->with('success', $data['decision'] === 'approve' ? 'Overtime approved.' : 'Overtime rejected.');
    }

    /** One request, the same whether the kiosk or the office files it. */
    public static function fileRequest(Employee $employee, string $date, string $from, string $to, ?string $reason, ?int $filedBy): OvertimeRequest
    {
        $a = Carbon::parse($date . ' ' . $from);
        $b = Carbon::parse($date . ' ' . $to);
        if ($b->lessThanOrEqualTo($a)) {
            $b->addDay();
        }

        return OvertimeRequest::create([
            'employee_id' => $employee->id,
            'site_id'     => $employee->site_id,
            'date'        => $date,
            'starts_at'   => $a->format('H:i:s'),
            'ends_at'     => $b->format('H:i:s'),
            'hours'       => round($a->diffInMinutes($b) / 60, 2),
            'reason'      => $reason ? trim(strip_tags($reason)) : null,
            'status'      => OvertimeRequest::PENDING,
            'filed_by'    => $filedBy,
        ])->load('employee');
    }

    /** Pending requests, for the badge in the sidebar. */
    public static function pendingCount(): int
    {
        try {
            return OvertimeRequest::where('status', OvertimeRequest::PENDING)->count();
        } catch (\Throwable $e) {
            return 0;
        }
    }
}
