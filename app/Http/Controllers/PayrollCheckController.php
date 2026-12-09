<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\PayrollCheck;
use App\Models\Site;
use App\Services\PayrollCheckService;
use Carbon\Carbon;
use Illuminate\Http\Request;

/**
 * Payroll Records › Payroll check (RSC 2026-12): the system's payroll for a
 * week beside the Excel payroll the office made for it.
 *
 * Administrator only, and read-only: it keeps the uploaded file as evidence
 * and remembers which worker an Excel row is, and nothing else. The payroll
 * itself is never touched here.
 */
class PayrollCheckController extends Controller
{
    public function __construct(private PayrollCheckService $checker) {}

    public function index(Request $request)
    {
        $siteId = $this->siteId($request);
        $sites  = Site::orderBy('name')->get(['id', 'name']);

        // A check picked from the list opens on its own week and site.
        $check = null;
        if ($request->filled('check')) {
            $check = PayrollCheck::find((int) $request->input('check'));
            if ($check) {
                $siteId = $check->site_id;
            }
        }

        $monday = $check?->week_start?->copy() ?? $this->monday($request);

        // No site asked for: open on the site the week's latest upload is for.
        if (! $check && ! $request->has('site')) {
            $siteId = PayrollCheck::whereDate('week_start', $monday->toDateString())->latest('id')->value('site_id');
        }

        $uploads = PayrollCheck::with(['uploader:id,name', 'site:id,name'])
            ->whereDate('week_start', $monday->toDateString())
            ->when($siteId, fn ($q) => $q->where('site_id', $siteId), fn ($q) => $q->whereNull('site_id'))
            ->latest('id')
            ->get(['id', 'week_start', 'site_id', 'file_name', 'file_type', 'columns', 'uploaded_by', 'created_at']);

        $check ??= $uploads->first() ? PayrollCheck::find($uploads->first()->id) : null;
        $result = $check ? $this->checker->compare($check) : null;

        // Every week that has an upload, newest first, to jump to.
        $weeks = PayrollCheck::selectRaw('week_start, site_id, count(*) as n')
            ->groupBy('week_start', 'site_id')->orderByDesc('week_start')->limit(12)->get();

        $employees = $result ? Employee::withTrashed()->orderBy('name')->get(['id', 'name', 'deleted_at']) : collect();

        return view('payroll-check', compact('monday', 'siteId', 'sites', 'uploads', 'check', 'result', 'weeks', 'employees'));
    }

    public function store(Request $request)
    {
        $request->validate([
            'file' => ['required', 'file', 'max:5120'],
            'week' => ['required', 'regex:/^\d{4}-W\d{1,2}$/'],
        ], [
            'file.required' => __('Choose the Excel payroll to upload.'),
            'file.max'      => __('The file is larger than 5 MB.'),
        ]);

        $file   = $request->file('file');
        $monday = $this->monday($request);
        $siteId = $this->siteId($request);
        $bytes  = (string) file_get_contents($file->getRealPath());

        try {
            [$type, $grid]   = $this->checker->readBytes($bytes, $file->getClientOriginalName());
            [$columns, $rows] = $this->checker->extract($grid);
        } catch (\RuntimeException $e) {
            return back()->withErrors(['file' => $e->getMessage()])->withInput();
        }

        $check = PayrollCheck::create([
            'week_start'  => $monday->toDateString(),
            'site_id'     => $siteId,
            'file_name'   => mb_substr($file->getClientOriginalName(), 0, 191),
            'file_type'   => $type,
            'file_data'   => base64_encode($bytes),
            'file_hash'   => hash('sha256', $bytes),
            'columns'     => $columns,
            'rows'        => $rows,
            'pairs'       => [],
            'uploaded_by' => auth()->id(),
        ]);

        $r = $this->checker->compare($check);
        AuditLog::record('Payroll', 'created', sprintf(
            'Payroll check, week %d of %d%s: "%s" — %d of %d workers matched the system (net difference ₱%s).',
            $monday->isoWeek, $monday->isoWeekYear, $siteId ? ' (' . Site::find($siteId)?->name . ')' : '',
            $check->file_name, $r['matched'], $r['compared'], number_format($r['netDiff'], 2)
        ), $check);

        return redirect()->route('payroll-check', ['check' => $check->id])
            ->with('success', __(':n rows read from :file.', ['n' => count($rows), 'file' => $check->file_name]));
    }

    /** Say which worker an Excel row is, when the names do not match. */
    public function pair(Request $request, PayrollCheck $check)
    {
        $data = $request->validate([
            'row'         => ['required', 'integer', 'min:0'],
            'employee_id' => ['nullable', 'integer'],
        ]);
        abort_unless(isset(($check->rows ?? [])[$data['row']]), 404);

        $empId = (int) ($data['employee_id'] ?? 0);
        if ($empId && ! Employee::withTrashed()->whereKey($empId)->exists()) {
            return back()->withErrors(['pair' => __('That employee was not found.')]);
        }

        $pairs = $check->pairs ?? [];
        $pairs[$data['row']] = $empId;
        $check->pairs = $pairs;
        $check->save();

        $who = $empId ? Employee::withTrashed()->find($empId)?->name : __('no one');
        AuditLog::record('Payroll', 'updated', sprintf('Payroll check #%d: Excel row "%s" paired with %s.',
            $check->id, $check->rows[$data['row']]['name'] ?? '', $who), $check);

        return redirect()->route('payroll-check', ['check' => $check->id])->with('success', __('Paired.'));
    }

    /** The file as it was uploaded — the evidence. */
    public function file(PayrollCheck $check)
    {
        $mime = ['csv' => 'text/csv', 'xls' => 'application/vnd.ms-excel',
                 'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'][$check->file_type] ?? 'application/octet-stream';

        return response(base64_decode($check->file_data), 200, [
            'Content-Type'        => $mime,
            'Content-Disposition' => 'attachment; filename="' . str_replace('"', '', $check->file_name) . '"',
        ]);
    }

    /** The comparison as CSV, for Excel. */
    public function export(PayrollCheck $check)
    {
        $r = $this->checker->compare($check);
        $label = ['match' => 'Matched', 'diff' => 'Different', 'missing' => 'Not in system', 'extra' => 'Not in Excel'];
        $n = fn ($v) => $v === null ? '' : number_format((float) $v, 2, '.', '');

        $out = fopen('php://temp', 'r+');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, ['Payroll check', 'Week ' . $check->week_start->isoWeek . ' (' . $check->week_start->format('m/d/Y') . ' – ' . $check->week_start->copy()->addDays(6)->format('m/d/Y') . ')',
                       $check->site?->name ?? 'All sites', 'File: ' . $check->file_name]);
        fputcsv($out, ['Compared', $r['compared'], 'Matched (±1.00)', $r['matched'], 'Different', $r['different'], 'Net difference', $n($r['netDiff'])]);
        fputcsv($out, []);
        fputcsv($out, ['Worker', 'Excel name', 'System days', 'Excel days', 'System hours', 'Excel hours', 'System rate/day', 'Excel rate',
                       'System gross', 'Excel gross', 'System net', 'Excel net', 'Difference', 'Result', 'Why']);
        foreach ($r['lines'] as $l) {
            $s = $l['system'] ?? [];
            $x = $l['excel'] ?? [];
            fputcsv($out, [
                $s['name'] ?? '', $x['name'] ?? '',
                $s['days'] ?? '', $x['days'] ?? '', $n($s['hours'] ?? null), $n($x['hours'] ?? null), $n($s['rate'] ?? null), $n($x['rate'] ?? null),
                $n($s['gross'] ?? null), $n($x['gross'] ?? null), $n($s['net'] ?? null), $n($x['net'] ?? null),
                $n($l['diff'] ?? null), $label[$l['result']], implode(' ', $l['why']),
            ]);
        }
        rewind($out);
        $csv = stream_get_contents($out);
        fclose($out);

        $name = 'payroll-check_week-' . $check->week_start->isoWeek . '_' . $check->week_start->toDateString() . '.csv';

        return response($csv, 200, [
            'Content-Type'        => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $name . '"',
        ]);
    }

    private function monday(Request $request): Carbon
    {
        $week = (string) $request->input('week', '');
        if (preg_match('/^(\d{4})-W(\d{1,2})$/', $week, $m)) {
            return Carbon::now()->setISODate((int) $m[1], (int) $m[2], 1)->startOfDay();
        }
        // The last week that has an upload, else the week just finished.
        $last = PayrollCheck::max('week_start');

        return $last ? Carbon::parse($last)->startOfDay() : Carbon::now()->subWeek()->startOfWeek(Carbon::MONDAY);
    }

    private function siteId(Request $request): ?int
    {
        $id = (int) $request->input('site', 0);

        return $id > 0 && Site::whereKey($id)->exists() ? $id : null;
    }
}
