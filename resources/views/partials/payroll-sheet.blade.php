{{-- Payroll Records › Sheet view (2026-11-25). The week's breakdown laid out
     as a spreadsheet: column letters, row numbers, a formula bar and a status
     bar. Every figure is the one PayrollService computed — the formulas show
     how each was made, they do not compute anything of their own. Only the
     Administrator can change a cell, and only Bonus, only in the pay period
     running now: it adds a bonus grant (the same record Employees › Bonus
     makes), so the payroll pays it the way it pays any other.
     Included from payroll-records.blade.php — the breakdown's only layout
     since 2026-12-10, for a week or a day. The former table's parts live on
     here: the worker's notes (late, leave, in review) and the payslip, opened
     from the icon on the name or by double-clicking it. --}}
@php
    $shCols = [['k' => 'name', 'h' => __('Employee')], ['k' => 'shift', 'h' => __('Shift')], ['k' => 'days', 'h' => __('Days')],
               ['k' => 'hours', 'h' => __('Hours')], ['k' => 'rate', 'h' => __('Rate / hr')], ['k' => 'regular', 'h' => __('Basic')],
               ['k' => 'overtime', 'h' => __('Overtime')]];
    if ($showNight) { $shCols[] = ['k' => 'night', 'h' => __('Night diff')]; }
    $shCols[] = ['k' => 'rest', 'h' => __('Rest day')];
    $shCols[] = ['k' => 'holiday', 'h' => __('Holiday')];
    if ($showLeave) { $shCols[] = ['k' => 'leave', 'h' => __('Paid leave')]; }
    foreach ([['gross', __('Gross')], ['ded', __('Deductions')], ['bonus', __('Bonus')], ['net', __('Net pay')]] as [$k, $h]) { $shCols[] = ['k' => $k, 'h' => $h]; }
    $L = [];
    foreach ($shCols as $i => $c) { $L[$c['k']] = chr(65 + $i); }
    $earnKeys  = array_values(array_filter(array_column($shCols, 'k'), fn ($k) => in_array($k, ['regular', 'overtime', 'night', 'rest', 'holiday', 'leave'], true)));
    $firstEarn = $L[$earnKeys[0]];
    $lastEarn  = $L[end($earnKeys)];
    $num = fn ($v) => number_format((float) $v, 2, '.', ',');
    $lastRow = count($employees) + 1;

    // The pay period running now is the only one a bonus can be added to.
    $shToday  = now()->toDateString();
    $canBonus = (bool) auth()->user()?->isAdmin() && $shToday >= $start->toDateString() && $shToday <= $end->toDateString();
    $bonusWhy = ! auth()->user()?->isAdmin() ? __('Only the Administrator can change a cell.')
              : ($canBonus ? __('Double-click to add a bonus for this week.') : __('This week is closed: a bonus can be added only to the pay period running now.'));

    $sheetRows = [];
    foreach (array_values($employees) as $i => $emp) {
        $s = $slips[$emp['employee_id']];
        $r = $i + 2;
        $E = $L['rate'] . $r;
        $parts = array_filter(['SSS' => $s['sss'], 'PhilHealth' => $s['phil'], 'Pag-IBIG' => $s['pag'], 'Tax' => $s['tax'],
                               'Vale' => $s['vale'], 'Advance' => $s['advance'], 'Other' => $s['other']], fn ($v) => (float) $v > 0);
        $dedF = $parts ? '=−(' . implode(' + ', array_map(fn ($k, $v) => $k . ' ' . $num($v), array_keys($parts), $parts)) . ')' : '=0';
        $sheetRows[] = ['id' => $s['id'], 'r' => $r, 'slip' => $s, 'cells' => [
            'name'     => ['t' => $s['name'], 'sub' => $s['code'], 'f' => __('From the employee record'), 'lock' => true],
            'shift'    => ['t' => $s['shift'] ?? '—', 'f' => __('From the employee\'s shift'), 'lock' => true],
            'days'     => ['t' => $s['workdays'], 'v' => $s['workdays'], 'f' => __('Days worked, from attendance'), 'lock' => true],
            'hours'    => ['t' => $s['duration'], 'sub' => $s['otDur'] !== '' ? '+' . $s['otDur'] . ' OT' : '', 'f' => __('Hours worked, from attendance'), 'lock' => true],
            'rate'     => ['v' => $s['rate'], 'f' => __('From the labor type') . ' · ' . $peso($s['dailyRate']) . '/' . __('day') . ' ÷ 8', 'lock' => true],
            'regular'  => ['v' => $s['regular'], 'f' => '=ROUND(regular hours × ' . $E . ', 2)'],
            'overtime' => ['v' => $s['overtime'], 'f' => '=ROUND(OT hours × ' . $E . ' × ' . $otPct . '%, 2)'],
            'night'    => ['v' => $s['night'], 'f' => '=ROUND(night hours × ' . $E . ' × night differential, 2)'],
            'rest'     => ['v' => $s['rest'], 'f' => '=ROUND(rest-day hours × ' . $E . ' × ' . $restPct . '%, 2)'],
            'holiday'  => ['v' => $s['holiday'], 'f' => '=ROUND(holiday hours × ' . $E . ' × holiday rate, 2)'],
            'leave'    => ['v' => $s['leave'], 'f' => '=ROUND(leave days × daily rate, 2)'],
            'gross'    => ['v' => $s['gross'], 'f' => '=SUM(' . $firstEarn . $r . ':' . $lastEarn . $r . ')', 'xf' => 'SUM(' . $firstEarn . $r . ':' . $lastEarn . $r . ')', 'strong' => true],
            'ded'      => ['v' => -$s['ded'], 'f' => $dedF, 'neg' => true],
            'bonus'    => ['v' => $s['bonus'], 'f' => $s['bonus'] ? __('Bonus grants this week') : __('No bonus this week'), 'edit' => true],
            'net'      => ['v' => $s['net'], 'f' => '=' . $L['gross'] . $r . '+' . $L['ded'] . $r . '+' . $L['bonus'] . $r, 'xf' => $L['gross'] . $r . '+' . $L['ded'] . $r . '+' . $L['bonus'] . $r, 'strong' => true, 'net' => true],
        ]];
    }
    $totals = ['days' => $summary['workdays'], 'regular' => $sumOf('regular'), 'overtime' => $summary['overtime'], 'night' => $sumOf('night'),
               'rest' => $summary['restDayPay'] ?? 0, 'holiday' => $summary['holidayPay'], 'leave' => $sumOf('leave'),
               'gross' => $summary['gross'], 'ded' => -$summary['totalDeductions'], 'bonus' => $summary['bonus'], 'net' => $summary['net']];

    // ── The Daily Hours (DTR) sheet: hours of each day, from attendance ──
    // Laid out like the DTR the office keeps in Excel: the worker, the daily
    // rate, the hours of each day, the total hours and the gross pay.
    $dtrDays = $weekDates;
    $dtrCols = array_merge(['A' => __('Employee'), 'B' => __('Position'), 'C' => __('Daily rate')],
        collect($dtrDays)->mapWithKeys(fn ($d, $k) => [chr(68 + $k) => $d->format('D') . ' ' . $d->format('j')])->all());
    $dtrTotC = chr(68 + count($dtrDays));
    $dtrPayC = chr(69 + count($dtrDays));
    $dtrRows = [];
    $dtrDaySum = array_fill(0, count($dtrDays), 0.0);
    foreach ($sheetRows as $row) {
        $sl = $row['slip'];
        $cells = [];
        foreach ($dtrDays as $k => $d) {
            $g = $grid[$sl['id']][$d->toDateString()] ?? null;
            $h = $g ? round(($g['min'] + $g['ot']) / 60, 2) : 0;
            $cells[] = ['h' => $h, 'leave' => $g['leave'] ?? null];
            $dtrDaySum[$k] += $h;
        }
        $dtrRows[] = ['r' => $row['r'], 'id' => $sl['id'], 'slip' => $sl, 'days' => $cells, 'total' => round($sl['minutes'] / 60, 2)];
    }
    $dtrHours = fn ($h) => rtrim(rtrim(number_format($h, 2), '0'), '.');
@endphp

<div class="psh" id="prSheet" data-can-bonus="{{ $canBonus ? 1 : 0 }}"
     data-bonus-url="{{ route('employees.bonus.store', ['employee' => '__ID__']) }}" data-bonus-why="{{ $bonusWhy }}">
    {{-- The ribbon: what Excel would offer here. Every figure stays the one
         payroll computed; these only sort, filter, find, show and copy it. --}}
    <div class="psh-rb" role="toolbar" aria-label="{{ __('Sheet tools') }}">
        <div class="psh-rg"><div class="psh-rbs">
            <button type="button" data-psh-act="sort-asc" title="{{ __('Sort the picked column, smallest to largest') }}"><b>A↓Z</b><i>{{ __('Sort A→Z') }}</i></button>
            <button type="button" data-psh-act="sort-desc" title="{{ __('Sort the picked column, largest to smallest') }}"><b>Z↓A</b><i>{{ __('Sort Z→A') }}</i></button>
            <button type="button" data-psh-act="filter-clear" title="{{ __('Show every row again') }}"><b>▽</b><i>{{ __('Clear filter') }}</i></button>
        </div><small>{{ __('Sort & Filter') }}</small></div>
        <div class="psh-rg"><div class="psh-rbs">
            <label class="psh-find"><span>⌕</span><input type="search" id="pshFind" placeholder="{{ __('Find (Ctrl+F)') }}" autocomplete="off"></label>
        </div><small>{{ __('Find') }}</small></div>
        <div class="psh-rg"><div class="psh-rbs">
            <button type="button" data-psh-act="formulas" title="Ctrl+`"><b>ƒx</b><i>{{ __('Show formulas') }}</i></button>
            <button type="button" data-psh-act="grid" class="on"><b>▦</b><i>{{ __('Gridlines') }}</i></button>
        </div><small>{{ __('View') }}</small></div>
        <div class="psh-rg"><div class="psh-rbs">
            <button type="button" data-psh-act="xlsx" class="xl"><b>X</b><i>{{ __('Export .xlsx') }}</i></button>
            <button type="button" data-psh-act="copy" title="Ctrl+C"><b>⧉</b><i>{{ __('Copy') }}</i></button>
            <button type="button" data-psh-act="print"><b>⎙</b><i>{{ __('Print') }}</i></button>
        </div><small>{{ __('Share') }}</small></div>
        <span class="psh-auto">● {{ __('Auto-calculated from attendance') }}</span>
    </div>
    <div class="psh-fbar">
        <span class="psh-name" id="pshName">{{ $L['net'] }}2</span>
        <span class="psh-fx">fx</span>
        <span class="psh-f" id="pshF">{{ __('Pick a cell to see how it is computed') }}</span>
        <span class="psh-val" id="pshV"></span>
    </div>
    <div class="psh-pane" data-pane="pay">
    <div class="psh-wrap" data-fill-scroll>
        <table class="psh-grid" data-title="{{ __('Payroll') }}">
            <thead>
                <tr><th class="psh-corner"></th>@foreach($shCols as $c)<th class="psh-col" data-c="{{ $L[$c['k']] }}">{{ $L[$c['k']] }}</th>@endforeach</tr>
            </thead>
            <tbody>
                <tr class="psh-head"><th class="psh-rn">1</th>@foreach($shCols as $c)<td data-col="{{ $L[$c['k']] }}">{{ $c['h'] }}<button type="button" class="psh-fa" data-col="{{ $L[$c['k']] }}" aria-label="{{ __('Sort and filter') }} {{ $c['h'] }}">▾</button></td>@endforeach</tr>
                @forelse($sheetRows as $row)
                    <tr data-emp="{{ $row['id'] }}" data-slip="{{ json_encode($row['slip']) }}">
                        <th class="psh-rn">{{ $row['r'] }}</th>
                        @foreach($shCols as $c)
                            @php
                                $cell = $row['cells'][$c['k']];
                                $isMoney = array_key_exists('v', $cell) && ! isset($cell['t']);
                                $v = (float) ($cell['v'] ?? 0);
                                $cls = trim(($isMoney || isset($cell['v']) ? 'n' : 't')
                                    . (! empty($cell['lock']) ? ' lock' : '')
                                    . (! empty($cell['strong']) ? ' strong' : '')
                                    . (! empty($cell['neg']) && $v ? ' neg' : '')
                                    . (! empty($cell['net']) ? ' netc' : '')
                                    . (! empty($cell['edit']) ? ' edit' . ($canBonus ? ' can' : '') : '')
                                    . ($isMoney && ! $v ? ' zero' : ''));
                            @endphp
                            <td class="{{ $cls }}" tabindex="-1" data-c="{{ $L[$c['k']] }}" data-r="{{ $row['r'] }}"
                                data-f="{{ $cell['f'] }}" @if(isset($cell['v'])) data-v="{{ $v }}" @endif @if(! empty($cell['xf'])) data-xf="{{ $cell['xf'] }}" @endif>@if($c['k'] === 'name')@include('partials.payroll-sheet-who', ['s' => $row['slip']])@elseif($c['k'] === 'shift' && $row['slip']['shift'])<span class="prx-shift {{ $shiftClass($row['slip']['shift']) }}">{{ $row['slip']['shift'] }}</span>@elseif($c['k'] === 'rate')@if($row['slip']['rate'] !== null){{ $peso($row['slip']['rate']) }}@else — @endif<small class="d">{{ $peso($row['slip']['dailyRate']) }}/{{ __('day') }}</small>@elseif($isMoney){{ $v ? ($v < 0 ? '−' : '') . $peso(abs($v)) : '0.00' }}@else{{ $cell['t'] }}@if(! empty($cell['sub']))<small>{{ $cell['sub'] }}</small>@endif @endif</td>
                        @endforeach
                    </tr>
                @empty
                    <tr><th class="psh-rn">2</th><td class="t" colspan="{{ count($shCols) }}">{{ $period['mode'] === 'daily' ? __('No payroll records for this day.') : __('No payroll records for this week.') }}</td></tr>
                @endforelse
                @if(count($sheetRows))
                    <tr class="psh-tot">
                        <th class="psh-rn">{{ $lastRow + 1 }}</th>
                        @foreach($shCols as $c)
                            @php $tk = $c['k']; @endphp
                            @if($tk === 'name')
                                <td class="t strong" data-c="A" data-r="{{ $lastRow + 1 }}" data-f="{{ __('Total') }} · {{ count($sheetRows) }}">{{ __('Total') }} · {{ count($sheetRows) }}</td>
                            @elseif(array_key_exists($tk, $totals))
                                <td class="n strong{{ $tk === 'ded' && $totals[$tk] ? ' neg' : '' }}" tabindex="-1" data-c="{{ $L[$tk] }}" data-r="{{ $lastRow + 1 }}"
                                    data-f="=SUM({{ $L[$tk] }}2:{{ $L[$tk] }}{{ $lastRow }})" data-xf="SUM({{ $L[$tk] }}2:{{ $L[$tk] }}{{ $lastRow }})" data-v="{{ (float) $totals[$tk] }}">@if($tk === 'days'){{ $totals[$tk] }}@else{{ $totals[$tk] < 0 ? '−' : '' }}{{ $peso(abs((float) $totals[$tk])) }}@endif</td>
                            @else
                                <td></td>
                            @endif
                        @endforeach
                    </tr>
                @endif
            </tbody>
        </table>
    </div>
    </div>

    {{-- ── Sheet 2 · Daily Hours (DTR) ─────────────────────────────── --}}
    <div class="psh-pane" data-pane="dtr" hidden>
    <div class="psh-wrap">
        <table class="psh-grid psh-dtr" data-title="{{ __('Daily Hours (DTR)') }}">
            <thead>
                <tr><th class="psh-corner"></th>@foreach(array_keys($dtrCols) as $cl)<th class="psh-col" data-c="{{ $cl }}">{{ $cl }}</th>@endforeach<th class="psh-col" data-c="{{ $dtrTotC }}">{{ $dtrTotC }}</th><th class="psh-col" data-c="{{ $dtrPayC }}">{{ $dtrPayC }}</th></tr>
            </thead>
            <tbody>
                <tr class="psh-head"><th class="psh-rn">1</th>@foreach($dtrCols as $cl => $h)<td data-col="{{ $cl }}">{{ $h }}<button type="button" class="psh-fa" data-col="{{ $cl }}" aria-label="{{ __('Sort and filter') }} {{ $h }}">▾</button></td>@endforeach<td data-col="{{ $dtrTotC }}">{{ __('Total hrs') }}<button type="button" class="psh-fa" data-col="{{ $dtrTotC }}">▾</button></td><td data-col="{{ $dtrPayC }}">{{ __('Gross') }}<button type="button" class="psh-fa" data-col="{{ $dtrPayC }}">▾</button></td></tr>
                @forelse($dtrRows as $dr)
                    <tr data-emp="{{ $dr['id'] }}" data-slip="{{ json_encode($dr['slip']) }}">
                        <th class="psh-rn">{{ $dr['r'] }}</th>
                        <td class="t lock" tabindex="-1" data-c="A" data-r="{{ $dr['r'] }}" data-f="{{ __('From the employee record') }}">@include('partials.payroll-sheet-who', ['s' => $dr['slip']])</td>
                        <td class="t lock" tabindex="-1" data-c="B" data-r="{{ $dr['r'] }}" data-f="{{ __('From the employee record') }}">{{ $dr['slip']['position'] ?: '—' }}</td>
                        <td class="n lock" tabindex="-1" data-c="C" data-r="{{ $dr['r'] }}" data-f="{{ __('From the labor type') }}" data-v="{{ $dr['slip']['dailyRate'] }}">{{ $peso($dr['slip']['dailyRate']) }}</td>
                        @foreach($dr['days'] as $k => $d)
                            <td class="n hrs {{ $d['h'] ? 'on' : 'zero' }}" tabindex="-1" data-c="{{ chr(68 + $k) }}" data-r="{{ $dr['r'] }}"
                                data-f="{{ $dtrDays[$k]->format('D, M j') }} · {{ $d['leave'] ? $d['leave'] : ($d['h'] ? __('hours worked, from attendance') : __('no attendance')) }}" data-v="{{ $d['h'] }}">{{ $d['leave'] ? __('Leave') : ($d['h'] ? $dtrHours($d['h']) : '') }}</td>
                        @endforeach
                        <td class="n strong" tabindex="-1" data-c="{{ $dtrTotC }}" data-r="{{ $dr['r'] }}" data-f="=SUM(D{{ $dr['r'] }}:{{ chr(67 + count($dtrDays)) }}{{ $dr['r'] }})" data-xf="SUM(D{{ $dr['r'] }}:{{ chr(67 + count($dtrDays)) }}{{ $dr['r'] }})" data-v="{{ $dr['total'] }}">{{ $dtrHours($dr['total']) }}</td>
                        <td class="n strong netc" tabindex="-1" data-c="{{ $dtrPayC }}" data-r="{{ $dr['r'] }}" data-f="{{ __('Gross pay, as on the Payroll sheet') }}" data-v="{{ $dr['slip']['gross'] }}">{{ $peso($dr['slip']['gross']) }}</td>
                    </tr>
                @empty
                    <tr><th class="psh-rn">2</th><td class="t" colspan="{{ count($dtrCols) + 2 }}">{{ __('No attendance for this period.') }}</td></tr>
                @endforelse
                @if(count($dtrRows))
                    <tr class="psh-tot">
                        <th class="psh-rn">{{ $lastRow + 1 }}</th>
                        <td class="t strong" data-c="A" data-r="{{ $lastRow + 1 }}" data-f="{{ __('Total') }}">{{ __('Total') }} · {{ count($dtrRows) }}</td><td></td><td></td>
                        @foreach($dtrDaySum as $k => $h)
                            <td class="n strong" tabindex="-1" data-c="{{ chr(68 + $k) }}" data-r="{{ $lastRow + 1 }}" data-f="=SUM({{ chr(68 + $k) }}2:{{ chr(68 + $k) }}{{ $lastRow }})" data-xf="SUM({{ chr(68 + $k) }}2:{{ chr(68 + $k) }}{{ $lastRow }})" data-v="{{ $h }}">{{ $h ? $dtrHours($h) : '' }}</td>
                        @endforeach
                        <td class="n strong" tabindex="-1" data-c="{{ $dtrTotC }}" data-r="{{ $lastRow + 1 }}" data-f="=SUM({{ $dtrTotC }}2:{{ $dtrTotC }}{{ $lastRow }})" data-xf="SUM({{ $dtrTotC }}2:{{ $dtrTotC }}{{ $lastRow }})" data-v="{{ round($summary['minutes'] / 60, 2) }}">{{ $dtrHours(round($summary['minutes'] / 60, 2)) }}</td>
                        <td class="n strong netc" tabindex="-1" data-c="{{ $dtrPayC }}" data-r="{{ $lastRow + 1 }}" data-f="=SUM({{ $dtrPayC }}2:{{ $dtrPayC }}{{ $lastRow }})" data-xf="SUM({{ $dtrPayC }}2:{{ $dtrPayC }}{{ $lastRow }})" data-v="{{ $summary['gross'] }}">{{ $peso($summary['gross']) }}</td>
                    </tr>
                @endif
            </tbody>
        </table>
    </div>
    </div>

    {{-- Sheet tabs, as at the bottom of an Excel workbook. --}}
    <div class="psh-tabs" role="tablist">
        <button type="button" class="on" data-psh-tab="pay" role="tab">{{ __('Payroll') }}</button>
        @unless($period['mode'] === 'daily')
            <button type="button" data-psh-tab="dtr" role="tab">{{ __('Daily Hours (DTR)') }}</button>
        @endunless
        <span class="sp"></span>
        <span class="psh-tabnote" id="pshFiltNote" hidden></span>
    </div>
    <div class="psh-status">
        <span class="psh-leg"><i class="lk"></i>{{ __('From attendance') }}</span>
        <span class="psh-leg"><i></i>{{ __('Formula') }}</span>
        <span class="psh-leg"><i class="ed"></i>{{ __('Admin can edit') }}</span>
        <span class="sp"></span>
        <span id="pshSel">—</span>
        <span>{{ __('Sum') }}: <b id="pshSum">—</b></span>
        <span>{{ __('Count') }}: <b id="pshCount">0</b></span>
        <span>{{ __('Average') }}: <b id="pshAvg">—</b></span>
    </div>

    {{-- Add a bonus (Administrator, pay period running now). Posts to the
         same Employees › Bonus action, so it is logged and paid the same way. --}}
    <form method="POST" class="psh-pop" id="pshPop" hidden>
        @csrf
        <b id="pshPopWho">{{ __('Add a bonus') }}</b>
        <label>{{ __('Amount') }}<input type="number" name="amount" min="0.01" step="0.01" required></label>
        <label>{{ __('Reason') }}<input type="text" name="note" maxlength="160" required placeholder="{{ __('e.g. performance bonus') }}"></label>
        <small>{{ __('Added to this week\'s pay after deductions. Recorded in the Audit Log.') }}</small>
        <div class="psh-popb">
            <button type="button" class="prx-btn" data-psh-cancel>{{ __('Cancel') }}</button>
            <button type="submit" class="prx-btn pri">{{ __('Add bonus') }}</button>
        </div>
    </form>
</div>
