@extends('layouts')

@section('page_title', 'Payroll Check')

{{-- Payroll Records › Payroll check (RSC 2026-12: "deploy at least 1 week and
     check that the generated payroll matches the existing Excel payroll").

     The system's payroll for a week beside the Excel payroll the office made
     for it, worker by worker, with the reason for every difference. Dressed
     the way Payroll Records is (same period bar, tiles and table), so it reads
     as part of the same section. Read-only: nothing on this page changes the
     payroll. Administrator only. --}}

@push('styles')
<style>
.pck { --pck-mono: 'JetBrains Mono', ui-monospace, Consolas, monospace; display: flex; flex-direction: column; gap: 10px; }
html[data-bs-theme] .main-content .pck > .page-head { margin-bottom: -2px !important; }
.pck-card { background: var(--surface); border: 1px solid var(--border); border-radius: 12px; box-shadow: var(--shadow-xs); }

.pck-btn { display: inline-flex; align-items: center; gap: 7px; height: 32px; padding: 0 12px; border-radius: 9px; border: 1px solid var(--border-md);
           background: var(--surface); color: var(--text-primary); font-size: 12.5px; font-weight: 600; white-space: nowrap; text-decoration: none; cursor: pointer;
           transition: border-color .15s, filter .15s; }
.pck-btn:hover { border-color: var(--brand); color: var(--text-primary); }
.pck-btn.pri { background: var(--brand); border-color: var(--brand); color: #fff; }
.pck-btn.pri:hover { filter: brightness(1.08); color: #fff; }
.pck-btn[aria-disabled="true"] { opacity: .5; pointer-events: none; }
.pck-btn svg { width: 15px; height: 15px; flex: none; }
.pck-btn.sm { height: 28px; padding: 0 10px; font-size: 12px; }

/* ── Period bar (as on Records) ───────────────────────────────────────── */
.pck-period { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; padding: 8px 12px; }
.pck-wk { display: flex; align-items: center; gap: 6px; position: relative; }
.pck-ib { width: 30px; height: 30px; border-radius: 8px; border: 1px solid var(--border-md); background: var(--surface); color: var(--text-secondary);
          display: grid; place-items: center; text-decoration: none; flex: none; }
.pck-ib:hover { color: var(--text-primary); border-color: var(--brand); }
.pck-ib svg { width: 14px; height: 14px; }
.pck-when { display: flex; flex-direction: column; align-items: flex-start; min-width: 150px; padding: 1px 6px; border: 0; border-radius: 8px;
            background: none; text-align: left; cursor: pointer; color: var(--text-primary); }
.pck-when:hover { background: var(--bg-subtle); }
.pck-when b { font-size: 14px; font-weight: 700; line-height: 1.25; }
.pck-when small { font-size: 11px; color: var(--text-secondary); font-family: var(--pck-mono); }
.pck-pick { position: absolute; left: 44px; top: 100%; width: 1px; height: 1px; opacity: 0; pointer-events: none; border: 0; padding: 0; }
.pck-period .sp { flex: 1; }
.pck-sel { display: flex; align-items: center; gap: 8px; height: 32px; padding: 0 10px; margin: 0; border: 1px solid var(--border-md); border-radius: 9px; background: var(--surface); }
.pck-sel:focus-within { border-color: var(--brand); box-shadow: 0 0 0 3px var(--brand-subtle); }
.pck-sel svg { width: 15px; height: 15px; color: var(--text-muted); flex: none; }
html[data-bs-theme] .pck .pck-sel select { border: 0 !important; background: transparent !important; box-shadow: none !important; outline: none;
            height: 30px; width: 170px; padding: 0; color: var(--text-primary); font-size: 12.5px; font-weight: 500; }
html[data-bs-theme] .pck .pck-sel select option { background: var(--surface); color: var(--text-primary); }
.pck-ro { display: inline-flex; align-items: center; gap: 6px; height: 28px; padding: 0 11px; border-radius: 999px; font-size: 11.5px; font-weight: 700;
          background: var(--success-soft); color: var(--success); white-space: nowrap; }
.pck-ro svg { width: 13px; height: 13px; }

/* ── Summary: the verdict, and the tiles ──────────────────────────────── */
.pck-sum { display: grid; grid-template-columns: minmax(0, 1.25fr) minmax(0, 2fr); gap: 10px; }
.pck-hero { padding: 12px 16px; display: flex; align-items: center; gap: 16px; }
.pck-ring { position: relative; width: 76px; height: 76px; flex: none; }
.pck-ring svg { width: 76px; height: 76px; transform: rotate(-90deg); }
.pck-ring circle { fill: none; stroke-width: 8; }
.pck-ring .bg { stroke: var(--bg-subtle); }
.pck-ring .fg { stroke: var(--success); stroke-linecap: round; transition: stroke-dashoffset .8s ease; }
.pck-ring.warn .fg { stroke: var(--warning); }
.pck-ring.bad .fg { stroke: var(--danger); }
.pck-ring b { position: absolute; inset: 0; display: grid; place-items: center; font-size: 17px; font-weight: 800; color: var(--text-primary); font-variant-numeric: tabular-nums; }
.pck-verdict { min-width: 0; display: flex; flex-direction: column; gap: 6px; flex: 1; }
.pck-verdict .k { font-size: 10px; letter-spacing: .12em; text-transform: uppercase; font-weight: 700; color: var(--text-secondary); display: flex; justify-content: space-between; gap: 8px; }
.pck-tag { font-size: 11px; font-weight: 600; letter-spacing: 0; text-transform: none; color: var(--text-secondary); background: var(--bg-subtle);
           border: 1px solid var(--border); border-radius: 6px; padding: 1px 7px; white-space: nowrap; }
.pck-verdict .v { font-size: 17px; font-weight: 800; line-height: 1.2; color: var(--text-primary); }
.pck-bars { display: grid; grid-template-columns: auto 1fr auto; gap: 4px 8px; align-items: center; font-size: 11px; color: var(--text-secondary); }
.pck-bars i { display: block; height: 6px; border-radius: 4px; background: var(--bg-subtle); overflow: hidden; }
.pck-bars i em { display: block; height: 100%; border-radius: 4px; }
.pck-bars b { font-family: var(--pck-mono); font-size: 11.5px; color: var(--text-primary); font-weight: 600; font-variant-numeric: tabular-nums; text-align: right; }
.pck-tiles { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 1px; background: var(--border); border: 1px solid var(--border);
             border-radius: 12px; overflow: hidden; box-shadow: var(--shadow-xs); }
.pck-tile { background: var(--surface); padding: 8px 14px; display: flex; flex-direction: column; gap: 1px; min-width: 0; justify-content: center; }
.pck-tile span { font-size: 9.5px; letter-spacing: .1em; text-transform: uppercase; font-weight: 700; color: var(--text-secondary); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.pck-tile b { font-size: 17px; line-height: 1.25; font-weight: 800; font-variant-numeric: tabular-nums; color: var(--text-primary); white-space: nowrap; }
.pck-tile small { font-size: 10.5px; color: var(--text-muted); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.pck-tile.ok b { color: var(--success); }
.pck-tile.bad b { color: var(--danger); }
.pck-tile.warn b { color: var(--warning); }
.pck-tile.zero b { color: var(--text-muted); }
@media (max-width: 1200px) { .pck-sum { grid-template-columns: minmax(0, 1fr); } }

/* ── Worker by worker ─────────────────────────────────────────────────── */
.pck-list { overflow: hidden; }
.pck-thead { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; padding: 9px 14px; border-bottom: 1px solid var(--border); }
html[data-bs-theme] .pck .pck-h { margin: 0 !important; font-size: 14px !important; font-weight: 700 !important; line-height: 1.3 !important; letter-spacing: 0 !important;
            color: var(--text-primary); display: flex; gap: 8px; align-items: center; }
.pck-h svg { width: 15px; height: 15px; color: var(--brand); }
.pck-thead .sp { flex: 1; }
.pck-seg { display: flex; border: 1px solid var(--border-md); border-radius: 9px; overflow: hidden; background: var(--bg-subtle); }
.pck-seg button { border: 0; background: none; height: 28px; padding: 0 11px; color: var(--text-secondary); font-size: 12px; font-weight: 600; cursor: pointer; display: inline-flex; gap: 6px; align-items: center; }
.pck-seg button:hover { color: var(--text-primary); }
.pck-seg button.on { background: var(--brand); color: #fff; }
.pck-seg button em { font-style: normal; font-size: 10.5px; padding: 0 6px; border-radius: 999px; background: color-mix(in srgb, currentColor 14%, transparent); }
.pck-wrap { overflow: auto; }
.pck-t { width: 100%; min-width: 1000px; border-collapse: separate; border-spacing: 0; }
.pck-t th, .pck-t td { text-align: right; white-space: nowrap; }
.pck-t thead th { position: sticky; top: 0; z-index: 2; padding: 7px 6px; background: var(--bg-subtle); border-bottom: 1px solid var(--border);
                  font-size: 10px; letter-spacing: .06em; text-transform: uppercase; font-weight: 700; color: var(--text-secondary); }
.pck-t thead th.grp { text-align: center; border-bottom: 1px dashed var(--border-md); padding-bottom: 4px; }
.pck-t tbody td { padding: 8px 6px; border-bottom: 1px solid var(--border); font-size: 12px; font-variant-numeric: tabular-nums; color: var(--text-primary); vertical-align: top; }
.pck-t tr > :first-child { padding-left: 14px; }
.pck-t tr > :last-child { padding-right: 14px; }
.pck-t .l { text-align: left; }
.pck-t .sepl { border-left: 1px dashed var(--border-md); }
.pck-t td.mono { font-family: var(--pck-mono); font-size: 11.5px; }
.pck-t td.z { color: var(--text-muted); }
.pck-t td.dpos { color: var(--success); font-weight: 700; }
.pck-t td.dneg { color: var(--danger); font-weight: 700; }
.pck-t tbody tr { transition: background .12s; }
.pck-t tbody tr:hover td { background: var(--bg-subtle); }
.pck-t tbody tr.diff td:first-child { box-shadow: inset 3px 0 0 var(--danger); }
.pck-t tbody tr.match td:first-child { box-shadow: inset 3px 0 0 var(--success); }
.pck-t tbody tr.missing td:first-child, .pck-t tbody tr.extra td:first-child { box-shadow: inset 3px 0 0 var(--warning); }
.pck-t th:first-child, .pck-t td:first-child { position: sticky; left: 0; z-index: 1; background: var(--surface); }
.pck-t thead th:first-child, .pck-t tfoot td:first-child { z-index: 3; background: var(--bg-subtle); }
.pck-t tfoot td { position: sticky; bottom: 0; z-index: 2; padding: 9px 8px; background: var(--bg-subtle); border-top: 1px solid var(--border-md);
                  font-size: 12px; font-weight: 800; font-variant-numeric: tabular-nums; color: var(--text-primary); }
.pck-t tfoot td.l { font-size: 10.5px; letter-spacing: .1em; text-transform: uppercase; color: var(--text-secondary); }
.pck-t tr[hidden] { display: none; }

.pck-emp { display: flex; gap: 9px; align-items: flex-start; min-width: 200px; white-space: normal; }
.pck-av { width: 30px; height: 30px; border-radius: 50%; display: grid; place-items: center; flex: none; font-size: 12px; font-weight: 800; color: #fff; }
.pck-emp b { display: block; font-size: 12.5px; font-weight: 700; line-height: 1.3; }
.pck-emp small { display: block; color: var(--text-muted); font-size: 11px; }
.pck-emp small q { font-style: italic; }
.pck-hand { display: inline-block; margin-top: 2px; font-size: 10px; font-weight: 700; padding: 0 6px; border-radius: 999px; background: var(--brand-subtle); color: var(--brand); }
.pck-x { display: inline-block; margin-top: 2px; font-size: 10.5px; font-weight: 700; padding: 0 6px; border-radius: 999px; background: var(--danger-soft); color: var(--danger); }
.pck-res { display: inline-flex; align-items: center; gap: 5px; padding: 3px 9px; border-radius: 999px; font-size: 11px; font-weight: 700; }
.pck-res svg { width: 12px; height: 12px; }
.pck-res.match { background: var(--success-soft); color: var(--success); }
.pck-res.diff { background: var(--danger-soft); color: var(--danger); }
.pck-res.missing, .pck-res.extra { background: var(--warning-soft); color: var(--warning); }
.pck-why { white-space: normal !important; min-width: 220px; max-width: 270px; color: var(--text-secondary); font-size: 11.5px !important; line-height: 1.45; }
.pck-why ul { margin: 6px 0 0; padding: 0; list-style: none; display: flex; flex-direction: column; gap: 3px; }
.pck-why li { position: relative; padding-left: 12px; }
.pck-why li::before { content: ""; position: absolute; left: 0; top: 6px; width: 5px; height: 5px; border-radius: 50%; background: var(--text-muted); }
.pck-t tr.diff .pck-why li::before { background: var(--danger); }
.pck-t tr.match .pck-why li::before { background: var(--success); }
.pck-pair { display: flex; gap: 6px; margin-top: 6px; }
.pck-pair select { height: 28px; max-width: 190px; border: 1px solid var(--border-md); border-radius: 7px; background: var(--surface); color: var(--text-primary); font: inherit; font-size: 12px; padding: 0 6px; }
.pck-none td { text-align: center !important; padding: 34px 16px !important; color: var(--text-muted) !important; }

/* ── Upload ───────────────────────────────────────────────────────────── */
.pck-low { display: grid; grid-template-columns: minmax(0, 1.4fr) minmax(0, 1fr); gap: 10px; }
.pck-box { padding: 14px 16px; }
html[data-bs-theme] .pck .pck-box h3 { font-size: 13.5px !important; font-weight: 700 !important; margin: 0 0 10px !important; color: var(--text-primary); display: flex; gap: 8px; align-items: center; }
.pck-box h3 svg { width: 15px; height: 15px; color: var(--brand); }
.pck-drop { position: relative; display: flex; align-items: center; gap: 14px; padding: 16px 18px; border-radius: 12px; cursor: pointer;
            border: 1.5px dashed color-mix(in srgb, var(--brand) 45%, var(--border-md)); background: var(--brand-subtle); transition: border-color .15s, transform .15s; }
.pck-drop:hover, .pck-drop.over { border-color: var(--brand); transform: translateY(-1px); }
.pck-drop .ic { width: 44px; height: 44px; border-radius: 12px; display: grid; place-items: center; background: var(--brand); color: #fff; flex: none; box-shadow: 0 6px 16px color-mix(in srgb, var(--brand) 35%, transparent); }
.pck-drop .ic svg { width: 22px; height: 22px; }
.pck-drop .tx { display: flex; flex-direction: column; gap: 3px; min-width: 0; font-size: 12px; color: var(--text-secondary); }
.pck-drop .tx b { font-size: 13.5px; color: var(--text-primary); }
.pck-drop input { position: absolute; width: 1px; height: 1px; opacity: 0; pointer-events: none; }
.pck-drop.busy { pointer-events: none; opacity: .75; }
.pck-heads { display: flex; flex-wrap: wrap; gap: 5px; margin-top: 10px; }
.pck-chip { font-size: 10.5px; font-weight: 700; padding: 2px 8px; border-radius: 999px; background: var(--bg-subtle); color: var(--text-muted); border: 1px solid var(--border); }
.pck-chip.on { background: var(--success-soft); color: var(--success); border-color: transparent; }
.pck-note { font-size: 11.5px; color: var(--text-muted); margin: 8px 0 0; }
.pck-msg { display: flex; align-items: center; gap: 10px; padding: 10px 14px; border-radius: 12px; font-size: 13px; }
.pck-msg i { width: 8px; height: 8px; border-radius: 50%; flex: none; }
.pck-msg.err { background: var(--danger-soft); color: var(--text-primary); border: 1px solid color-mix(in srgb, var(--danger) 35%, transparent); }
.pck-msg.err i { background: var(--danger); }
.pck-msg.ok { background: var(--success-soft); color: var(--text-primary); border: 1px solid color-mix(in srgb, var(--success) 35%, transparent); }
.pck-msg.ok i { background: var(--success); }

.pck-ev { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; }
.pck-ev li { display: grid; grid-template-columns: 26px minmax(0, 1fr) auto; gap: 10px; align-items: center; padding: 7px 0; border-top: 1px solid var(--border); font-size: 12px; }
.pck-ev li:first-child { border-top: 0; padding-top: 0; }
.pck-ev .fi { width: 26px; height: 26px; border-radius: 7px; display: grid; place-items: center; background: var(--success-soft); color: var(--success); }
.pck-ev .fi svg { width: 14px; height: 14px; }
.pck-ev a.nm { display: block; color: var(--text-primary); font-weight: 700; text-decoration: none; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.pck-ev a.nm:hover { color: var(--brand); }
.pck-ev li.cur a.nm { color: var(--brand); }
.pck-ev small { display: block; color: var(--text-muted); font-size: 11px; }
.pck-ev .dl { color: var(--text-secondary); }
.pck-weeks { display: flex; flex-wrap: wrap; gap: 5px; margin-top: 10px; }
.pck-weeks a { font-size: 11px; font-weight: 600; padding: 2px 9px; border-radius: 999px; background: var(--bg-subtle); color: var(--text-secondary); text-decoration: none; border: 1px solid var(--border); }
.pck-weeks a:hover, .pck-weeks a.on { background: var(--brand-subtle); color: var(--brand); border-color: transparent; }
.pck-rules { margin: 0; padding: 0; list-style: none; display: flex; flex-direction: column; gap: 8px; font-size: 12px; color: var(--text-secondary); }
.pck-rules li { display: flex; gap: 8px; align-items: flex-start; }
.pck-rules li svg { width: 14px; height: 14px; color: var(--success); flex: none; margin-top: 1px; }

/* Nothing uploaded yet: the three steps. */
.pck-start { padding: 26px 20px; display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 14px; }
.pck-step { display: flex; gap: 12px; align-items: flex-start; }
.pck-step .n { width: 30px; height: 30px; border-radius: 50%; flex: none; display: grid; place-items: center; font-weight: 800; font-size: 13px; background: var(--brand-subtle); color: var(--brand); }
.pck-step b { display: block; font-size: 13px; color: var(--text-primary); margin-bottom: 2px; }
.pck-step span { font-size: 12px; color: var(--text-secondary); }
.pck-start-h { padding: 16px 20px 0; }
.pck-start-h b { font-size: 15px; color: var(--text-primary); }
.pck-start-h p { margin: 2px 0 0; font-size: 12.5px; color: var(--text-muted); }

@media (max-width: 900px) {
    .pck-low, .pck-start { grid-template-columns: 1fr; }
    .pck-tiles { grid-template-columns: repeat(2, minmax(0, 1fr)); }
}
</style>
@endpush

@section('content')
@php
    $end      = $monday->copy()->addDays(6);
    $peso     = fn ($n) => ($n < 0 ? '−' : '') . '₱' . number_format(abs((float) $n), 2);
    $num      = fn ($n, $d = 2) => $n === null ? '—' : rtrim(rtrim(number_format((float) $n, $d), '0'), '.');
    $keep     = array_filter(['site' => $siteId]);
    $prevUrl  = route('payroll-check', ['week' => $monday->copy()->subWeek()->format('o-\WW')] + $keep);
    $nextUrl  = route('payroll-check', ['week' => $monday->copy()->addWeek()->format('o-\WW')] + $keep);
    $siteName = $siteId ? optional($sites->firstWhere('id', $siteId))->name : __('All sites');
    $cols     = $check->columns ?? [];
    $labels   = \App\Services\PayrollCheckService::LABELS;
    $palette  = ['#2563eb', '#7c3aed', '#0d9488', '#be123c', '#4f46e5', '#0369a1', '#b45309', '#15803d'];

    $tot = ['days' => 0, 'hours' => 0, 'sg' => 0, 'eg' => 0, 'sn' => 0, 'en' => 0, 'diff' => 0];
    $counts = ['all' => 0, 'match' => 0, 'diff' => 0, 'other' => 0];
    if ($result) {
        foreach ($result['lines'] as $l) {
            $counts['all']++;
            $counts[in_array($l['result'], ['match', 'diff'], true) ? $l['result'] : 'other']++;
            if (! in_array($l['result'], ['match', 'diff'], true)) { continue; }
            $tot['days']  += $l['system']['days'];
            $tot['hours'] += $l['system']['hours'];
            $tot['sg']    += $l['system']['gross'];
            $tot['eg']    += $l['excel']['gross'] ?? 0;
            $tot['sn']    += $l['system']['net'];
            $tot['en']    += $l['excel']['net'] ?? 0;
            $tot['diff']  += $l['diff'] ?? 0;
        }
        $pct   = $result['compared'] ? (int) round($result['matched'] / $result['compared'] * 100) : 0;
        $ring  = $pct >= 95 ? '' : ($pct >= 70 ? 'warn' : 'bad');
        $circ  = 2 * M_PI * 32;
        $barMax = max($result['systemNet'], $result['excelNet'], 1);
        $verdict = $result['compared'] === 0 ? __('No worker could be compared yet')
                 : ($result['different'] === 0 ? __('Every worker matches the Excel payroll')
                 : trans_choice(':n worker differs from the Excel payroll|:n workers differ from the Excel payroll', $result['different'], ['n' => $result['different']]));
    }

    $icon = [
        'prev'  => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M15 6l-6 6 6 6"/></svg>',
        'next'  => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M9 6l6 6-6 6"/></svg>',
        'up'    => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 16V4M7 9l5-5 5 5M4 20h16"/></svg>',
        'dl'    => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M14 3H7a2 2 0 00-2 2v14a2 2 0 002 2h10a2 2 0 002-2V8z"/><path d="M14 3v5h5M12 11v6M9 14l3 3 3-3"/></svg>',
        'lock'  => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 018 0v4"/></svg>',
        'xls'   => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M14 3H7a2 2 0 00-2 2v14a2 2 0 002 2h10a2 2 0 002-2V8z"/><path d="M14 3v5h5M9 13l6 5M15 13l-6 5"/></svg>',
        'site'  => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M12 21s-7-6.2-7-11.5A7 7 0 0112 2.5a7 7 0 017 7C19 14.8 12 21 12 21z"/><circle cx="12" cy="9.5" r="2.5"/></svg>',
        'cmp'   => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M7 4v16M17 4v16M3 8h8M13 16h8"/></svg>',
        'ok'    => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg>',
        'ne'    => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" aria-hidden="true"><path d="M5 9h14M5 15h14M15 5L9 19"/></svg>',
        'q'     => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 8v5M12 16.5v.5"/></svg>',
        'check' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M8 12.5l2.7 2.7L16 10"/></svg>',
        'file'  => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M14 3H7a2 2 0 00-2 2v14a2 2 0 002 2h10a2 2 0 002-2V8z"/><path d="M14 3v5h5"/></svg>',
    ];
    $resLabel = ['match' => [$icon['ok'], __('Matched')], 'diff' => [$icon['ne'], __('Different')],
                 'missing' => [$icon['q'], __('Not in system')], 'extra' => [$icon['q'], __('Not in Excel')]];
@endphp

<div class="pck">
    <x-page-header :title="__('Payroll Check')">
        <x-slot:badge>{{ __('System vs Excel') }}</x-slot:badge>
        <x-slot:actions>
            @if($check)
                <a class="pck-btn" href="{{ route('payroll-check.export', $check) }}">{!! $icon['dl'] !!} {{ __('Export comparison') }}</a>
            @endif
            <button type="button" class="pck-btn pri" data-pck-upload>{!! $icon['up'] !!} {{ __('Upload Excel payroll') }}</button>
        </x-slot:actions>
    </x-page-header>

    {{-- ── The week and the site ───────────────────────────────────────── --}}
    <form class="pck-card pck-period" method="GET" action="{{ route('payroll-check') }}" id="pckFilter" aria-label="{{ __('Period') }}">
        <div class="pck-wk">
            <a class="pck-ib" href="{{ $prevUrl }}" aria-label="{{ __('Previous week') }}">{!! $icon['prev'] !!}</a>
            <button type="button" class="pck-when" id="pckWhen" title="{{ __('Pick a week') }}">
                <b>{{ __('Week') }} {{ $monday->isoWeek }}, {{ $monday->isoWeekYear }}</b><small>{{ $monday->format('m/d') }} – {{ $end->format('m/d/Y') }}</small>
            </button>
            <input type="week" name="week" value="{{ $monday->format('o-\WW') }}" class="pck-pick" id="pckPick" aria-label="{{ __('Week') }}">
            <a class="pck-ib" href="{{ $nextUrl }}" aria-label="{{ __('Next week') }}">{!! $icon['next'] !!}</a>
        </div>
        <span class="sp"></span>
        <span class="pck-ro">{!! $icon['lock'] !!} {{ __('Read-only') }}</span>
        <label class="pck-sel">
            {!! $icon['site'] !!}
            <select name="site" id="pckSite" aria-label="{{ __('Site') }}">
                <option value="">{{ __('All sites') }}</option>
                @foreach($sites as $st)
                    <option value="{{ $st->id }}" @selected($siteId === $st->id)>{{ $st->name }}</option>
                @endforeach
            </select>
        </label>
    </form>

    @if(session('success'))
        <div class="pck-msg ok"><i></i>{{ session('success') }}</div>
    @endif
    @foreach(['file', 'week', 'pair'] as $f)
        @error($f)<div class="pck-msg err"><i></i>{{ $message }}</div>@enderror
    @endforeach

    @if($result)
        {{-- ── The verdict, and the figures ─────────────────────────── --}}
        <section class="pck-sum" aria-label="{{ __('Summary') }}">
            <div class="pck-card pck-hero">
                <div class="pck-ring {{ $ring }}" aria-label="{{ $pct }}% {{ __('matched') }}">
                    <svg viewBox="0 0 76 76" aria-hidden="true">
                        <circle class="bg" cx="38" cy="38" r="32"/>
                        <circle class="fg" cx="38" cy="38" r="32" stroke-dasharray="{{ round($circ, 2) }}" stroke-dashoffset="{{ round($circ * (1 - $pct / 100), 2) }}"/>
                    </svg>
                    <b>{{ $pct }}%</b>
                </div>
                <div class="pck-verdict">
                    <div class="k"><span>{{ __('Result') }}</span><span class="pck-tag">{{ __('Week') }} {{ $monday->isoWeek }} · {{ $siteName }}</span></div>
                    <div class="v">{{ $verdict }}</div>
                    <div class="pck-bars">
                        <span>{{ __('System') }}</span><i><em style="width:{{ round($result['systemNet'] / $barMax * 100, 2) }}%;background:var(--brand)"></em></i><b>{{ $peso($result['systemNet']) }}</b>
                        <span>Excel</span><i><em style="width:{{ round($result['excelNet'] / $barMax * 100, 2) }}%;background:var(--success)"></em></i><b>{{ $peso($result['excelNet']) }}</b>
                    </div>
                </div>
            </div>
            <div class="pck-tiles">
                <div class="pck-tile"><span>{{ __('Workers compared') }}</span><b>{{ $result['compared'] }}</b><small>{{ __('on both payrolls') }}</small></div>
                <div class="pck-tile ok"><span>{{ __('Matched') }} (±₱1.00)</span><b>{{ $result['matched'] }}</b><small>{{ $pct }}% {{ __('of compared') }}</small></div>
                <div class="pck-tile {{ $result['different'] ? 'bad' : 'zero' }}"><span>{{ __('Different') }}</span><b>{{ $result['different'] }}</b><small>{{ __('reason on each row') }}</small></div>
                <div class="pck-tile {{ abs($result['netDiff']) > 1 ? 'bad' : 'ok' }}"><span>{{ __('Net difference') }}</span><b>{{ $peso($result['netDiff']) }}</b><small>{{ __('system less Excel') }}</small></div>
                <div class="pck-tile {{ $result['missing'] ? 'warn' : 'zero' }}"><span>{{ __('Not in system') }}</span><b>{{ $result['missing'] }}</b><small>{{ __('on the Excel only') }}</small></div>
                <div class="pck-tile {{ $result['extra'] ? 'warn' : 'zero' }}"><span>{{ __('Not in Excel') }}</span><b>{{ $result['extra'] }}</b><small>{{ __('paid by the system only') }}</small></div>
            </div>
        </section>

        {{-- ── Worker by worker ─────────────────────────────────────── --}}
        <section class="pck-card pck-list">
            <div class="pck-thead">
                <h2 class="pck-h">{!! $icon['cmp'] !!} {{ __('Worker by worker') }}</h2>
                <span class="sp"></span>
                <div class="pck-seg" role="group" aria-label="{{ __('Show') }}">
                    <button type="button" class="on" data-pck-show="all">{{ __('All') }} <em>{{ $counts['all'] }}</em></button>
                    <button type="button" data-pck-show="diff">{{ __('Different') }} <em>{{ $counts['diff'] }}</em></button>
                    <button type="button" data-pck-show="match">{{ __('Matched') }} <em>{{ $counts['match'] }}</em></button>
                    @if($counts['other'])
                        <button type="button" data-pck-show="other">{{ __('Unpaired') }} <em>{{ $counts['other'] }}</em></button>
                    @endif
                </div>
            </div>
            <div class="pck-wrap">
                <table class="pck-t">
                    <thead>
                        <tr>
                            <th class="l">{{ __('Worker') }}</th>
                            <th>{{ __('Days') }}</th>
                            <th>{{ __('Hours') }}</th>
                            <th>{{ __('Rate/day') }}</th>
                            <th class="sepl">{{ __('System gross') }}</th>
                            <th>{{ __('Excel gross') }}</th>
                            <th class="sepl">{{ __('System net') }}</th>
                            <th>{{ __('Excel net') }}</th>
                            <th class="sepl">{{ __('Difference') }}</th>
                            <th class="l">{{ __('Result & why') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($result['lines'] as $l)
                            @php
                                $s = $l['system'];
                                $x = $l['excel'];
                                $offBy = fn ($k, $tol) => $s && $x && isset($cols[$k]) && isset($x[$k]) && abs((float) $s[$k] - (float) $x[$k]) > $tol;
                                $rateOff = $s && $x && isset($cols['rate'], $x['rate']) && $s['rate'] !== null
                                           && abs($s['rate'] - $x['rate']) > 1 && abs($s['rate'] / 8 - $x['rate']) > 0.05;
                                $who  = $s['name'] ?? $x['name'];
                                $avId = $s['id'] ?? crc32($who);
                                $grp  = in_array($l['result'], ['match', 'diff'], true) ? $l['result'] : 'other';
                                $d    = $l['diff'] ?? null;
                            @endphp
                            <tr class="{{ $l['result'] }}" data-grp="{{ $grp }}">
                                <td class="l">
                                    <div class="pck-emp">
                                        <span class="pck-av" style="background:{{ $palette[$avId % count($palette)] }}">{{ mb_strtoupper(mb_substr($who, 0, 1)) }}</span>
                                        <div>
                                            <b>{{ $who }}</b>
                                            @if($s)
                                                <small>{{ $s['code'] }}@if($x && mb_strtolower(trim($x['name'])) !== mb_strtolower(trim($s['name']))) · Excel: <q>{{ $x['name'] }}</q>@endif</small>
                                            @else
                                                <small>{{ __('Excel row') }} {{ $l['row'] + 1 }}</small>
                                            @endif
                                            @if(! empty($l['byHand']))<span class="pck-hand">{{ __('paired by hand') }}</span>@endif
                                            @if($l['row'] !== null && ($l['result'] === 'missing' || ! empty($l['byHand'])))
                                                <form class="pck-pair" method="POST" action="{{ route('payroll-check.pair', $check) }}">
                                                    @csrf
                                                    <input type="hidden" name="row" value="{{ $l['row'] }}">
                                                    <select name="employee_id" aria-label="{{ __('Which worker is this?') }}">
                                                        <option value="">{{ __('Which worker is this?') }}</option>
                                                        @foreach($employees as $em)
                                                            <option value="{{ $em->id }}" @selected($s && $s['id'] === $em->id)>{{ $em->name }}{{ $em->deleted_at ? ' (' . __('archived') . ')' : '' }}</option>
                                                        @endforeach
                                                    </select>
                                                    <button type="submit" class="pck-btn sm">{{ __('Pair') }}</button>
                                                </form>
                                            @endif
                                        </div>
                                    </div>
                                </td>
                                <td>{{ $s ? $num($s['days']) : '—' }}@if($offBy('days', 0.01) || (! $s && isset($x['days'])))<br><span class="pck-x">Excel {{ $num($x['days']) }}</span>@endif</td>
                                <td>{{ $s ? $num($s['hours'], 1) . 'h' : '—' }}@if($offBy('hours', 0.1))<br><span class="pck-x">Excel {{ $num($x['hours'], 1) }}h</span>@endif</td>
                                <td class="mono">{{ $s && $s['rate'] !== null ? $peso($s['rate']) : '—' }}@if($rateOff)<br><span class="pck-x">Excel {{ $peso($x['rate']) }}</span>@endif</td>
                                <td class="mono sepl {{ $s ? '' : 'z' }}">{{ $s ? $peso($s['gross']) : '—' }}</td>
                                <td class="mono {{ isset($x['gross']) ? '' : 'z' }}">{{ isset($x['gross']) ? $peso($x['gross']) : '—' }}</td>
                                <td class="mono sepl {{ $s ? '' : 'z' }}"><b>{{ $s ? $peso($s['net']) : '—' }}</b></td>
                                <td class="mono {{ isset($x['net']) ? '' : 'z' }}"><b>{{ isset($x['net']) ? $peso($x['net']) : '—' }}</b></td>
                                <td class="mono sepl {{ $d === null ? 'z' : (abs($d) <= 1 ? 'dpos' : 'dneg') }}">{{ $d === null ? '—' : $peso($d) }}</td>
                                <td class="l pck-why"><span class="pck-res {{ $l['result'] }}">{!! $resLabel[$l['result']][0] !!} {{ $resLabel[$l['result']][1] }}</span>
                                    <ul>@foreach($l['why'] as $w)<li>{{ $w }}</li>@endforeach</ul></td>
                            </tr>
                        @endforeach
                        <tr class="pck-none" id="pckNone" hidden><td colspan="10">{{ __('No worker in this group.') }}</td></tr>
                    </tbody>
                    <tfoot>
                        <tr>
                            <td class="l">{{ __('Total') }} · {{ $result['compared'] }}</td>
                            <td>{{ $num($tot['days']) }}</td>
                            <td>{{ $num($tot['hours'], 1) }}h</td>
                            <td></td>
                            <td class="sepl">{{ $peso($tot['sg']) }}</td>
                            <td>{{ $peso($tot['eg']) }}</td>
                            <td class="sepl">{{ $peso($tot['sn']) }}</td>
                            <td>{{ $peso($tot['en']) }}</td>
                            <td class="sepl" style="color:{{ abs($tot['diff']) > 1 ? 'var(--danger)' : 'var(--success)' }}">{{ $peso($tot['diff']) }}</td>
                            <td class="l">{{ $result['matched'] }} {{ __('of') }} {{ $result['compared'] }} {{ __('matched') }}</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </section>
    @else
        <section class="pck-card">
            <div class="pck-start-h">
                <b>{{ __('No Excel payroll uploaded for Week :w yet', ['w' => $monday->isoWeek]) }}</b>
                <p>{{ $siteName }} · {{ $monday->format('M j') }} – {{ $end->format('M j, Y') }}</p>
            </div>
            <div class="pck-start">
                <div class="pck-step"><span class="n">1</span><div><b>{{ __('Upload the Excel') }}</b><span>{{ __('The payroll the office made for this week — CSV, .xls or .xlsx.') }}</span></div></div>
                <div class="pck-step"><span class="n">2</span><div><b>{{ __('The system pairs the workers') }}</b><span>{{ __('By name or employee no. Any name it does not know, you pick by hand.') }}</span></div></div>
                <div class="pck-step"><span class="n">3</span><div><b>{{ __('Read the result') }}</b><span>{{ __('Matched within ₱1.00, or Different — with the reason on the row.') }}</span></div></div>
            </div>
        </section>
    @endif

    {{-- ── Upload, and the uploads kept ────────────────────────────────── --}}
    <div class="pck-low">
        <section class="pck-card pck-box" id="pckUpload">
            <h3>{!! $icon['up'] !!} {{ __('Upload the Excel payroll') }}</h3>
            <form method="POST" action="{{ route('payroll-check.store') }}" enctype="multipart/form-data" id="pckForm">
                @csrf
                <input type="hidden" name="week" value="{{ $monday->format('o-\WW') }}">
                <input type="hidden" name="site" value="{{ $siteId }}">
                <label class="pck-drop" id="pckDrop">
                    <span class="ic">{!! $icon['xls'] !!}</span>
                    <span class="tx">
                        <b id="pckDropT">{{ __('Drop the Excel file here, or click to browse') }}</b>
                        <span>CSV, .xls {{ __('or') }} .xlsx · {{ __('for') }} {{ __('Week') }} {{ $monday->isoWeek }} · {{ $siteName }}</span>
                    </span>
                    <input type="file" name="file" id="pckFile" accept=".csv,.xls,.xlsx,.txt,text/csv,application/vnd.ms-excel,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" required>
                </label>
            </form>
            <div class="pck-heads" aria-label="{{ __('Columns it reads') }}">
                @foreach($labels as $k => $lab)
                    <span class="pck-chip {{ isset($cols[$k]) ? 'on' : '' }}" @if($check) title="{{ isset($cols[$k]) ? __('Found on the uploaded file') : __('Not on the uploaded file') }}" @endif>{{ $check && isset($cols[$k]) ? '✓ ' : '' }}{{ $lab }}</span>
                @endforeach
            </div>
            <p class="pck-note">{{ __('Columns are found by their heading, wherever they are on the sheet. A TOTAL row and the signatures under the table are skipped.') }}</p>
        </section>

        <section class="pck-card pck-box">
            @if($uploads->count())
                <h3>{!! $icon['file'] !!} {{ __('Uploads kept as evidence') }}</h3>
                <ul class="pck-ev">
                    @foreach($uploads as $up)
                        <li class="{{ $check && $check->id === $up->id ? 'cur' : '' }}">
                            <span class="fi">{!! $icon['xls'] !!}</span>
                            <div style="min-width:0">
                                <a class="nm" href="{{ route('payroll-check', ['check' => $up->id]) }}">{{ $up->file_name }}</a>
                                <small>{{ $up->created_at->format('M j, Y · g:i A') }} · {{ $up->uploader->name ?? '—' }}</small>
                            </div>
                            <a class="pck-ib dl" href="{{ route('payroll-check.file', $up) }}" title="{{ __('Download the file as uploaded') }}" aria-label="{{ __('Download') }}">{!! $icon['dl'] !!}</a>
                        </li>
                    @endforeach
                </ul>
            @else
                <h3>{!! $icon['check'] !!} {{ __('How the check works') }}</h3>
                <ul class="pck-rules">
                    <li>{!! $icon['check'] !!}<span>{{ __('Read-only: the Excel never changes the system\'s payroll. A difference is fixed where it comes from — Attendance, the rate, or the deduction.') }}</span></li>
                    <li>{!! $icon['check'] !!}<span>{{ __('Every difference shows its reason, line by line.') }}</span></li>
                    <li>{!! $icon['check'] !!}<span>{{ __('Each upload is kept with its date and uploader, as evidence of the week-long check.') }}</span></li>
                    <li>{!! $icon['check'] !!}<span>{{ __('Administrator only.') }}</span></li>
                </ul>
            @endif
            @if($weeks->count())
                <div class="pck-weeks" aria-label="{{ __('Weeks checked') }}">
                    @foreach($weeks as $w)
                        @php $wd = \Carbon\Carbon::parse($w->week_start); @endphp
                        <a class="{{ $wd->isSameDay($monday) && (int) $w->site_id === (int) $siteId ? 'on' : '' }}" href="{{ route('payroll-check', array_filter(['week' => $wd->format('o-\WW'), 'site' => $w->site_id])) }}">{{ __('Week') }} {{ $wd->isoWeek }}{{ $w->site_id ? ' · ' . optional($sites->firstWhere('id', $w->site_id))->name : '' }}</a>
                    @endforeach
                </div>
            @endif
        </section>
    </div>
</div>
@endsection

@push('scripts')
<script nonce="{{ $cspNonce ?? '' }}">
(function () {
    // The period bar: the label opens the week picker; a pick or a site reloads.
    var filter = document.getElementById('pckFilter');
    var pick = document.getElementById('pckPick');
    var when = document.getElementById('pckWhen');
    if (when && pick) {
        when.addEventListener('click', function () {
            try { pick.showPicker(); } catch (e) { pick.style.cssText = 'position:static;width:150px;height:32px;opacity:1;pointer-events:auto'; pick.focus(); }
        });
        pick.addEventListener('change', function () { if (pick.value) { filter.submit(); } });
    }
    var site = document.getElementById('pckSite');
    if (site) { site.addEventListener('change', function () { filter.submit(); }); }

    // All / Different / Matched / Unpaired.
    var rows = document.querySelectorAll('.pck-t tbody tr[data-grp]');
    var none = document.getElementById('pckNone');
    document.querySelectorAll('[data-pck-show]').forEach(function (b) {
        b.addEventListener('click', function () {
            var g = b.getAttribute('data-pck-show'), shown = 0;
            document.querySelectorAll('[data-pck-show]').forEach(function (o) { o.classList.toggle('on', o === b); });
            rows.forEach(function (r) { var on = g === 'all' || r.getAttribute('data-grp') === g; r.hidden = !on; if (on) { shown++; } });
            if (none) { none.hidden = shown > 0; }
        });
    });

    // Upload: browse, drop, or the button in the header.
    var form = document.getElementById('pckForm');
    var file = document.getElementById('pckFile');
    var drop = document.getElementById('pckDrop');
    var title = document.getElementById('pckDropT');
    if (!form || !file) { return; }
    function send() {
        if (!file.files.length) { return; }
        title.textContent = file.files[0].name + ' — ' + @json(__('reading…'));
        drop.classList.add('busy');
        form.submit();
    }
    file.addEventListener('change', send);
    document.querySelectorAll('[data-pck-upload]').forEach(function (b) {
        b.addEventListener('click', function () { file.click(); });
    });
    ['dragenter', 'dragover'].forEach(function (ev) { drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.add('over'); }); });
    ['dragleave', 'drop'].forEach(function (ev) { drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.remove('over'); }); });
    drop.addEventListener('drop', function (e) {
        if (e.dataTransfer && e.dataTransfer.files.length) { file.files = e.dataTransfer.files; send(); }
    });
})();
</script>
@endpush
