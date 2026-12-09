<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\PayrollCheck;
use Illuminate\Http\UploadedFile;

/**
 * Payroll check: the system's payroll for a week set beside the Excel payroll
 * the office made for the same week, worker by worker.
 *
 * Read-only. It reads the uploaded file and the payroll PayrollService
 * computes, and says where they agree and where they do not, and why. It
 * never writes to the payroll — a difference is corrected where it comes
 * from (attendance, the rate, a deduction), not here.
 */
class PayrollCheckService
{
    /** Two amounts within this many pesos of each other agree. */
    public const TOLERANCE = 1.00;

    /** What each heading can be called in an Excel payroll. Normalised: lower case, letters and digits only. */
    private const HEADINGS = [
        'name'  => ['name', 'names', 'employee', 'employee name', 'employees', 'worker', 'workers', 'worker name', 'full name', 'pangalan', 'name of employee', 'name of employees', 'employee s name'],
        'empno' => ['emp no', 'employee no', 'emp id', 'employee id', 'id', 'id no', 'code', 'employee code', 'emp code', 'employee number'],
        'days'  => ['days', 'day', 'no of days', 'days worked', 'total days', 'no days', 'araw', 'days of work', 'working days', 'nod'],
        'hours' => ['hours', 'hrs', 'hr', 'total hours', 'no of hours', 'hours worked', 'oras', 'total hrs'],
        'rate'  => ['rate', 'daily rate', 'rate day', 'rate per day', 'salary rate', 'basic rate', 'rate per day php', 'daily wage', 'wage'],
        'gross' => ['gross', 'gross pay', 'gross salary', 'gross amount', 'total gross', 'gross earnings', 'gross income', 'total salary', 'total pay', 'total earnings'],
        'sss'   => ['sss', 'sss contribution', 'sss premium', 'sss cont'],
        'phil'  => ['philhealth', 'phil health', 'phic', 'philhealth contribution', 'phil'],
        'pag'   => ['pag ibig', 'pagibig', 'hdmf', 'pag ibig fund', 'pag ibig contribution'],
        'vale'  => ['vale', 'cash advance', 'ca', 'advance', 'advances', 'c a', 'vale ca'],
        'net'   => ['net', 'net pay', 'net salary', 'take home', 'take home pay', 'net amount', 'total net', 'net income', 'amount received', 'net total'],
    ];

    /** The names the page shows for each heading. */
    public const LABELS = [
        'name' => 'Name', 'empno' => 'Emp. no.', 'days' => 'Days', 'hours' => 'Hours', 'rate' => 'Rate',
        'gross' => 'Gross', 'sss' => 'SSS', 'phil' => 'PhilHealth', 'pag' => 'Pag-IBIG', 'vale' => 'Vale', 'net' => 'Net',
    ];

    public function __construct(private PayrollService $payroll) {}

    // ── Reading the file ───────────────────────────────────────────────────

    /**
     * Read an uploaded payroll into [type, grid]. The grid is the first sheet's
     * cells, row by row, as text.
     *
     * @throws \RuntimeException with a message the Administrator can act on.
     */
    public function read(UploadedFile $file): array
    {
        $bytes = (string) file_get_contents($file->getRealPath());

        return $this->readBytes($bytes, $file->getClientOriginalName());
    }

    public function readBytes(string $bytes, string $name): array
    {
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));

        if ($bytes === '') {
            throw new \RuntimeException(__('The file is empty.'));
        }

        // A real .xlsx is a ZIP archive.
        if (str_starts_with($bytes, "PK\x03\x04")) {
            return ['xlsx', $this->readXlsx($bytes)];
        }

        // An old binary .xls (Excel 97–2003) cannot be read without a library.
        if (str_starts_with($bytes, "\xD0\xCF\x11\xE0")) {
            throw new \RuntimeException(__('This is an old Excel 97–2003 file. In Excel, choose File › Save As › "CSV (Comma delimited)" or "Excel Workbook (.xlsx)", then upload that.'));
        }

        // An HTML table saved as .xls — what this system's own export makes.
        if (preg_match('/<\s*(table|html)\b/i', substr($bytes, 0, 4096))) {
            return ['xls', $this->readHtmlTable($bytes)];
        }

        if (! in_array($ext, ['csv', 'txt', 'tsv', 'xls', ''], true)) {
            throw new \RuntimeException(__('Upload the payroll as CSV, .xls or .xlsx.'));
        }

        return ['csv', $this->readCsv($bytes)];
    }

    private function readCsv(string $bytes): array
    {
        $bytes = preg_replace('/^\xEF\xBB\xBF/', '', $bytes);
        if (! mb_check_encoding($bytes, 'UTF-8')) {
            $bytes = mb_convert_encoding($bytes, 'UTF-8', 'Windows-1252');
        }

        // Comma, semicolon (Excel in some regions) or tab: whichever splits
        // the first lines into the most columns.
        $head  = implode("\n", array_slice(preg_split('/\r\n|\r|\n/', $bytes), 0, 10));
        $delim = ',';
        $best  = 0;
        foreach ([',', ';', "\t"] as $d) {
            $n = substr_count($head, $d);
            if ($n > $best) { $best = $n; $delim = $d; }
        }

        $fh = fopen('php://temp', 'r+');
        fwrite($fh, $bytes);
        rewind($fh);
        $grid = [];
        while (($row = fgetcsv($fh, 0, $delim, '"', '\\')) !== false) {
            $grid[] = array_map(fn ($v) => trim((string) $v), $row);
        }
        fclose($fh);

        return $grid;
    }

    private function readHtmlTable(string $bytes): array
    {
        $dom = new \DOMDocument();
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8">' . $bytes);
        libxml_clear_errors();

        $grid = [];
        foreach ($dom->getElementsByTagName('tr') as $tr) {
            $row = [];
            foreach ($tr->childNodes as $cell) {
                if (! in_array(strtolower($cell->nodeName), ['td', 'th'], true)) {
                    continue;
                }
                $text = trim(preg_replace('/\s+/u', ' ', $cell->textContent));
                $row[] = $text;
                $span = (int) ($cell->attributes?->getNamedItem('colspan')?->nodeValue ?? 1);
                for ($i = 1; $i < $span; $i++) { $row[] = ''; }
            }
            $grid[] = $row;
        }

        return $grid;
    }

    private function readXlsx(string $bytes): array
    {
        if (! class_exists(\ZipArchive::class)) {
            throw new \RuntimeException(__('This server cannot open .xlsx files. In Excel, choose File › Save As › "CSV (Comma delimited)", then upload that.'));
        }

        $tmp = tempnam(sys_get_temp_dir(), 'pchk');
        file_put_contents($tmp, $bytes);
        $zip = new \ZipArchive();
        if ($zip->open($tmp) !== true) {
            @unlink($tmp);
            throw new \RuntimeException(__('The .xlsx file could not be opened.'));
        }

        try {
            $strings = [];
            if (($xml = $zip->getFromName('xl/sharedStrings.xml')) !== false) {
                $sx = simplexml_load_string($xml);
                foreach ($sx->si as $si) {
                    $t = '';
                    if (isset($si->t)) { $t = (string) $si->t; }
                    foreach ($si->r as $r) { $t .= (string) $r->t; }
                    $strings[] = $t;
                }
            }

            // The first sheet, as the workbook lists them.
            $sheetPath = 'xl/worksheets/sheet1.xml';
            $wb   = $zip->getFromName('xl/workbook.xml');
            $rels = $zip->getFromName('xl/_rels/workbook.xml.rels');
            if ($wb !== false && $rels !== false) {
                $wbx  = simplexml_load_string($wb);
                $first = $wbx->sheets->sheet[0] ?? null;
                if ($first) {
                    $rid = (string) $first->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'];
                    foreach (simplexml_load_string($rels)->Relationship as $rel) {
                        if ((string) $rel['Id'] === $rid) {
                            $target = ltrim((string) $rel['Target'], '/');
                            $sheetPath = str_starts_with($target, 'xl/') ? $target : 'xl/' . $target;
                        }
                    }
                }
            }

            $sheet = $zip->getFromName($sheetPath);
            if ($sheet === false) {
                throw new \RuntimeException(__('The .xlsx file has no sheet to read.'));
            }

            $grid = [];
            $sx = simplexml_load_string($sheet);
            foreach ($sx->sheetData->row as $row) {
                $r = (int) $row['r'] - 1;
                $cells = [];
                foreach ($row->c as $c) {
                    preg_match('/^([A-Z]+)/', (string) $c['r'], $m);
                    $col = 0;
                    foreach (str_split($m[1] ?? 'A') as $ch) { $col = $col * 26 + (ord($ch) - 64); }
                    $type = (string) $c['t'];
                    $v = match ($type) {
                        's'         => $strings[(int) $c->v] ?? '',
                        'inlineStr' => (string) ($c->is->t ?? ''),
                        default     => (string) $c->v,
                    };
                    $cells[$col - 1] = trim($v);
                }
                if ($cells) {
                    $line = array_fill(0, max(array_keys($cells)) + 1, '');
                    foreach ($cells as $i => $v) { $line[$i] = $v; }
                    $grid[$r] = $line;
                }
            }
            ksort($grid);

            return array_values($grid);
        } finally {
            $zip->close();
            @unlink($tmp);
        }
    }

    // ── Finding the columns and the rows ──────────────────────────────────

    private static function norm(string $s): string
    {
        $s = mb_strtolower($s);
        $s = strtr($s, ['ñ' => 'n', 'é' => 'e', '₱' => ' ', '#' => ' no ', '.' => ' ']);

        return trim(preg_replace('/[^a-z0-9]+/', ' ', $s));
    }

    /** Which heading a cell is, or null. */
    private static function headingOf(string $cell): ?string
    {
        $n = self::norm($cell);
        if ($n === '') {
            return null;
        }
        foreach (self::HEADINGS as $key => $names) {
            if (in_array($n, $names, true)) {
                return $key;
            }
        }
        // Looser: a heading that only contains the word ("GROSS PAY (PHP)").
        $words = ' ' . $n . ' ';
        foreach (['gross' => 'gross', 'net' => 'net', 'sss' => 'sss', 'philhealth' => 'phil', 'phic' => 'phil',
                  'pagibig' => 'pag', 'pag ibig' => 'pag', 'hdmf' => 'pag', 'vale' => 'vale', 'advance' => 'vale',
                  'rate' => 'rate', 'days' => 'days', 'hours' => 'hours', 'hrs' => 'hours', 'name' => 'name'] as $w => $key) {
            if (str_contains($words, ' ' . $w . ' ')) {
                return $key;
            }
        }

        return null;
    }

    /**
     * The heading row and what each column is, from the first rows of the
     * sheet: the row that names the most headings, with a Name and a Gross or
     * a Net among them.
     *
     * @return array{0:int,1:array<string,int>}
     */
    public function locate(array $grid): array
    {
        $bestRow = -1;
        $bestMap = [];
        foreach (array_slice($grid, 0, 25, true) as $r => $row) {
            $map = [];
            foreach ($row as $i => $cell) {
                $key = self::headingOf((string) $cell);
                if ($key !== null && ! isset($map[$key])) {
                    $map[$key] = $i;
                }
            }
            if (isset($map['name']) && (isset($map['gross']) || isset($map['net'])) && count($map) > count($bestMap)) {
                $bestRow = $r;
                $bestMap = $map;
            }
        }

        if ($bestRow < 0) {
            throw new \RuntimeException(__('No heading row was found. The sheet needs a row of headings with at least a Name and a Gross or Net column.'));
        }

        return [$bestRow, $bestMap];
    }

    /** "₱1,234.50", "(120.00)", "-", "48:30" → a number, or null when the cell holds none. */
    public static function number(?string $s): ?float
    {
        $s = trim((string) $s);
        if ($s === '' || in_array($s, ['-', '—', '–'], true)) {
            return $s === '' ? null : 0.0;
        }
        if (preg_match('/^(\d{1,3}):(\d{2})$/', $s, $m)) {
            return (int) $m[1] + (int) $m[2] / 60;
        }
        $neg = (bool) preg_match('/^\(.*\)$/', $s) || str_starts_with($s, '-') || str_starts_with($s, '−');
        $s = preg_replace('/[^0-9.]/', '', str_replace(',', '', $s));
        if ($s === '' || ! is_numeric($s)) {
            return null;
        }

        return $neg ? -(float) $s : (float) $s;
    }

    /**
     * The workers' rows under the heading row. A row without a name, or a
     * TOTAL row, is not a worker.
     */
    public function extract(array $grid): array
    {
        [$head, $map] = $this->locate($grid);

        $rows = [];
        foreach (array_slice($grid, $head + 1) as $line) {
            $name = trim((string) ($line[$map['name']] ?? ''));
            $n = self::norm($name);
            if ($n === '' || preg_match('/^(grand |sub )?totals?\b/', $n) || preg_match('/^(prepared|checked|approved|received|noted)\b/', $n)) {
                continue;
            }
            $row = ['name' => $name];
            foreach (array_keys(self::HEADINGS) as $key) {
                if ($key === 'name') { continue; }
                if (! isset($map[$key])) { continue; }
                $cell = (string) ($line[$map[$key]] ?? '');
                $row[$key] = $key === 'empno' ? trim($cell) : self::number($cell);
            }
            // A name with no figure at all is a label, not a worker.
            $figures = array_filter(array_diff_key($row, ['name' => 1, 'empno' => 1]), fn ($v) => $v !== null);
            if (! $figures) {
                continue;
            }
            $rows[] = $row;
        }

        if (! $rows) {
            throw new \RuntimeException(__('The heading row was found, but no worker rows under it.'));
        }

        return [$map, $rows];
    }

    // ── The system's side ─────────────────────────────────────────────────

    /** The system's payroll for the week, one compact row per worker. */
    public function systemRows(string $from, string $to, ?int $siteId): array
    {
        $data = $this->payroll->computeForRange($from, $to);
        $employees = $data['employees'];
        $held = $data['held'] ?? [];

        if ($siteId) {
            $onSite = Employee::withTrashed()->where('site_id', $siteId)->pluck('id')->all();
            $employees = array_values(array_filter($employees, fn ($e) => in_array((int) $e['employee_id'], $onSite, true)));
        }

        $rows = [];
        foreach ($employees as $e) {
            $t = $e['totals'];
            $s = ['sss' => 0, 'phil' => 0, 'pag' => 0, 'tax' => 0, 'vale' => 0, 'other' => 0];
            $rate = null;
            foreach ($e['periods'] as $p) {
                $s['sss']   += $p['sssDeduction'] ?? 0;
                $s['phil']  += $p['philhealthDeduction'] ?? 0;
                $s['pag']   += $p['pagibigDeduction'] ?? 0;
                $s['tax']   += $p['withholdingTax'] ?? 0;
                $s['vale']  += $p['vale'] ?? 0;
                $s['other'] += $p['manualDeductions'] ?? 0;
                $rate ??= $p['dailyRate'] ?? null;
            }
            $id = (int) $e['employee_id'];
            $rows[$id] = [
                'id'    => $id,
                'name'  => $e['name'],
                'code'  => '#' . str_pad((string) $id, 4, '0', STR_PAD_LEFT),
                'days'  => (float) $t['workdays'],
                'hours' => round(($t['minutes'] ?? 0) / 60, 2),
                'rate'  => $rate !== null ? (float) $rate : null,
                'gross' => (float) $t['gross'],
                'bonus' => (float) $t['bonus'],
                'net'   => (float) $t['net'],
                'held'  => count($held[$id] ?? []),
            ] + array_map(fn ($v) => round($v, 2), $s);
        }

        return $rows;
    }

    // ── Pairing the rows ──────────────────────────────────────────────────

    private static function tokens(string $name): array
    {
        $t = array_filter(explode(' ', self::norm($name)), fn ($w) => strlen($w) > 1 && ! in_array($w, ['jr', 'sr', 'ii', 'iii', 'iv', 'dela', 'de', 'del', 'la', 'delos', 'los', 'san', 'sta'], true));

        return array_values(array_unique($t));
    }

    private static function likeness(array $a, array $b): float
    {
        if (! $a || ! $b) {
            return 0.0;
        }
        $common = count(array_intersect($a, $b));
        if ($common === 0) {
            return 0.0;
        }
        // "Juan Cruz" against "Cruz, Juan Santos": every word of the shorter is in the longer.
        if ($common === min(count($a), count($b)) && $common >= 2) {
            return 0.9 + 0.1 * $common / max(count($a), count($b));
        }

        return $common / count(array_unique(array_merge($a, $b)));
    }

    /**
     * Excel row index → employee id. By hand first, then by employee number,
     * then by name (the closest, if it is close enough and not taken).
     */
    public function pair(array $excelRows, array $system, array $byHand): array
    {
        $everyone = Employee::withTrashed()->get(['id', 'name'])->keyBy('id');
        $pairs = [];
        $taken = [];

        foreach ($byHand as $i => $empId) {
            if (isset($excelRows[$i])) {
                $pairs[$i] = (int) $empId ?: null;          // 0 = "no one"
                if ($empId) { $taken[(int) $empId] = true; }
            }
        }

        foreach ($excelRows as $i => $row) {
            if (array_key_exists($i, $pairs) || empty($row['empno'])) { continue; }
            $no = (int) ltrim(preg_replace('/\D/', '', (string) $row['empno']), '0');
            if ($no && $everyone->has($no) && ! isset($taken[$no])) {
                $pairs[$i] = $no;
                $taken[$no] = true;
            }
        }

        // Names: every candidate pair scored, the closest settled first.
        $cand = [];
        $pool = $everyone->map(fn ($e) => self::tokens($e->name));
        foreach ($excelRows as $i => $row) {
            if (array_key_exists($i, $pairs)) { continue; }
            $tk = self::tokens($row['name']);
            foreach ($pool as $id => $et) {
                $score = self::likeness($tk, $et);
                // Someone paid this week is likelier than someone who was not.
                if ($score >= 0.6) { $cand[] = [$score + (isset($system[$id]) ? 0.05 : 0), $i, (int) $id]; }
            }
        }
        usort($cand, fn ($x, $y) => $y[0] <=> $x[0]);
        foreach ($cand as [, $i, $id]) {
            if (array_key_exists($i, $pairs) || isset($taken[$id])) { continue; }
            $pairs[$i] = $id;
            $taken[$id] = true;
        }

        return $pairs;
    }

    // ── The comparison ────────────────────────────────────────────────────

    public function compare(PayrollCheck $check): array
    {
        $from   = $check->week_start->toDateString();
        $to     = $check->week_start->copy()->addDays(6)->toDateString();
        $system = $this->systemRows($from, $to, $check->site_id);
        $excel  = $check->rows ?? [];
        $pairs  = $this->pair($excel, $system, $check->pairs ?? []);
        $names  = Employee::withTrashed()->whereIn('id', array_filter($pairs))->pluck('name', 'id');
        $has    = $check->columns ?? [];

        $lines = [];
        $seen  = [];
        foreach ($excel as $i => $x) {
            $id = $pairs[$i] ?? null;
            if (! $id) {
                $lines[] = ['row' => $i, 'result' => 'missing', 'excel' => $x, 'system' => null, 'name' => $x['name'],
                            'why' => [__('No worker in the system goes by this name. Pick one, if it is someone the system knows by another name.')]];
                continue;
            }
            $seen[$id] = true;
            $s = $system[$id] ?? ['id' => $id, 'name' => $names[$id] ?? ('#' . $id), 'code' => '#' . str_pad((string) $id, 4, '0', STR_PAD_LEFT),
                                  'days' => 0, 'hours' => 0, 'rate' => null, 'gross' => 0, 'bonus' => 0, 'net' => 0, 'held' => 0,
                                  'sss' => 0, 'phil' => 0, 'pag' => 0, 'tax' => 0, 'vale' => 0, 'other' => 0, 'none' => true];
            $lines[] = $this->line($i, $x, $s, $has, (bool) ($check->pairs[$i] ?? false));
        }

        foreach ($system as $id => $s) {
            if (isset($seen[$id]) || ($s['net'] == 0 && $s['gross'] == 0)) { continue; }
            $lines[] = ['row' => null, 'result' => 'extra', 'excel' => null, 'system' => $s, 'name' => $s['name'],
                        'why' => [__('Paid in the system this week, but not on the Excel payroll.')]];
        }

        $compared = array_filter($lines, fn ($l) => in_array($l['result'], ['match', 'diff'], true));
        $matched  = count(array_filter($compared, fn ($l) => $l['result'] === 'match'));
        $netDiff  = round(array_sum(array_map(fn ($l) => $l['diff'] ?? 0, $compared)), 2);

        return [
            'lines'    => $lines,
            'compared' => count($compared),
            'matched'  => $matched,
            'different'=> count($compared) - $matched,
            'missing'  => count(array_filter($lines, fn ($l) => $l['result'] === 'missing')),
            'extra'    => count(array_filter($lines, fn ($l) => $l['result'] === 'extra')),
            'netDiff'  => $netDiff,
            'excelNet' => round(array_sum(array_map(fn ($l) => $l['excel']['net'] ?? 0, $compared)), 2),
            'systemNet'=> round(array_sum(array_map(fn ($l) => $l['system']['net'] ?? 0, $compared)), 2),
        ];
    }

    /** One worker on both sides: what differs, and the reasons line by line. */
    private function line(int $i, array $x, array $s, array $has, bool $byHand): array
    {
        $peso = fn ($v) => '₱' . number_format((float) $v, 2);
        $off  = fn ($a, $b, $tol) => $a !== null && $b !== null && abs((float) $a - (float) $b) > $tol;
        $why  = [];

        if (! empty($s['none'])) {
            $why[] = __('The system computed no pay for this worker this week (no attendance recorded).');
        }

        // Days, hours and the rate: what the gross is made of.
        if (isset($has['days']) && $off($s['days'], $x['days'] ?? null, 0.01)) {
            $why[] = __('Days: system :s, Excel :e.', ['s' => rtrim(rtrim(number_format($s['days'], 2), '0'), '.'), 'e' => rtrim(rtrim(number_format($x['days'], 2), '0'), '.')])
                   . ($s['days'] < $x['days'] ? ' ' . __('Check Attendance for missed time-ins or time-outs.') : '');
        }
        $notes = [];
        if (! empty($s['held'])) {
            $notes[] = trans_choice(':n day is waiting for review on Attendance and is not paid yet.|:n days are waiting for review on Attendance and are not paid yet.', $s['held'], ['n' => $s['held']]);
        }
        if (isset($has['hours']) && $off($s['hours'], $x['hours'] ?? null, 0.1)) {
            $why[] = __('Hours: system :s h, Excel :e h.', ['s' => number_format($s['hours'], 2), 'e' => number_format($x['hours'], 2)]);
        }
        if (isset($has['rate']) && isset($x['rate']) && $s['rate'] !== null) {
            // The Excel may list the rate a day or an hour.
            $hourly = $s['rate'] / 8;
            if ($off($s['rate'], $x['rate'], self::TOLERANCE) && $off($hourly, $x['rate'], 0.05)) {
                $why[] = __('Daily rate: system :s, Excel :e. Check the labor type\'s rate.', ['s' => $peso($s['rate']), 'e' => $peso($x['rate'])]);
            }
        }
        if (isset($has['gross']) && $off($s['gross'], $x['gross'] ?? null, self::TOLERANCE)) {
            $why[] = __('Gross: system :s, Excel :e (:d).', ['s' => $peso($s['gross']), 'e' => $peso($x['gross']), 'd' => ($s['gross'] > $x['gross'] ? '+' : '−') . $peso(abs($s['gross'] - $x['gross']))]);
        }

        // Deductions, one by one.
        foreach (['sss' => 'SSS', 'phil' => 'PhilHealth', 'pag' => 'Pag-IBIG', 'vale' => __('Vale')] as $k => $label) {
            if (isset($has[$k]) && $off($s[$k], $x[$k] ?? null, self::TOLERANCE)) {
                $why[] = __(':what: system :s, Excel :e.', ['what' => $label, 's' => $peso($s[$k]), 'e' => $peso($x[$k] ?? 0)]);
            }
        }

        $diff = null;
        $result = 'match';
        if (isset($has['net']) && isset($x['net'])) {
            $diff = round($s['net'] - $x['net'], 2);
            if (abs($diff) > self::TOLERANCE) {
                $result = 'diff';
                // What the Excel has no column for, but the system pays or takes.
                $extras = [];
                if ($s['bonus'] > 0) { $extras[] = __('adds a :a bonus', ['a' => $peso($s['bonus'])]); }
                if ($s['tax'] > 0) { $extras[] = __('withholds :a tax', ['a' => $peso($s['tax'])]); }
                if ($s['other'] > 0) { $extras[] = __('takes :a other deductions', ['a' => $peso($s['other'])]); }
                if ($extras) {
                    $why[] = __('The system :list.', ['list' => implode(', ', $extras)]);
                }
                $why[] = __('Net: system :s, Excel :e.', ['s' => $peso($s['net']), 'e' => $peso($x['net'])]);
            }
        }
        if (isset($has['gross']) && isset($x['gross']) && $off($s['gross'], $x['gross'], self::TOLERANCE)) {
            $result = 'diff';
        }
        if ($diff === null && isset($x['gross'])) {
            $diff = round($s['gross'] - $x['gross'], 2);
        }

        if ($result === 'match') {
            $why = array_merge([__('Same as the Excel payroll, within ₱1.00.')], $notes);
        } else {
            $why = array_merge($why ?: [__('The totals differ, but no column on the Excel says where.')], $notes);
        }

        return ['row' => $i, 'result' => $result, 'excel' => $x, 'system' => $s, 'name' => $s['name'], 'diff' => $diff, 'why' => $why, 'byHand' => $byHand];
    }
}
