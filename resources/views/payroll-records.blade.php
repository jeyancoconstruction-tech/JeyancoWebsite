@extends('layouts')

@section('page_title', 'Payroll Records')

{{-- Payroll Records.

     Laid out after the jeyanco-payroll-records.html mockup (2026-09-26): a period bar, a summary
     (net payroll with what it is made of, and eight figures beside it), then
     the breakdown, whose rows open the worker's payslip in a side panel.

     Every figure is the one PayrollService::computeForRange() returned for
     the period — this file only lays them out. The mock's site and shift
     filters, paid/draft statuses and week-on-week change are not here: the
     records carry none of them. Colours are the theme's tokens, so light and
     dark follow the rest of the app. --}}

@push('styles')
<style>
.prx { --prx-mono: 'JetBrains Mono', ui-monospace, Consolas, monospace; display: flex; flex-direction: column; gap: 10px; }
/* The column's gap is under the shared header already; its own margin comes
   in by the difference, so the period bar sits 12px under it as the content
   does on every page. */
html[data-bs-theme] .main-content .prx > .page-head { margin-bottom: -2px !important; }

.prx-card { background: var(--surface); border: 1px solid var(--border); border-radius: 12px; box-shadow: var(--shadow-xs); }

.prx-btn {
    display: inline-flex; align-items: center; gap: 7px; height: 32px; padding: 0 12px;
    border-radius: 9px; border: 1px solid var(--border-md); background: var(--surface);
    color: var(--text-primary); font-size: 12.5px; font-weight: 600; white-space: nowrap;
    text-decoration: none; cursor: pointer; transition: border-color .15s, filter .15s;
}
.prx-btn:hover { border-color: var(--brand); color: var(--text-primary); }
.prx-btn.pri { background: var(--brand); border-color: var(--brand); color: #fff; }
.prx-btn.pri:hover { filter: brightness(1.08); color: #fff; }
.prx-btn[aria-disabled="true"] { opacity: .5; pointer-events: none; }
.prx-btn svg { width: 15px; height: 15px; flex: none; }
.prx-ib {
    width: 30px; height: 30px; border-radius: 8px; border: 1px solid var(--border-md);
    background: var(--surface); color: var(--text-secondary); display: grid; place-items: center;
    text-decoration: none; cursor: pointer; flex: none;
}
.prx-ib:hover { color: var(--text-primary); border-color: var(--brand); }
.prx-ib svg { width: 14px; height: 14px; }

/* ── Period bar ───────────────────────────────────────────────────────── */
.prx-period { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; padding: 8px 12px; }
.prx-seg { display: flex; border: 1px solid var(--border-md); border-radius: 9px; overflow: hidden; background: var(--bg-subtle); }
.prx-seg button { border: 0; background: none; height: 30px; padding: 0 12px; color: var(--text-secondary); font-size: 12.5px; font-weight: 600; cursor: pointer; }
.prx-seg button:hover { color: var(--text-primary); }
.prx-seg button.on { background: var(--brand); color: #fff; }
.prx-wk { display: flex; align-items: center; gap: 6px; position: relative; }
.prx-when {
    display: flex; flex-direction: column; align-items: flex-start; min-width: 140px;
    padding: 1px 6px; border: 0; border-radius: 8px; background: none; text-align: left; cursor: pointer;
    color: var(--text-primary);
}
.prx-when:hover { background: var(--bg-subtle); }
.prx-when b { font-size: 14px; font-weight: 700; line-height: 1.25; }
.prx-when small { font-size: 11px; color: var(--text-secondary); font-family: var(--prx-mono); font-variant-numeric: tabular-nums; }
/* The native week or date picker the label opens. It stays in the layout
   (a picker cannot open from nothing) but takes no room and no clicks; a
   browser without pickers gets it shown as a plain field instead. */
.prx-pick { position: absolute; left: 44px; top: 100%; width: 1px; height: 1px; opacity: 0; pointer-events: none; border: 0; padding: 0; }
.prx-pick.is-shown {
    position: static; width: 150px; height: 34px; opacity: 1; pointer-events: auto; padding: 0 8px;
    border: 1px solid var(--border-md); border-radius: 8px; background: var(--surface); color: var(--text-primary);
}
.prx-chip {
    display: inline-flex; align-items: center; gap: 7px; height: 28px; padding: 0 6px 0 11px; border-radius: 999px;
    background: var(--brand-subtle); color: var(--brand); font-size: 12px; font-weight: 700; white-space: nowrap;
}
.prx-chip a { display: grid; place-items: center; width: 18px; height: 18px; border-radius: 50%; color: inherit; text-decoration: none; }
.prx-chip a:hover { background: color-mix(in srgb, var(--brand) 18%, transparent); }
.prx-period .sp { flex: 1; }
.prx-sel {
    display: flex; align-items: center; gap: 8px; height: 32px; padding: 0 10px; margin: 0;
    border: 1px solid var(--border-md); border-radius: 9px; background: var(--surface);
}
.prx-sel:focus-within { border-color: var(--brand); box-shadow: 0 0 0 3px var(--brand-subtle); }
.prx-sel svg { width: 15px; height: 15px; color: var(--text-muted); flex: none; }
html[data-bs-theme] .prx .prx-sel input,
html[data-bs-theme] .prx .prx-sel select {
    border: 0 !important; background: transparent !important; box-shadow: none !important; outline: none;
    height: 30px; width: 190px; padding: 0; color: var(--text-primary); font-size: 12.5px; font-weight: 500;
}
/* The open list is drawn by the browser, which takes a see-through field for
   a white one: in the dark theme that was light text on white. */
html[data-bs-theme] .prx .prx-sel select option { background: var(--surface); color: var(--text-primary); }

/* ── Summary ──────────────────────────────────────────────────────────── */
/* Kept short (Michael, 2026-09-26) so the list of employees sits higher:
   tighter padding, a smaller total, one line per label. */
.prx-sum { display: grid; grid-template-columns: minmax(0, 1.25fr) minmax(0, 2fr); gap: 10px; }
.prx-hero { padding: 10px 14px; display: flex; flex-direction: column; justify-content: center; gap: 6px; }
.prx-hero .k {
    display: flex; justify-content: space-between; align-items: center; gap: 8px;
    font-size: 10px; letter-spacing: .12em; text-transform: uppercase; font-weight: 700; color: var(--text-secondary);
}
.prx-tag {
    font-size: 11px; font-weight: 600; letter-spacing: 0; text-transform: none; color: var(--text-secondary);
    background: var(--bg-subtle); border: 1px solid var(--border); border-radius: 6px; padding: 1px 7px; white-space: nowrap;
}
.prx-hero .v { font-size: 22px; font-weight: 800; letter-spacing: -.01em; line-height: 1; font-variant-numeric: tabular-nums; color: var(--text-primary); }
.prx-flow { display: flex; height: 5px; border-radius: 4px; overflow: hidden; background: var(--bg-subtle); }
.prx-flow i { display: block; height: 100%; }
.prx-legend { display: grid; grid-template-columns: repeat(4, auto); justify-content: space-between; gap: 8px; font-size: 10.5px; color: var(--text-secondary); }
.prx-legend span { min-width: 0; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.prx-legend span::before { content: ""; display: inline-block; width: 7px; height: 7px; border-radius: 2px; background: var(--c); margin-right: 5px; }
.prx-legend b { display: block; margin-top: 1px; color: var(--text-primary); font-family: var(--prx-mono); font-size: 12px; font-weight: 600; font-variant-numeric: tabular-nums; white-space: nowrap; }
.prx-tiles {
    display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 1px;
    background: var(--border); border: 1px solid var(--border); border-radius: 12px; overflow: hidden; box-shadow: var(--shadow-xs);
}
.prx-tile { background: var(--surface); padding: 5px 12px; display: flex; flex-direction: column; gap: 1px; min-width: 0; justify-content: center; }
.prx-tile span { font-size: 9.5px; letter-spacing: .1em; text-transform: uppercase; font-weight: 700; color: var(--text-secondary); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.prx-tile b { font-size: 14px; line-height: 1.25; font-weight: 700; font-variant-numeric: tabular-nums; color: var(--text-primary); white-space: nowrap; }
.prx-tile small { font-size: 10.5px; color: var(--text-muted); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.prx-tile.zero b { color: var(--text-muted); }
@media (max-width: 1200px) { .prx-sum { grid-template-columns: minmax(0, 1fr); } }

/* ── Breakdown ────────────────────────────────────────────────────────── */
.prx-list { overflow: hidden; }
.prx-thead { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; padding: 9px 14px; border-bottom: 1px solid var(--border); }
html[data-bs-theme] .prx .prx-h {
    margin: 0 !important; font-size: 14px !important; font-weight: 700 !important; line-height: 1.3 !important;
    letter-spacing: 0 !important; color: var(--text-primary); display: flex; gap: 8px; align-items: center;
}
.prx-h svg { width: 15px; height: 15px; color: var(--brand); }
.prx-thead .sp { flex: 1; }
.prx-note { font-size: 11.5px; color: var(--text-muted); }
.prx-wrap { overflow: auto; }
.prx-table { width: 100%; min-width: 980px; border-collapse: separate; border-spacing: 0; }
.prx-table th, .prx-table td { text-align: right; white-space: nowrap; }
.prx-table thead th {
    position: sticky; top: 0; z-index: 2; padding: 7px 7px;
    background: var(--bg-subtle); border-bottom: 1px solid var(--border);
    font-size: 10px; letter-spacing: .06em; text-transform: uppercase; font-weight: 700; color: var(--text-secondary);
}
.prx-table tbody td {
    padding: 6px 7px; border-bottom: 1px solid var(--border);
    font-size: 12px; font-variant-numeric: tabular-nums; color: var(--text-primary);
}
/* The table's outer edges keep the card's inset. */
.prx-table tr > :first-child { padding-left: 14px; }
.prx-table tr > :last-child { padding-right: 14px; }
/* A long name takes a second line rather than the width the figures need,
   and the employee stays in view while the figures scroll sideways. */
.prx-table td.emp { white-space: normal; min-width: 180px; }
.prx-table th:first-child, .prx-table td:first-child { position: sticky; left: 0; z-index: 1; background: var(--surface); }
.prx-table thead th:first-child, .prx-table tfoot td:first-child { z-index: 3; background: var(--bg-subtle); }
.prx-table tbody tr.prx-dategrp td:first-child { background: var(--bg); }
.prx-table .l { text-align: left; }
.prx-table .sepl { border-left: 1px dashed var(--border-md); }
.prx-table td.z { color: var(--text-muted); }
.prx-table td.ded { color: var(--danger); }
.prx-table td.net { font-weight: 800; font-size: 12.5px; }
.prx-table tbody tr.pr-row { cursor: pointer; }
.prx-table tbody tr.pr-row:hover td { background: var(--bg-subtle); }
.prx-table tbody tr.pr-row:focus-visible { outline: 2px solid var(--brand); outline-offset: -2px; }
.prx-table td small { display: block; font-size: 10.5px; color: var(--text-muted); font-weight: 500; }
.prx-table tfoot td {
    position: sticky; bottom: 0; z-index: 2; padding: 8px 7px;
    background: var(--bg-subtle); border-top: 1px solid var(--border-md);
    font-size: 12px; font-weight: 800; font-variant-numeric: tabular-nums; color: var(--text-primary);
}
.prx-table tfoot td.l { font-size: 10.5px; letter-spacing: .1em; text-transform: uppercase; color: var(--text-secondary); }
.prx-dategrp td { text-align: left !important; background: var(--bg) !important; font-size: 12px !important; font-weight: 700; letter-spacing: .04em; color: var(--text-secondary) !important; cursor: default; }
.prx-empty td { text-align: center !important; padding: 48px 16px !important; color: var(--text-muted) !important; }

.prx-emp { display: flex; gap: 8px; align-items: center; }
.prx-av {
    width: 28px; height: 28px; border-radius: 50%; display: grid; place-items: center; flex: none;
    color: var(--brand); background: var(--brand-subtle);
}
.prx-emp b { display: block; font-size: 12.5px; font-weight: 700; line-height: 1.3; }
.prx-emp small { display: block; color: var(--text-muted); font-size: 11px; }
.prx-shift { display: inline-flex; align-items: center; font-size: 11px; font-weight: 700; border-radius: 6px; padding: 2px 7px; background: var(--bg-subtle); color: var(--text-secondary); }
.prx-shift.day { background: var(--warning-soft); color: var(--warning); }
.prx-shift.night { background: var(--brand-subtle); color: var(--brand); }

/* Lateness is reported, never deducted — so it is a note on the row, not a
   figure in the money columns. */
.pr-late, .pr-leave {
    display: inline-block; margin-left: 6px; padding: 0 6px; border-radius: 999px;
    font-size: 10px; font-weight: 700; vertical-align: 1px;
}
.pr-late { color: var(--warning); background: var(--warning-soft); }
/* A day of approved leave is a paid day with no hours on it; the row says
   what it is, in the money colour — a signed-off day off is not a problem. */
.pr-leave { color: var(--brand); background: var(--brand-subtle); }
.pr-leave.unpaid { color: var(--text-muted); background: var(--bg-subtle); }
/* A day waiting for review on Attendance: not paid until it is settled. */
.pr-review { display: inline-block; margin-left: 6px; padding: 0 7px; border-radius: 999px; font-size: 10.5px; font-weight: 700; vertical-align: 1px;
             color: var(--danger); background: var(--danger-soft); }
.prx-held { display: flex; align-items: center; gap: 10px; padding: 10px 14px; border-radius: 12px; font-size: 13px;
            background: var(--warning-soft); color: var(--text-primary); border: 1px solid color-mix(in srgb, var(--warning) 35%, transparent); }
.prx-held i { width: 8px; height: 8px; border-radius: 50%; background: var(--warning); flex: none; }
.prx-held a { margin-left: auto; font-weight: 700; color: var(--brand); text-decoration: none; white-space: nowrap; }

/* ── The payslip panel ────────────────────────────────────────────────── */
.prx-drawer.offcanvas { --bs-offcanvas-width: min(540px, 100%); background: var(--surface); color: var(--text-primary); border-left: 1px solid var(--border); }
.prx-dh { padding: 18px 22px; border-bottom: 1px solid var(--border); display: flex; gap: 12px; align-items: center; }
.prx-dh .prx-av { width: 46px; height: 46px; font-size: 16px; }
.prx-dh b { display: block; font-size: 17px; }
.prx-dh small { color: var(--text-muted); font-size: 12.5px; }
.prx-dh .prx-ib { margin-left: auto; }
.prx-db { padding: 18px 22px; overflow: auto; display: flex; flex-direction: column; gap: 18px; flex: 1; }
.prx-netbox {
    border-radius: 14px; padding: 16px 18px; border: 1px solid var(--border);
    background: linear-gradient(135deg, var(--brand-subtle), transparent);
    display: flex; justify-content: space-between; align-items: flex-end; gap: 10px;
}
.prx-netbox span { font-size: 11px; letter-spacing: .12em; text-transform: uppercase; font-weight: 700; color: var(--text-secondary); }
.prx-netbox b { display: block; font-size: 30px; font-weight: 800; font-variant-numeric: tabular-nums; }
.prx-netbox small { color: var(--text-secondary); font-size: 12.5px; text-align: right; }
.prx-dsec h4 { margin: 0 0 8px !important; font-size: 11px !important; letter-spacing: .12em; text-transform: uppercase; color: var(--text-secondary); font-weight: 700; }
.prx-lines { list-style: none; margin: 0; padding: 0; }
.prx-lines li { display: flex; justify-content: space-between; gap: 10px; padding: 8px 0; border-bottom: 1px dashed var(--border); font-size: 13.5px; }
.prx-lines li span { color: var(--text-secondary); }
.prx-lines li b { font-family: var(--prx-mono); font-weight: 600; font-variant-numeric: tabular-nums; white-space: nowrap; }
.prx-lines li.tot { border-bottom: 0; border-top: 1px solid var(--border-md); font-weight: 800; }
.prx-lines li.tot span { color: var(--text-primary); }
.prx-days { display: grid; grid-template-columns: repeat(7, minmax(0, 1fr)); gap: 6px; }
.prx-days div { border-radius: 9px; padding: 8px 4px; text-align: center; background: var(--bg-subtle); display: flex; flex-direction: column; gap: 3px; font-size: 11px; color: var(--text-muted); }
.prx-days div b { font-size: 13px; color: var(--text-primary); font-family: var(--prx-mono); }
.prx-days div.w { background: var(--brand-subtle); }
.prx-days div.lv { background: var(--violet-soft); }
.prx-days div em { font-style: normal; font-size: 10px; color: var(--success); }
.prx-days div.lv em { color: var(--violet); }
.prx-days div.rv { background: var(--danger-soft); }
.prx-days div.rv b, .prx-days div.rv em { color: var(--danger); }
.rc-basis {
    margin: 0; padding: 8px 10px; border-radius: 8px; background: var(--bg-subtle); border: 1px solid var(--border);
    font-size: 12px; color: var(--text-secondary); font-variant-numeric: tabular-nums;
}
/* Three label-and-figure pairs, each one cell, so a pair cannot split. The
   bonus is added to net, not to gross, so it sits in the arithmetic that
   reaches net rather than in the earnings. */
.rc-math {
    display: grid; grid-template-columns: repeat(auto-fit, minmax(140px, 1fr)); gap: 6px 14px;
    padding: 9px 12px; border-radius: 8px; background: var(--bg-subtle); border: 1px solid var(--border);
    font-size: 12px; font-variant-numeric: tabular-nums;
}
.rc-math-item { display: flex; justify-content: space-between; gap: 10px; min-width: 0; }
.rc-math span { color: var(--text-secondary); }
.rc-math b { color: var(--text-primary); font-weight: 700; white-space: nowrap; }
.prx-df { padding: 14px 22px; border-top: 1px solid var(--border); display: flex; gap: 8px; justify-content: flex-end; flex-wrap: wrap; }
/* The chat button floats bottom-right, exactly where the panel's buttons are. */
body:has(.prx-drawer.show) .chatbot-fab,
body:has(.prx-drawer.showing) .chatbot-fab { visibility: hidden; }

/* ── Preview & download ───────────────────────────────────────────────── */
/* A payslip is a sheet of paper wide; the register is twelve columns, and
   gets the room for them. */
.prx-modal .modal-dialog { max-width: min(860px, calc(100% - 32px)); transition: max-width .2s ease; }
.prx-modal.is-wide .modal-dialog { max-width: min(1200px, calc(100% - 32px)); }
.prx-modal .modal-content { background: var(--surface); color: var(--text-primary); border: 1px solid var(--border); border-radius: 18px; overflow: hidden; }
.prx-mh { padding: 16px 20px; display: flex; gap: 12px; align-items: center; border-bottom: 1px solid var(--border); flex-wrap: wrap; }
html[data-bs-theme] .prx-modal .prx-mh h3 { margin: 0 !important; font-size: 17px !important; font-weight: 700 !important; line-height: 1.3 !important; color: var(--text-primary); }
.prx-mh small { color: var(--text-muted); font-size: 12.5px; }
.prx-mh .sp { flex: 1; }
.prx-mb { padding: 18px 20px; background: var(--bg-subtle); }
.prx-opts { display: flex; gap: 10px; flex-wrap: wrap; }
.prx-opt {
    flex: 1; min-width: 180px; border: 1px solid var(--border-md); border-radius: 12px; padding: 12px 14px;
    background: var(--surface); color: var(--text-primary); text-align: left; cursor: pointer;
    display: flex; flex-direction: column; gap: 3px; font: inherit;
}
.prx-opt b { font-size: 13.5px; }
.prx-opt small { color: var(--text-muted); font-size: 12px; }
.prx-opt:hover { border-color: var(--brand); }
.prx-opt.on { border-color: var(--brand); box-shadow: 0 0 0 1px var(--brand) inset; }
.prx-pv-pick { margin-top: 14px; max-width: 360px; }
/* The searchable box, sized like the page's other pickers (.prx-sel). */
html[data-bs-theme] .prx-pv-pick .ss-input {
    height: 32px !important; min-height: 32px; padding-left: 32px !important; border-radius: 9px !important;
    border-color: var(--border-md) !important; background-color: var(--surface) !important;
    font-size: 12.5px !important; font-weight: 500; color: var(--text-primary);
}
.prx-pv-pick .ss-glass { left: 11px; width: 14px; height: 14px; }
/* The payslip page itself, framed: what is previewed is what prints. */
.prx-pv-frame { display: block; width: 100%; height: min(62vh, 760px); margin-top: 14px; border: 1px solid var(--border); border-radius: 10px; background: #e5e7eb; }
.prx-pv-empty { margin-top: 16px; padding: 32px 16px; text-align: center; color: var(--text-muted); }
.prx-mf { padding: 14px 20px; display: flex; gap: 8px; align-items: center; justify-content: flex-end; border-top: 1px solid var(--border); flex-wrap: wrap; }
.prx-mf .note { margin-right: auto; font-size: 12px; color: var(--text-muted); }

/* The paper: what gets printed looks like paper in either theme. */
.prx-slip { margin-top: 16px; background: #fff; color: #0f1b2d; border-radius: 10px; padding: 24px 26px; font-size: 12.5px; box-shadow: 0 8px 24px rgba(15, 27, 45, .14); }
.prx-slip header { display: flex; justify-content: space-between; align-items: flex-start; gap: 12px; border-bottom: 2px solid #0f1b2d; padding-bottom: 12px; margin-bottom: 14px; }
.prx-slip header .co { display: flex; gap: 10px; align-items: center; }
.prx-slip header img { width: 36px; height: 36px; border-radius: 50%; object-fit: cover; }
.prx-slip header b { display: block; font-size: 16px; letter-spacing: .06em; }
.prx-slip header small { display: block; color: #56657d; }
.prx-slip .who { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 4px 20px; margin-bottom: 14px; }
.prx-slip .who span { color: #56657d; }
.prx-slip .two { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 20px; }
.prx-slip .two > div { display: flex; flex-direction: column; }
.prx-slip h5 { margin: 0 0 6px !important; font-size: 10.5px !important; letter-spacing: .12em; text-transform: uppercase; color: #56657d; font-weight: 700; }
.prx-slip .r { display: flex; justify-content: space-between; gap: 10px; padding: 4px 0; border-bottom: 1px dotted #d6dde8; font-variant-numeric: tabular-nums; }
.prx-slip .r.t { font-weight: 800; border-bottom: 0; border-top: 1px solid #0f1b2d; margin-top: auto; }
.prx-slip .bonus { margin-top: 12px; display: flex; justify-content: space-between; color: #12793a; font-weight: 700; font-variant-numeric: tabular-nums; }
.prx-slip .netline { margin-top: 12px; background: #eef3fb; border-radius: 8px; padding: 12px 14px; display: flex; justify-content: space-between; font-size: 15px; font-weight: 800; font-variant-numeric: tabular-nums; }
.prx-slip .sign { display: flex; justify-content: space-between; gap: 20px; margin-top: 26px; color: #56657d; font-size: 11px; }
.prx-slip .sign div { flex: 1; border-top: 1px solid #8a97ab; padding-top: 4px; text-align: center; }
.prx-slip.reg { overflow: auto; padding: 22px 20px; }
.prx-slip table { width: 100%; border-collapse: collapse; font-size: 11.5px; white-space: nowrap; }
.prx-slip th { padding: 6px 5px; border-bottom: 1px solid #0f1b2d; text-align: right; font-size: 10px; letter-spacing: .04em; text-transform: uppercase; color: #56657d; }
.prx-slip td { padding: 6px 5px; border-bottom: 1px dotted #d6dde8; text-align: right; font-variant-numeric: tabular-nums; }
.prx-slip .r.none { color: #8a97ab; }
.prx-slip th.l, .prx-slip td.l { text-align: left; }
.prx-slip tfoot td { font-weight: 800; border-bottom: 0; border-top: 1px solid #0f1b2d; }

/* ── Sheet view (partials/payroll-sheet) ──────────────────────────────────
   The same week as a spreadsheet, in the site's colours. */
.prx-viewseg button { height: 28px; padding: 0 11px; font-size: 12px; }
.prx-list[data-view="sheet"] #prTableWrap, .prx-list[data-view="sheet"] [data-prx-tblnote] { display: none; }
.psh { display: flex; flex-direction: column; min-height: 0; }
.psh[hidden] { display: none; }
.psh-fbar { display: flex; align-items: stretch; border-bottom: 1px solid var(--border); background: var(--bg-subtle); font-size: 12.5px; min-height: 34px; }
.psh-name { width: 64px; flex: none; display: grid; place-items: center; font-weight: 800; color: var(--text-primary); border-right: 1px solid var(--border); font-variant-numeric: tabular-nums; }
.psh-fx { width: 34px; flex: none; display: grid; place-items: center; font-style: italic; font-weight: 800; color: var(--brand); border-right: 1px solid var(--border); font-family: Georgia, serif; }
.psh-f { flex: 1; min-width: 0; padding: 0 12px; display: flex; align-items: center; font-family: ui-monospace, Consolas, monospace; font-size: 12px; color: var(--text-primary); overflow: hidden; white-space: nowrap; text-overflow: ellipsis; }
.psh-val { flex: none; padding: 0 12px; display: flex; align-items: center; font-weight: 800; color: var(--brand); font-variant-numeric: tabular-nums; }
.psh-wrap { overflow: auto; flex: 1; min-height: 0; }
.psh-grid { border-collapse: separate; border-spacing: 0; width: 100%; min-width: 1060px; font-size: 12.5px; }
.psh-grid th, .psh-grid td { border-right: 1px solid var(--border); border-bottom: 1px solid var(--border); padding: 5px 9px; white-space: nowrap; height: 32px; }
.psh-grid thead th { position: sticky; top: 0; z-index: 3; background: var(--bg-subtle); color: var(--text-muted); font-size: 11px; font-weight: 600; text-align: center; height: 24px; padding: 2px 6px; }
.psh-grid thead th.on { background: color-mix(in srgb, var(--brand) 14%, var(--surface)); color: var(--brand); box-shadow: inset 0 -2px 0 var(--brand); }
.psh-corner { width: 40px; left: 0; z-index: 4 !important; }
.psh-rn { position: sticky; left: 0; z-index: 2; width: 40px; min-width: 40px; background: var(--bg-subtle); color: var(--text-muted); font-size: 11px; font-weight: 600; text-align: center; }
.psh-rn.on { background: color-mix(in srgb, var(--brand) 14%, var(--surface)); color: var(--brand); }
.psh-head td { position: sticky; top: 24px; z-index: 2; background: var(--surface); font-size: 11px; font-weight: 700; letter-spacing: .04em; text-transform: uppercase; color: var(--text-secondary); text-align: center; box-shadow: inset 0 -2px 0 var(--border-md); }
.psh-grid td { background: var(--surface); color: var(--text-primary); cursor: cell; outline: none; }
.psh-grid td.n { text-align: right; font-variant-numeric: tabular-nums; }
.psh-grid td.t { text-align: left; }
.psh-grid td small { margin-left: 6px; font-size: 10.5px; color: var(--text-muted); font-weight: 500; }
.psh-grid td.lock { background: var(--bg-subtle); }
.psh-grid td.zero { color: var(--text-muted); }
.psh-grid td.strong { font-weight: 800; }
.psh-grid td.neg { color: var(--danger); }
.psh-grid td.netc { color: var(--brand); }
.psh-grid td.edit { background: color-mix(in srgb, var(--warning) 10%, var(--surface)); }
.psh-grid td.edit.can:hover { box-shadow: inset 0 0 0 1px var(--warning); }
.psh-grid td.sel { box-shadow: inset 0 0 0 2px var(--brand); background: color-mix(in srgb, var(--brand) 9%, var(--surface)); }
.psh-grid td.rng { background: color-mix(in srgb, var(--brand) 9%, var(--surface)); }
.psh-grid tr.psh-tot td { position: sticky; bottom: 0; z-index: 2; background: var(--bg-subtle); border-top: 2px solid var(--border-md); }
.psh-grid tr.psh-tot th { bottom: 0; z-index: 3; }
/* Column A (the employee) stays in view, like Freeze Panes. */
.psh-grid td[data-c="A"], .psh-head td:first-of-type { position: sticky; left: 40px; z-index: 1; min-width: 230px; max-width: 260px; overflow: hidden; text-overflow: ellipsis; box-shadow: 1px 0 0 var(--border-md); }
.psh-grid thead th[data-c="A"] { left: 40px; z-index: 5; }
.psh-head td:first-of-type { z-index: 3; text-align: left; }
.psh-grid tr.psh-tot td[data-c="A"] { z-index: 3; }
.psh-grid td[data-c="A"].sel { box-shadow: inset 0 0 0 2px var(--brand), 1px 0 0 var(--border-md); }
.psh-status { display: flex; align-items: center; gap: 16px; flex-wrap: wrap; padding: 7px 14px; border-top: 1px solid var(--border); background: var(--bg-subtle); font-size: 12px; color: var(--text-secondary); }
.psh-status .sp { flex: 1; }
.psh-status b { color: var(--text-primary); font-variant-numeric: tabular-nums; }
.psh-leg { display: inline-flex; align-items: center; gap: 6px; font-size: 11.5px; }
.psh-leg i { width: 12px; height: 12px; border-radius: 3px; border: 1px solid var(--border-md); background: var(--surface); }
.psh-leg i.lk { background: var(--bg-subtle); }
.psh-leg i.ed { background: color-mix(in srgb, var(--warning) 18%, var(--surface)); }
.psh-pop { position: fixed; z-index: 1080; width: 280px; display: flex; flex-direction: column; gap: 8px; padding: 14px; border-radius: 12px;
           background: var(--surface); border: 1px solid var(--border-md); box-shadow: var(--shadow-lg, 0 12px 32px rgba(0,0,0,.18)); font-size: 12.5px; }
.psh-pop[hidden] { display: none; }
.psh-pop label { display: flex; flex-direction: column; gap: 4px; font-weight: 600; color: var(--text-secondary); }
.psh-pop input { height: 34px; border: 1px solid var(--border-md); border-radius: 8px; padding: 0 10px; background: var(--surface); color: var(--text-primary); font: inherit; }
.psh-pop small { color: var(--text-muted); }
.psh-popb { display: flex; justify-content: flex-end; gap: 8px; }
</style>
@endpush

@section('content')
@php
    $isDaily = $period['mode'] === 'daily';
    $start   = \Carbon\Carbon::parse($period['from']);
    $end     = \Carbon\Carbon::parse($period['to']);
    $dur     = fn ($m) => \App\Support\WorkSchedule::duration((int) round((float) $m));
    $peso    = fn ($n) => '₱' . number_format((float) $n, 2);

    // ── Read off the day rows ────────────────────────────────────────────
    // The daily rate and shift belong to the worker rather than to a day, so
    // they are read off any day they worked; so is the hourly the days were
    // actually priced at, so nothing has to divide and guess. The hours per
    // day and the overtime minutes are the same rows, added up.
    $rateOf = $shiftOf = $hourlyOf = $otOf = $grid = [];
    $holidayShifts = 0;
    foreach ($days as $day) {
        foreach ($day['details'] as $d) {
            $id = $d['employee_id'];
            $rateOf[$id]   ??= $d['dailyRate'];
            $shiftOf[$id]  ??= $d['shift'];
            $hourlyOf[$id] ??= $d['rate'] ?? null;
            $otOf[$id]      = ($otOf[$id] ?? 0) + (int) ($d['ot_minutes'] ?? 0);
            if ($d['is_holiday'] ?? false) { $holidayShifts++; }

            $cell = $grid[$id][$day['date']] ?? ['min' => 0, 'ot' => 0, 'leave' => null];
            $cell['min'] += (int) ($d['minutes'] ?? 0);
            $cell['ot']  += (int) ($d['ot_minutes'] ?? 0);
            if ($d['leave'] ?? false) { $cell['leave'] = $d['leave_type'] ?? __('Leave'); }
            $grid[$id][$day['date']] = $cell;
        }
    }
    // A worker on leave all week worked no day to read a rate or a shift off,
    // so the week's own figures fill the gap — otherwise they show at ₱0.00 a
    // day while being paid for the week.
    foreach ($employees as $empRow) {
        foreach ($empRow['periods'] as $p) {
            $rateOf[$empRow['employee_id']]  ??= $p['dailyRate'] ?? null;
            $shiftOf[$empRow['employee_id']] ??= $p['shift'] ?? null;
        }
    }

    // ── One slip per worker ──────────────────────────────────────────────
    // Built from the same totals as before. The deductions are summed from
    // the weekly rows because only those carry them itemised. Regular pay is
    // the gross less every premium in it and less the paid leave: a day off
    // is not regular pay, and it gets a line of its own. The bonus is added
    // to net, not to gross.
    $palette = ['#2563eb', '#7c3aed', '#0d9488', '#be123c', '#4f46e5', '#0369a1', '#b45309', '#15803d'];
    $weekDates = [];
    for ($d = $start->copy(); $d->lte($end); $d->addDay()) { $weekDates[] = $d->copy(); }

    $slips = [];
    foreach ($employees as $emp) {
        $t  = $emp['totals'];
        $id = $emp['employee_id'];
        $sss = $phil = $pag = $tax = $vale = $other = $adv = $defer = $late = 0;
        foreach ($emp['periods'] as $pp) {
            $sss   += $pp['sssDeduction'];
            $phil  += $pp['philhealthDeduction'];
            $pag   += $pp['pagibigDeduction'];
            $tax   += $pp['withholdingTax'];
            $vale  += $pp['vale'];
            $adv   += $pp['vale_advance'] ?? 0;
            $defer += $pp['cash_advance_deferred'] ?? 0;
            $other += $pp['manualDeductions'];
            $late  += (int) ($pp['late_minutes'] ?? 0);
        }

        $regular = round($t['gross'] - $t['overtime'] - $t['holidayPay']
                       - ($t['restDayPay'] ?? 0) - ($t['nightDiffPay'] ?? 0)
                       - ($t['leavePay'] ?? 0), 2);

        $slips[$id] = [
            'id'        => $id,
            'code'      => '#' . str_pad($id, 4, '0', STR_PAD_LEFT),
            'name'      => $emp['name'],
            'initial'   => mb_strtoupper(mb_substr($emp['name'], 0, 1)),
            'color'     => $palette[$id % count($palette)],
            'position'  => $emp['position'] ?? '',
            'shift'     => $shiftOf[$id] ?? null,
            'dailyRate' => (float) ($rateOf[$id] ?? 0),
            'rate'      => $hourlyOf[$id] ?? null,
            'workdays'  => $t['workdays'],
            'minutes'   => $t['minutes'],
            'duration'  => $dur($t['minutes']),
            'otDur'     => ($otOf[$id] ?? 0) > 0 ? $dur($otOf[$id]) : '',
            'regular'   => $regular,
            'overtime'  => $t['overtime'],
            'night'     => $t['nightDiffPay'] ?? 0,
            'leave'     => $t['leavePay'] ?? 0,
            'leaveDays' => $t['leaveDays'] ?? 0,
            'holiday'   => $t['holidayPay'],
            'rest'      => $t['restDayPay'] ?? 0,
            'bonus'     => $t['bonus'],
            'gross'     => $t['gross'],
            'sss'       => round($sss, 2),
            'phil'      => round($phil, 2),
            'pag'       => round($pag, 2),
            'tax'       => round($tax, 2),
            'vale'      => round($vale, 2),
            'advance'   => round($adv, 2),
            'deferred'  => round($defer, 2),
            'other'     => round($other, 2),
            'late'      => $late,
            // Days held back for review on Attendance — not in any figure here.
            'review'    => count($held[$id] ?? []),
            'ded'       => $t['totalDeductions'],
            'net'       => $t['net'],
            // The week at a glance, for the panel. A day is its hours, its
            // overtime, or the leave it was.
            'days'      => array_map(function (\Carbon\Carbon $date) use ($grid, $id, $dur, $held) {
                $c = $grid[$id][$date->toDateString()] ?? null;
                return [
                    'label'  => $date->format('D j'),
                    'dur'    => $c && $c['min'] > 0 ? $dur($c['min']) : '',
                    'ot'     => $c && $c['ot'] > 0 ? $dur($c['ot']) : '',
                    'leave'  => $c['leave'] ?? null,
                    'review' => in_array($date->toDateString(), $held[$id] ?? [], true),
                ];
            }, $weekDates),
        ];
    }

    $sumOf = fn ($k) => round(array_sum(array_column($slips, $k)), 2);
    $showNight = $sumOf('night') > 0;
    $showLeave = $sumOf('leave') > 0;
    $cols = 12 + ($isDaily ? 0 : 1) + ($showNight ? 1 : 0) + ($showLeave ? 1 : 0);

    // ── Where the period bar goes ────────────────────────────────────────
    $keep = array_filter(['employee' => $search !== '' ? $search : null, 'site' => $siteId]);
    if ($isDaily) {
        $prevUrl  = route('payroll-records', ['mode' => 'daily', 'date' => $start->copy()->subDay()->toDateString()] + $keep);
        $nextUrl  = route('payroll-records', ['mode' => 'daily', 'date' => $start->copy()->addDay()->toDateString()] + $keep);
        $whenBig  = $start->format('l, M j');
        $whenSub  = $start->format('m/d/Y');
        $short    = $start->format('M j');
        $unit     = __('day');
    } else {
        $prevUrl  = route('payroll-records', ['mode' => 'weekly', 'week' => $start->copy()->subWeek()->format('o-\WW')] + $keep);
        $nextUrl  = route('payroll-records', ['mode' => 'weekly', 'week' => $start->copy()->addWeek()->format('o-\WW')] + $keep);
        $whenBig  = __('Week') . ' ' . $start->isoWeek . ', ' . $start->isoWeekYear;
        $whenSub  = $start->format('m/d') . ' – ' . $end->format('m/d/Y');
        $short    = __('Week') . ' ' . $start->isoWeek;
        $unit     = __('week');
    }
    $clearUrl = route('payroll-records', array_filter([
        'mode' => $period['mode'],
        'week' => $isDaily ? null : $start->format('o-\WW'),
        'date' => $isDaily ? $start->toDateString() : null,
        'site' => $siteId,
    ]));

    // ── The summary's bar: what the pay is made of ──────────────────────
    // Regular pay (and paid leave), the premiums on top, the bonus, and the
    // part of it that went to deductions — carved from the regular pay, as
    // the deductions are taken from the pay rather than added to it.
    $premiums = round($summary['overtime'] + $summary['holidayPay'] + ($summary['restDayPay'] ?? 0) + $sumOf('night'), 2);
    $base     = round($sumOf('regular') + $sumOf('leave'), 2);
    $ded      = $summary['totalDeductions'];
    $segs     = [
        ['var(--brand)',   max(0, $base - $ded)],
        ['var(--success)', max(0, $premiums)],
        ['var(--warning)', max(0, $summary['bonus'])],
        ['var(--danger)',  max(0, $ded)],
    ];
    $segTotal = array_sum(array_column($segs, 1)) ?: 1;

    $otPct   = (int) round(((float) ($rates['ot_multiplier'] ?? 1.25)) * 100);
    $restPct = (int) round(((float) ($rates['rest_day_multiplier'] ?? 1.3)) * 100);
    $otMins  = array_sum($otOf);

    $icon = [
        'xls'   => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M14 3H7a2 2 0 00-2 2v14a2 2 0 002 2h10a2 2 0 002-2V8z"/><path d="M14 3v5h5M9 13l6 5M15 13l-6 5"/></svg>',
        'dl'    => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M14 3H7a2 2 0 00-2 2v14a2 2 0 002 2h10a2 2 0 002-2V8z"/><path d="M14 3v5h5M12 11v6M9 14l3 3 3-3"/></svg>',
        'prev'  => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M15 6l-6 6 6 6"/></svg>',
        'next'  => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M9 6l6 6-6 6"/></svg>',
        'find'  => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/></svg>',
        'cal'   => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/></svg>',
        'x'     => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true" width="12" height="12"><path d="M6 6l12 12M18 6L6 18"/></svg>',
        'close' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>',
        'print' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M6 9V3h12v6M6 18H4a1 1 0 01-1-1v-6a2 2 0 012-2h14a2 2 0 012 2v6a1 1 0 01-1 1h-2"/><rect x="6" y="14" width="12" height="7" rx="1"/></svg>',
    ];

    $shiftClass = fn (?string $s) => $s === null ? '' : (str_contains(strtolower($s), 'night') ? 'night' : (str_contains(strtolower($s), 'day') ? 'day' : ''));
    $money = fn ($v, string $cls = '') => '<td class="' . ((float) $v ? $cls : 'z') . '">' . ((float) $v ? e($peso($v)) : '—') . '</td>';
@endphp

<div class="prx">

    <x-page-header :title="__('Payroll Records')">
        <x-slot:actions>
            <button type="button" class="prx-btn" data-prx-preview="register">{!! $icon['xls'] !!} {{ __('Export register') }}</button>
            <button type="button" class="prx-btn pri" data-prx-preview="single">{!! $icon['dl'] !!} {{ __('Preview & Download') }}</button>
        </x-slot:actions>
    </x-page-header>

    {{-- ── Period ──────────────────────────────────────────────────────────
         A week (Monday to Sunday) or a single day, not a loose range: the
         daily breakdown is the days inside a pay period. The arrows step one
         week or one day; the label opens the calendar to jump further. --}}
    <form class="prx-card prx-period" method="GET" action="{{ route('payroll-records') }}" id="prFilter" aria-label="{{ __('Period') }}">
        <input type="hidden" name="mode" id="mode" value="{{ $period['mode'] }}">

        <div class="prx-seg" role="group" aria-label="{{ __('View') }}">
            <button type="button" class="{{ $isDaily ? '' : 'on' }}" data-mode="weekly" aria-pressed="{{ $isDaily ? 'false' : 'true' }}">{{ __('Weekly') }}</button>
            <button type="button" class="{{ $isDaily ? 'on' : '' }}" data-mode="daily" aria-pressed="{{ $isDaily ? 'true' : 'false' }}">{{ __('Daily') }}</button>
        </div>

        <div class="prx-wk">
            <a class="prx-ib" href="{{ $prevUrl }}" aria-label="{{ $isDaily ? __('Previous day') : __('Previous week') }}">{!! $icon['prev'] !!}</a>
            <button type="button" class="prx-when" id="prWhen" title="{{ __('Pick a') }} {{ $unit }}">
                <b>{{ $whenBig }}</b><small>{{ $whenSub }}</small>
            </button>
            {{-- Switching between Weekly and Daily stays where you are: a day
                 opens the week it is in, and a week opens on today when today
                 is in it, otherwise on its Monday. --}}
            @if($isDaily)
                <input type="date" name="date" value="{{ $start->toDateString() }}" class="prx-pick" id="prPick" aria-label="{{ __('Date') }}">
                <input type="hidden" name="week" value="{{ $start->format('o-\WW') }}">
            @else
                <input type="week" name="week" value="{{ $start->format('o-\WW') }}" class="prx-pick" id="prPick" aria-label="{{ __('Week') }}">
                <input type="hidden" name="date" value="{{ now()->between($start->copy()->startOfDay(), $end->copy()->endOfDay()) ? now()->toDateString() : $start->toDateString() }}">
            @endif
            <a class="prx-ib" href="{{ $nextUrl }}" aria-label="{{ $isDaily ? __('Next day') : __('Next week') }}">{!! $icon['next'] !!}</a>
        </div>

        @if($search !== '')
            <span class="prx-chip">
                “{{ $search }}” · {{ count($employees) }} {{ count($employees) === 1 ? __('employee') : __('employees') }}
                <a href="{{ $clearUrl }}" aria-label="{{ __('Show all employees') }}">{!! $icon['x'] !!}</a>
            </span>
        @endif

        <span class="sp"></span>

        {{-- One site's crew, or every site as a whole. --}}
        <label class="prx-sel">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M12 21s-7-6.2-7-11.5A7 7 0 0112 2.5a7 7 0 017 7C19 14.8 12 21 12 21z"/><circle cx="12" cy="9.5" r="2.5"/></svg>
            <select name="site" id="prSite" aria-label="{{ __('Site') }}">
                <option value="">{{ __('All sites') }}</option>
                @foreach($sites as $st)
                    <option value="{{ $st->id }}" @selected($siteId === $st->id)>{{ $st->name }}</option>
                @endforeach
            </select>
        </label>

        <label class="prx-sel">
            {!! $icon['find'] !!}
            <input type="text" name="employee" value="{{ $search }}" placeholder="{{ __('Employee name or ID') }}"
                   autocomplete="off" aria-label="{{ __('Employee name or ID') }}" enterkeyhint="search">
        </label>
    </form>

    {{-- ── Summary ─────────────────────────────────────────────────────────
         Every figure here is computed from attendance, leave, advances and
         the payroll settings — so it follows all four. --}}
    <section class="prx-sum" id="prSummary" data-live="payroll attendance leave advances settings" aria-label="{{ __('Summary') }}">
        <div class="prx-card prx-hero">
            <div class="k"><span>{{ __('Net payroll') }}</span><span class="prx-tag">{{ $short }}</span></div>
            <div class="v">{{ $peso($summary['net']) }}</div>
            <div class="prx-flow" aria-hidden="true">
                @foreach($segs as [$c, $v])
                    @if($v > 0)<i style="width:{{ round($v / $segTotal * 100, 3) }}%;background:{{ $c }}"></i>@endif
                @endforeach
            </div>
            <div class="prx-legend">
                <span style="--c:var(--brand)">{{ __('Regular pay') }}<b>{{ $peso($base) }}</b></span>
                <span style="--c:var(--success)">{{ __('OT & premiums') }}<b>{{ $peso($premiums) }}</b></span>
                <span style="--c:var(--warning)">{{ __('Bonus') }}<b>{{ $peso($summary['bonus']) }}</b></span>
                <span style="--c:var(--danger)">{{ __('Deductions') }}<b>−{{ $peso($ded) }}</b></span>
            </div>
        </div>

        <div class="prx-tiles">
            @php
                $tiles = [
                    [__('Gross pay'),    $peso($summary['gross']),           __('Before deductions'),                         (float) $summary['gross']],
                    [__('Deductions'),   $peso($summary['totalDeductions']), ($rates['withholding_tax'] ?? false)
                                                                                ? __('SSS · PhilHealth · Pag-IBIG · tax · vale')
                                                                                : __('SSS · PhilHealth · Pag-IBIG · vale'),    (float) $summary['totalDeductions']],
                    [__('Overtime'),     $peso($summary['overtime']),        $otMins > 0 ? $dur($otMins) . ' ' . __('at') . ' ' . $otPct . '%' : __('No overtime'), (float) $summary['overtime']],
                    [__('Holiday pay'),  $peso($summary['holidayPay']),      $holidayShifts > 0
                                                                                ? $holidayShifts . ' ' . ($holidayShifts === 1 ? __('holiday shift') : __('holiday shifts'))
                                                                                : ($isDaily ? __('Not a holiday') : __('No holidays this week')), (float) $summary['holidayPay']],
                    [__('Rest day pay'), $peso($summary['restDayPay'] ?? 0), __('Rest days at') . ' ' . $restPct . '%',        (float) ($summary['restDayPay'] ?? 0)],
                    [__('Bonus'),        $peso($summary['bonus']),           __('Added after deductions'),                    (float) $summary['bonus']],
                    [__('Employees'),    (string) $summary['employee_count'], $isDaily ? __('Paid this day') : __('Paid this week'), (float) $summary['employee_count']],
                    [__('Hours / days'), $dur($summary['minutes']),          $summary['workdays'] . ' ' . ($summary['workdays'] === 1 ? __('man-day') : __('man-days')), (float) $summary['minutes']],
                ];
            @endphp
            @foreach($tiles as [$k, $v, $s, $n])
                <div class="prx-tile {{ $n ? '' : 'zero' }}"><span>{{ $k }}</span><b>{{ $v }}</b><small title="{{ $s }}">{{ $s }}</small></div>
            @endforeach
        </div>
    </section>

    {{-- Days waiting for review on Attendance are left out of every figure
         above and below until the office settles them. --}}
    @php
        // Days typed in from a paper DTR (not kiosk scans) among the workers on screen.
        try {
            $dtrDays = \App\Models\Attendance::where('source', 'dtr')
                ->whereBetween('date', [$period['from'], $period['to']])
                ->whereIn('employee_id', array_column($employees, 'employee_id'))
                ->get(['employee_id', 'date'])
                ->unique(fn ($a) => $a->employee_id . '|' . substr((string) $a->date, 0, 10))->count();
        } catch (\Throwable $e) {
            $dtrDays = 0;
        }
    @endphp
    @if($dtrDays > 0)
        <div class="prx-held" role="status" style="background:#fffbeb;border-color:#fde68a"><i style="background:#d97706"></i>
            <span><b>{{ $dtrDays }} {{ $dtrDays === 1 ? __('workday') : __('workdays') }} {{ __('from the paper DTR') }}</b> — {{ __('typed in from the Daily Time Record, not scanned at a kiosk. Marked “DTR” on Attendance.') }}</span>
        </div>
    @endif
    @php $heldDays = array_sum(array_map('count', $held ?? [])); @endphp
    @if($heldDays > 0)
        <div class="prx-held" role="status"><i></i>
            <span><b>{{ $heldDays }} {{ $heldDays === 1 ? __('day is') : __('days are') }}</b> {{ __('waiting for review on Attendance and not paid yet.') }}
                {{ count($held) === 1 ? __('1 employee.') : count($held) . ' ' . __('employees.') }}</span>
            <a href="{{ route('attendance', ['tab' => 'history', 'view' => 'missed']) }}">{{ __('Open Needs review') }} →</a>
        </div>
    @endif

    {{-- ── The breakdown ───────────────────────────────────────────────────
         A week is one row per worker; a day is one row per shift. The money
         columns add up to Gross, then Deductions come off and the Bonus goes
         on to make Net. Night differential and paid leave get a column only
         when the period has any. A row opens that worker's payslip. --}}
    <section class="prx-card prx-list" id="prBreakdown" data-live="payroll attendance leave advances settings employees"
             data-fill-screen aria-label="{{ __('Breakdown') }}">
        <div class="prx-thead">
            <h2 class="prx-h">{!! $icon['cal'] !!} {{ $isDaily ? __('Daily breakdown') : __('Weekly breakdown') }}</h2>
            <span class="prx-note">{{ count($employees) }} {{ count($employees) === 1 ? __('employee') : __('employees') }}</span>
            <span class="sp"></span>
            <span class="prx-note" data-prx-tblnote>{{ __('Click a row for the full payslip') }}</span>
            @unless($isDaily)
                {{-- Table or Sheet (spreadsheet) view of the same week. --}}
                <div class="prx-seg prx-viewseg" role="group" aria-label="{{ __('Layout') }}">
                    <button type="button" class="on" data-prx-view="table" aria-pressed="true">{{ __('Table') }}</button>
                    <button type="button" data-prx-view="sheet" aria-pressed="false">{{ __('Sheet') }}</button>
                </div>
            @endunless
        </div>
        <div class="prx-wrap" id="prTableWrap" data-fill-scroll>
            <table class="prx-table">
                <thead>
                    <tr>
                        <th class="l">{{ __('Employee') }}</th>
                        <th class="l">{{ __('Shift') }}</th>
                        @unless($isDaily)<th>{{ __('Days') }}</th>@endunless
                        <th>{{ __('Hours') }}</th>
                        <th>{{ __('Rate') }}</th>
                        <th class="sepl">{{ __('Basic') }}</th>
                        <th>{{ __('Overtime') }}</th>
                        @if($showNight)<th>{{ __('Night diff') }}</th>@endif
                        <th>{{ __('Rest day') }}</th>
                        <th>{{ __('Holiday') }}</th>
                        @if($showLeave)<th>{{ __('Paid leave') }}</th>@endif
                        <th class="sepl">{{ __('Gross') }}</th>
                        <th>{{ __('Deductions') }}</th>
                        <th title="{{ __('Added after deductions') }}">{{ __('Bonus') }}</th>
                        <th>{{ __('Net pay') }}</th>
                    </tr>
                </thead>

                @if($isDaily)
                    @php $foot = ['basic' => 0, 'ot' => 0, 'night' => 0, 'rest' => 0, 'hol' => 0, 'leave' => 0, 'gross' => 0, 'min' => 0]; @endphp
                    <tbody>
                    @forelse($days as $day)
                        <tr class="prx-dategrp"><td colspan="{{ $cols }}">{{ \Carbon\Carbon::parse($day['date'])->format('l, M j') }} · {{ count($day['details']) }} {{ count($day['details']) === 1 ? __('shift') : __('shifts') }}</td></tr>
                        @foreach($day['details'] as $d)
                            @php
                                $s      = $slips[$d['employee_id']] ?? null;
                                $isLeave = (bool) ($d['leave'] ?? false);
                                $lv     = (float) ($d['leavePay'] ?? 0);
                                $basic  = round($d['gross'] - ($d['otPay'] ?? 0) - ($d['holidayPay'] ?? 0) - ($d['restDayPay'] ?? 0) - ($d['nightDiffPay'] ?? 0) - $lv, 2);
                                foreach (['basic' => $basic, 'ot' => $d['otPay'] ?? 0, 'night' => $d['nightDiffPay'] ?? 0, 'rest' => $d['restDayPay'] ?? 0,
                                          'hol' => $d['holidayPay'] ?? 0, 'leave' => $lv, 'gross' => $d['gross'], 'min' => $d['minutes'] ?? 0] as $k => $v) { $foot[$k] += $v; }
                                // The whole computation for the row is already
                                // here, so the payslip is built from it rather
                                // than fetched again.
                                $rowSlip = $s ? array_merge($s, ['dailyRate' => (float) $d['dailyRate'], 'rate' => $d['rate'] ?? null]) : null;
                            @endphp
                            <tr class="pr-row" tabindex="0" @if($rowSlip) data-slip="{{ json_encode($rowSlip) }}" @endif>
                                <td class="l emp">
                                    <div class="prx-emp">
                                        <span class="prx-av">@include('partials.worker-icon')</span>
                                        <div>
                                            <b>{{ $d['name'] }}</b>
                                            <small>{{ $s['code'] ?? '' }}@if(($s['position'] ?? '') !== '') · {{ $s['position'] }}@endif
                                                @if(($d['late_minutes'] ?? 0) > 0)
                                                    <span class="pr-late" title="{{ __('Past the grace period for this shift') }}">{{ $d['late_minutes'] }}m {{ __('late') }}</span>
                                                @endif
                                                @if($isLeave)
                                                    <span class="pr-leave {{ ($d['leave_paid'] ?? false) ? '' : 'unpaid' }}"
                                                          title="{{ ($d['leave_paid'] ?? false) ? __('Approved leave, filed as paid — credited at the daily rate') : __('Approved leave, filed unpaid') }}">{{ $d['leave_type'] }}</span>
                                                @endif
                                            </small>
                                        </div>
                                    </div>
                                </td>
                                <td class="l">@if($d['shift'])<span class="prx-shift {{ $shiftClass($d['shift']) }}">{{ $d['shift'] }}</span>@else — @endif</td>
                                <td>{{ $isLeave ? '—' : $dur($d['minutes']) }}@if(($d['ot_minutes'] ?? 0) > 0)<small>{{ $dur($d['ot_minutes']) }} OT</small>@endif</td>
                                <td>{{ ($d['rate'] ?? null) !== null ? $peso($d['rate']) : '—' }}<small>{{ $peso($d['dailyRate']) }}/{{ __('day') }}</small></td>
                                <td class="sepl {{ $basic ? '' : 'z' }}">{{ $basic ? $peso($basic) : '—' }}</td>
                                {!! $money($d['otPay'] ?? 0) !!}
                                @if($showNight){!! $money($d['nightDiffPay'] ?? 0) !!}@endif
                                {!! $money($d['restDayPay'] ?? 0) !!}
                                {!! $money($d['holidayPay'] ?? 0) !!}
                                @if($showLeave){!! $money($lv) !!}@endif
                                <td class="sepl">{{ $peso($d['gross']) }}</td>
                                <td class="{{ $d['totalDeductions'] ? 'ded' : 'z' }}">{{ $d['totalDeductions'] ? '−' . $peso($d['totalDeductions']) : '—' }}</td>
                                {!! $money($d['bonus'] ?? 0) !!}
                                <td class="net">{{ $peso($d['net']) }}</td>
                            </tr>
                        @endforeach
                    @empty
                        <tr class="prx-empty"><td colspan="{{ $cols }}">{{ __('No payroll records for this day.') }}</td></tr>
                    @endforelse
                    </tbody>
                    {{-- The day's earnings add up across its shifts; its
                         deductions do not. A cash advance instalment is taken
                         from the worker's pay for the period, not from a
                         shift, so the rows under-count it — the summary above
                         has the day's deductions and net. --}}
                    @if(count($days))
                        {{-- Above the totals, the room a short day leaves,
                             so they sit on the card's bottom edge
                             (modules/_fill_screen). --}}
                        <tbody data-fill-gap aria-hidden="true"><tr><td colspan="{{ $cols }}"></td></tr></tbody>
                        <tfoot>
                            <tr>
                                <td class="l" colspan="2">{{ __('Day total before deductions & bonus') }}</td>
                                <td>{{ $dur($foot['min']) }}</td>
                                <td></td>
                                <td class="sepl">{{ $peso($foot['basic']) }}</td>
                                <td>{{ $peso($foot['ot']) }}</td>
                                @if($showNight)<td>{{ $peso($foot['night']) }}</td>@endif
                                <td>{{ $peso($foot['rest']) }}</td>
                                <td>{{ $peso($foot['hol']) }}</td>
                                @if($showLeave)<td>{{ $peso($foot['leave']) }}</td>@endif
                                <td class="sepl">{{ $peso($foot['gross']) }}</td>
                                <td></td>
                                <td></td>
                                <td></td>
                            </tr>
                        </tfoot>
                    @endif
                @else
                    <tbody>
                    @forelse($employees as $emp)
                        @php $s = $slips[$emp['employee_id']]; @endphp
                        <tr class="pr-row" tabindex="0" data-slip="{{ json_encode($s) }}">
                            <td class="l emp">
                                <div class="prx-emp">
                                    <span class="prx-av">@include('partials.worker-icon')</span>
                                    <div>
                                        <b>{{ $s['name'] }}</b>
                                        <small>{{ $s['code'] }}@if($s['position'] !== '') · {{ $s['position'] }}@endif
                                            @if($s['late'] > 0)
                                                <span class="pr-late" title="{{ __('Total past the grace period this period') }}">{{ $s['late'] }}m {{ __('late') }}</span>
                                            @endif
                                            @if($s['leaveDays'] > 0)
                                                <span class="pr-leave" title="{{ __('Approved leave in this period') }}">{{ __('Leave') }} · {{ rtrim(rtrim(number_format($s['leaveDays'], 2), '0'), '.') }}d</span>
                                            @endif
                                            @if($s['review'] > 0)
                                                <span class="pr-review" title="{{ __('Waiting for review on Attendance — not paid until it is settled') }}">{{ __('In review') }} · {{ $s['review'] }}d</span>
                                            @endif
                                        </small>
                                    </div>
                                </div>
                            </td>
                            <td class="l">@if($s['shift'])<span class="prx-shift {{ $shiftClass($s['shift']) }}">{{ $s['shift'] }}</span>@else — @endif</td>
                            <td>{{ $s['workdays'] }}</td>
                            <td>{{ $s['duration'] }}@if($s['otDur'] !== '')<small>{{ $s['otDur'] }} OT</small>@endif</td>
                            <td>{{ $s['rate'] !== null ? $peso($s['rate']) : '—' }}<small>{{ $peso($s['dailyRate']) }}/{{ __('day') }}</small></td>
                            <td class="sepl {{ $s['regular'] ? '' : 'z' }}">{{ $s['regular'] ? $peso($s['regular']) : '—' }}</td>
                            {!! $money($s['overtime']) !!}
                            @if($showNight){!! $money($s['night']) !!}@endif
                            {!! $money($s['rest']) !!}
                            {!! $money($s['holiday']) !!}
                            @if($showLeave){!! $money($s['leave']) !!}@endif
                            <td class="sepl">{{ $peso($s['gross']) }}</td>
                            <td class="{{ $s['ded'] ? 'ded' : 'z' }}">{{ $s['ded'] ? '−' . $peso($s['ded']) : '—' }}</td>
                            {!! $money($s['bonus']) !!}
                            <td class="net">{{ $peso($s['net']) }}</td>
                        </tr>
                    @empty
                        <tr class="prx-empty"><td colspan="{{ $cols }}">{{ __('No payroll records for this week.') }}</td></tr>
                    @endforelse
                    </tbody>
                    @if(count($employees))
                        <tbody data-fill-gap aria-hidden="true"><tr><td colspan="{{ $cols }}"></td></tr></tbody>
                        <tfoot>
                            <tr>
                                <td class="l" colspan="2">{{ __('Total') }} · {{ count($employees) }}</td>
                                <td>{{ $summary['workdays'] }}</td>
                                <td>{{ $dur($summary['minutes']) }}</td>
                                <td></td>
                                <td class="sepl">{{ $peso($sumOf('regular')) }}</td>
                                <td>{{ $peso($summary['overtime']) }}</td>
                                @if($showNight)<td>{{ $peso($sumOf('night')) }}</td>@endif
                                <td>{{ $peso($summary['restDayPay'] ?? 0) }}</td>
                                <td>{{ $peso($summary['holidayPay']) }}</td>
                                @if($showLeave)<td>{{ $peso($sumOf('leave')) }}</td>@endif
                                <td class="sepl">{{ $peso($summary['gross']) }}</td>
                                <td class="ded">−{{ $peso($summary['totalDeductions']) }}</td>
                                <td>{{ $peso($summary['bonus']) }}</td>
                                <td>{{ $peso($summary['net']) }}</td>
                            </tr>
                        </tfoot>
                    @endif
                @endif
            </table>
        </div>
        @unless($isDaily)
            @include('partials.payroll-sheet')
        @endunless
    </section>

    {{-- ── The payslip panel ───────────────────────────────────────────────
         One shell, filled from whichever row was clicked; the row carries its
         worker's whole slip, so nothing is fetched. --}}
    <aside class="offcanvas offcanvas-end prx-drawer" tabindex="-1" id="prSlip" aria-labelledby="rcName">
        <div class="prx-dh">
            <span class="prx-av" id="rcAv">@include('partials.worker-icon')</span>
            <div><b id="rcName">&mdash;</b><small id="rcMeta">&mdash;</small></div>
            <button type="button" class="prx-ib" data-bs-dismiss="offcanvas" aria-label="{{ __('Close') }}">{!! $icon['close'] !!}</button>
        </div>
        <div class="prx-db">
            <div class="prx-netbox">
                <div><span>{{ __('Net pay') }} · {{ $short }}</span><b id="rcNet">&mdash;</b></div>
                <small id="rcWorked">&mdash;</small>
            </div>
            @unless($isDaily)
                <div class="prx-dsec"><h4>{{ __('Hours per day') }}</h4><div class="prx-days" id="rcDays"></div></div>
            @endunless
            {{-- What the hours were paid at: without it the earnings are a
                 list of figures with nothing to check them against. --}}
            <div class="rc-basis" id="rcBasis">&mdash;</div>
            <div class="prx-dsec"><h4>{{ __('Earnings') }}</h4><ul class="prx-lines" id="rcEarn"></ul></div>
            <div class="prx-dsec"><h4>{{ __('Deductions') }}</h4><ul class="prx-lines" id="rcDedList"></ul></div>
            <div class="rc-math">
                <div class="rc-math-item"><span>{{ __('Gross') }}</span><b id="rcMGross">&mdash;</b></div>
                <div class="rc-math-item"><span>{{ __('− Deductions') }}</span><b id="rcMDed">&mdash;</b></div>
                <div class="rc-math-item"><span>{{ __('+ Bonus') }}</span><b id="rcMBonus">&mdash;</b></div>
            </div>
        </div>
        <div class="prx-df">
            <button type="button" class="prx-btn" id="rcPreview">{{ __('Preview payslip') }}</button>
            <a href="#" id="rcPrint" class="prx-btn pri" data-print-here>{!! $icon['print'] !!} {{ __('Print / Save as PDF') }}</a>
        </div>
    </aside>

    {{-- ── Preview & download ──────────────────────────────────────────────
         A payslip (one worker, or every worker in the period) prints from the
         payslip page and saves as PDF from there; the register downloads as
         the Excel file, and what is previewed is exactly what it contains.
         Every payslip at once prints the whole period, so it is offered only
         while the list is not narrowed by a search. --}}
    <div class="modal fade prx-modal" id="exportPreviewModal" tabindex="-1" aria-labelledby="pvTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content">
                <div class="prx-mh">
                    <h3 id="pvTitle">{{ __('Preview & download') }}</h3>
                    <small>{{ ucfirst($period['mode']) }} · {{ $period['label'] }} · {{ count($employees) }} {{ count($employees) === 1 ? __('employee') : __('employees') }}</small>
                    <span class="sp"></span>
                    <button type="button" class="prx-ib" data-bs-dismiss="modal" aria-label="{{ __('Close') }}">{!! $icon['close'] !!}</button>
                </div>
                <div class="modal-body prx-mb">
                    <div class="prx-opts" role="group" aria-label="{{ __('What to download') }}">
                        <button type="button" class="prx-opt" data-pv="single"><b>{{ __('Single payslip') }}</b><small>{{ __('One employee · print or save as PDF') }}</small></button>
                        @if($search === '')
                            <button type="button" class="prx-opt" data-pv="all"><b>{{ __('All payslips') }}</b><small>{{ __('Every employee this') }} {{ $unit }} · {{ count($employees) }} {{ count($employees) === 1 ? __('page') : __('pages') }}</small></button>
                        @endif
                        <button type="button" class="prx-opt" data-pv="register"><b>{{ __('Payroll register') }}</b><small>{{ __('Summary table · Excel') }}</small></button>
                    </div>

                    <div data-pane="single" hidden>
                        {{-- Searchable by name or ID (RSC 2026-10-18: "Searching for
                             employees, avoid dropdown list"). --}}
                        <div class="prx-pv-pick">
                            <select id="pvEmp" class="form-select" aria-label="{{ __('Employee') }}" data-searchable data-search-placeholder="{{ __('Search name or ID') }}"></select>
                        </div>
                        <div id="pvSingle"></div>
                    </div>
                    <div data-pane="all" id="pvAll" hidden></div>
                    <div data-pane="register" hidden>
                        <div class="prx-slip reg">
                            <header>
                                <div><b>{{ __('PAYROLL REGISTER') }}</b><small>{{ ucfirst($period['mode']) }} · {{ $period['label'] }}</small></div>
                                <div style="text-align:right"><small>{{ $company?->company_name ?? 'JEYANCO CONSTRUCTION' }}</small></div>
                            </header>
                            <table>
                                <thead>
                                    <tr>
                                        <th class="l">{{ __('ID') }}</th><th class="l">{{ __('Name') }}</th><th class="l">{{ __('Position') }}</th>
                                        <th>{{ __('Workdays') }}</th><th>{{ __('Hours') }}</th>
                                        <th>{{ __('Gross') }}</th><th>{{ __('Overtime') }}</th>
                                        <th>{{ __('Holiday') }}</th><th>{{ __('Rest Day') }}</th>
                                        <th>{{ __('Bonus') }}</th><th>{{ __('Deductions') }}</th>
                                        <th>{{ __('Net Pay') }}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse($employees as $e)
                                        @php $t = $e['totals']; @endphp
                                        <tr>
                                            <td class="l">#{{ str_pad($e['employee_id'], 4, '0', STR_PAD_LEFT) }}</td>
                                            <td class="l" style="font-weight:600">{{ $e['name'] }}</td>
                                            <td class="l">{{ $e['position'] }}</td>
                                            <td>{{ $t['workdays'] }}</td>
                                            <td>{{ number_format($t['hours'], 2) }}</td>
                                            <td>₱{{ number_format($t['gross'], 2) }}</td>
                                            <td>₱{{ number_format($t['overtime'], 2) }}</td>
                                            <td>₱{{ number_format($t['holidayPay'], 2) }}</td>
                                            <td>₱{{ number_format($t['restDayPay'] ?? 0, 2) }}</td>
                                            <td>₱{{ number_format($t['bonus'], 2) }}</td>
                                            <td style="color:#b91c1c">₱{{ number_format($t['totalDeductions'], 2) }}</td>
                                            <td style="font-weight:700">₱{{ number_format($t['net'], 2) }}</td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="12" class="l" style="text-align:center;padding:24px;color:#56657d">{{ __('No payroll data for this period.') }}</td></tr>
                                    @endforelse
                                </tbody>
                                @if(count($employees))
                                    <tfoot>
                                        <tr>
                                            <td class="l" colspan="3">{{ __('TOTAL') }}</td>
                                            <td>{{ $summary['workdays'] }}</td>
                                            <td>{{ number_format($summary['hours'], 2) }}</td>
                                            <td>₱{{ number_format($summary['gross'], 2) }}</td>
                                            <td>₱{{ number_format($summary['overtime'], 2) }}</td>
                                            <td>₱{{ number_format($summary['holidayPay'], 2) }}</td>
                                            <td>₱{{ number_format($summary['restDayPay'], 2) }}</td>
                                            <td>₱{{ number_format($summary['bonus'], 2) }}</td>
                                            <td>₱{{ number_format($summary['totalDeductions'], 2) }}</td>
                                            <td>₱{{ number_format($summary['net'], 2) }}</td>
                                        </tr>
                                    </tfoot>
                                @endif
                            </table>
                        </div>
                    </div>
                </div>
                <div class="prx-mf">
                    <span class="note" id="pvNote"></span>
                    <button type="button" class="prx-btn" data-bs-dismiss="modal">{{ __('Close') }}</button>
                    <a href="#" class="prx-btn pri" id="pvGo">{{ __('Download') }}</a>
                </div>
            </div>
        </div>
    </div>

</div>{{-- /prx --}}

@include('modules._fill_screen')
@include('partials.select-search')
@endsection

@push('scripts')
@php
    // Last resort only. Each row carries the hourly rate payroll priced it
    // at, which is the honest figure: how many hours a day's rate buys is a
    // property of the shift, and two crews need not agree on it. This
    // office-wide sum is what remains for a row from before that was true.
    $sysDay    = \App\Models\SystemSetting::current();
    $paidHours = max(1, (float) $sysDay->standard_hours_per_day - (int) $sysDay->unpaid_break_minutes / 60);

    // Built here: Blade's @json splits its argument on commas, so an array
    // written inside it does not survive.
    $jsPeriod = ['label' => $period['label'], 'short' => $short, 'daily' => $isDaily];
    $jsCompany = [
        'name'    => $company?->company_name ?? 'JEYANCO CONSTRUCTION',
        'tagline' => $company?->company_tagline ?? 'Payroll Dept. · Panganiban, PH',
        'logo'    => $company?->logoUrl() ?? asset('images/JeyancoLogo.png'),
    ];
    $jsPrint = route('payslip.batch', array_filter(['from' => $period['from'], 'to' => $period['to'], 'site' => $siteId]));
    $jsExcel = route('payroll-records.export.excel', request()->query());
@endphp
<script>
(function () {
    const root = document.querySelector('.prx');
    if (!root) return;

    const RATES      = @json($rates);
    const PAID_HOURS = {{ $paidHours }};
    const PERIOD     = @json($jsPeriod);
    const CO         = @json($jsCompany);
    const PRINT_URL  = @json($jsPrint);
    const EXCEL_URL  = @json($jsExcel);

    const fmt   = new Intl.NumberFormat('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const money = n => '₱' + fmt.format(Number(n) || 0);
    const num   = n => Number(n) || 0;
    const esc   = t => String(t ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const $     = id => document.getElementById(id);
    const set   = (id, text) => { const el = $(id); if (el) el.textContent = text; };

    // ── Period bar ──────────────────────────────────────────────────────
    const form = $('prFilter');
    form.querySelectorAll('[data-mode]').forEach(b => b.addEventListener('click', () => {
        $('mode').value = b.dataset.mode;
        form.submit();
    }));
    // The label opens the browser's own week or date picker; one without a
    // picker shows the field instead, to type into.
    const pick = $('prPick');
    $('prWhen').addEventListener('click', () => {
        try { pick.showPicker(); }
        catch (e) { pick.classList.add('is-shown'); pick.focus(); }
    });
    pick.addEventListener('change', () => { if (pick.value) form.submit(); });
    // A site shows at once; "All sites" is every site as a whole.
    $('prSite')?.addEventListener('change', () => form.submit());

    // ── What each line of a slip is, and what produced it ───────────────
    // Each line names its own multiplier or rate, because "why is this 250"
    // is the question a column of totals cannot answer.
    function earnings(s) {
        return [
            ['Regular pay (' + s.workdays + 'd)', s.regular, true],
            ['Overtime (×' + num(RATES.ot_multiplier).toFixed(2) + ')' + (s.otDur ? ' · ' + s.otDur : ''), s.overtime],
            ['Night differential (×' + num(RATES.night_diff_multiplier).toFixed(2) + ')', s.night],
            ['Holiday pay (×' + num(RATES.regular_holiday_multiplier).toFixed(2) + ')', s.holiday],
            ['Rest day pay (×' + num(RATES.rest_day_multiplier).toFixed(2) + ')', s.rest],
            // Approved leave that was filed as paid, credited at the day rate.
            [num(s.leaveDays) > 0 ? 'Paid leave (' + (Math.round(num(s.leaveDays) * 100) / 100) + 'd)' : 'Paid leave', s.leave],
        ].filter(l => l[2] || num(l[1]) !== 0);
    }
    function deductions(s) {
        return [
            ['SSS (' + num(RATES.sss_rate).toFixed(2) + '%)', s.sss],
            ['PhilHealth (' + num(RATES.philhealth_rate).toFixed(2) + '%)', s.phil],
            ['Pag-IBIG (' + num(RATES.pagibig_rate).toFixed(2) + '%)', s.pag],
            [RATES.withholding_tax ? 'Withholding tax (BIR)' : 'Withholding tax (off)', s.tax],
            // A cash advance instalment this period's pay could not cover is
            // not taken; the line says so, so a smaller vale does not look like
            // a forgotten deduction.
            ['Vale / cash advance'
                + (num(s.advance) > 0 ? ' (' + money(s.advance) + ' instalment)' : '')
                + (num(s.deferred) > 0 ? ' — ' + money(s.deferred) + ' deferred, pay too low' : ''), s.vale, num(s.deferred) > 0],
            ['Other adjustments', s.other],
        ].filter(l => l[2] || num(l[1]) !== 0);
    }
    function hourly(s) {
        // Tests for a missing figure, not a falsy one: zero is a real answer.
        return (s.rate === undefined || s.rate === null) ? num(s.dailyRate) / PAID_HOURS : num(s.rate);
    }
    function meta(s) {
        return s.code + (s.position ? ' · ' + s.position : '') + (s.shift ? ' · ' + s.shift + ' shift' : '');
    }

    // ── The payslip panel ───────────────────────────────────────────────
    const drawerEl = $('prSlip');
    let current = null;

    function openSlip(row) {
        let s;
        try { s = JSON.parse(row.dataset.slip); } catch (e) { return; }
        current = s;

        const av = $('rcAv');
        // The worker icon is already in the panel; one colour for everyone.
        set('rcName', s.name);
        set('rcMeta', meta(s));
        set('rcNet', money(s.net));
        set('rcWorked', s.duration + ' over ' + s.workdays + ' day' + (s.workdays === 1 ? '' : 's')
                      + (s.late > 0 ? ' · ' + s.late + 'm late' : ''));

        const days = $('rcDays');
        if (days) {
            days.innerHTML = (s.days || []).map(d => {
                const cls  = d.leave ? 'lv' : (d.review ? 'rv' : (d.dur ? 'w' : ''));
                const main = d.leave ? 'Leave' : (d.review ? 'Review' : (d.dur || '–'));
                const note = d.leave ? '<em>' + esc(d.leave) + '</em>'
                           : (d.review ? '<em>Not paid yet</em>' : (d.ot ? '<em>+' + esc(d.ot) + ' OT</em>' : ''));
                return '<div class="' + cls + '">' + esc(d.label) + '<b>' + esc(main) + '</b>' + note + '</div>';
            }).join('');
        }

        set('rcBasis', money(s.dailyRate) + '/day · ' + money(hourly(s)) + '/hr · '
                     + s.workdays + ' day' + (s.workdays === 1 ? '' : 's') + ' worked'
                     + (s.late > 0 ? ' · ' + s.late + 'm late' : ''));

        const li = (k, v, neg) => '<li><span>' + esc(k) + '</span><b>' + (neg ? '−' : '') + money(v) + '</b></li>';
        $('rcEarn').innerHTML = earnings(s).map(l => li(l[0], l[1])).join('')
            + '<li class="tot"><span>Gross pay</span><b>' + money(s.gross) + '</b></li>';
        $('rcDedList').innerHTML = (deductions(s).map(l => li(l[0], l[1], true)).join('') || '<li><span>None this period</span><b>' + money(0) + '</b></li>')
            + '<li class="tot"><span>Total deductions</span><b>−' + money(s.ded) + '</b></li>';

        set('rcMGross', money(s.gross));
        set('rcMDed',   money(s.ded));
        set('rcMBonus', money(s.bonus));

        $('rcPrint').href = PRINT_URL + '&employee=' + encodeURIComponent(s.id);
        bootstrap.Offcanvas.getOrCreateInstance(drawerEl).show();
    }

    // Delegated, so rows the live feed has replaced still open.
    const list = $('prBreakdown');
    list.addEventListener('click', e => {
        const row = e.target.closest('tr.pr-row[data-slip]');
        if (row) openSlip(row);
    });
    list.addEventListener('keydown', e => {
        if ((e.key === 'Enter' || e.key === ' ') && e.target.matches('tr.pr-row[data-slip]')) {
            e.preventDefault();
            openSlip(e.target);
        }
    });

    // ── Preview & download ──────────────────────────────────────────────
    const modalEl = $('exportPreviewModal');
    let pane = 'single', chosen = null;

    /** Every worker's slip on the page, once each, in the order listed. */
    function slips() {
        const seen = new Map();
        list.querySelectorAll('tr.pr-row[data-slip]').forEach(r => {
            try {
                const s = JSON.parse(r.dataset.slip);
                if (!seen.has(String(s.id))) seen.set(String(s.id), s);
            } catch (e) {}
        });
        return [...seen.values()];
    }

    function paper(s) {
        const row = (k, v, neg) => '<div class="r"><span>' + esc(k) + '</span><span>' + (neg ? '−' : '') + money(v) + '</span></div>';
        return '<article class="prx-slip">'
            + '<header><div class="co"><img src="' + esc(CO.logo) + '" alt=""><div><b>' + esc(CO.name) + '</b><small>' + esc(CO.tagline) + '</small></div></div>'
            + '<div style="text-align:right"><b style="font-size:13px;letter-spacing:.2em">PAYSLIP</b><small>' + esc(PERIOD.label) + '</small></div></header>'
            + '<div class="who">'
            + '<div><span>Employee:</span> <b>' + esc(s.name) + '</b></div><div><span>ID:</span> ' + esc(s.code) + '</div>'
            + '<div><span>Position:</span> ' + esc(s.position || '—') + '</div><div><span>Shift:</span> ' + esc(s.shift || '—') + '</div>'
            + '<div><span>Rate:</span> ' + money(hourly(s)) + '/hr · ' + money(s.dailyRate) + '/day</div>'
            + '<div><span>Days / hours:</span> ' + s.workdays + ' · ' + esc(s.duration) + '</div></div>'
            + '<div class="two"><div><h5>Earnings</h5>' + earnings(s).map(l => row(l[0], l[1])).join('')
            + '<div class="r t"><span>Gross</span><span>' + money(s.gross) + '</span></div></div>'
            + '<div><h5>Deductions</h5>' + (deductions(s).map(l => row(l[0], l[1], true)).join('') || '<div class="r none"><span>None this period</span><span>—</span></div>')
            + '<div class="r t"><span>Total</span><span>−' + money(s.ded) + '</span></div></div></div>'
            + (num(s.bonus) > 0 ? '<div class="bonus"><span>+ Bonus (added after deductions)</span><span>' + money(s.bonus) + '</span></div>' : '')
            + '<div class="netline"><span>NET PAY</span><span>' + money(s.net) + '</span></div>'
            + '<div class="sign"><div>Prepared by</div><div>Received by</div></div>'
            + '</article>';
    }

    function frame(url) {
        const src = url + (url.includes('?') ? '&' : '?') + 'print=0&embed=1';
        return '<iframe class="prx-pv-frame" src="' + esc(src) + '" title="Payslip preview"></iframe>';
    }

    function renderPv() {
        const all = slips();
        if (!all.some(s => String(s.id) === chosen)) chosen = all[0] ? String(all[0].id) : null;
        if (pane === 'all' && !modalEl.querySelector('[data-pv="all"]')) pane = 'single';

        modalEl.querySelectorAll('[data-pv]').forEach(b => {
            b.classList.toggle('on', b.dataset.pv === pane);
            b.setAttribute('aria-pressed', b.dataset.pv === pane ? 'true' : 'false');
        });
        modalEl.querySelectorAll('[data-pane]').forEach(p => { p.hidden = p.dataset.pane !== pane; });
        modalEl.classList.toggle('is-wide', pane === 'register');

        const empty = '<div class="prx-pv-empty">No payroll records for this period.</div>';
        const go = $('pvGo');
        let off = false;

        if (pane === 'single') {
            const sel = $('pvEmp');
            sel.innerHTML = all.map(s => '<option value="' + esc(s.id) + '"' + (String(s.id) === chosen ? ' selected' : '') + '>' + esc(s.name) + '</option>').join('');
            if (window.JeyancoSelectSearch) JeyancoSelectSearch.refresh(sel);
            sel.closest('.prx-pv-pick').hidden = !all.length;
            const s = all.find(x => String(x.id) === chosen);
            // The payslip page itself, in a frame: the preview is the printout.
            $('pvSingle').innerHTML = s ? frame(PRINT_URL + '&employee=' + encodeURIComponent(s.id)) : empty;
            go.href = s ? PRINT_URL + '&employee=' + encodeURIComponent(s.id) : '#';
            go.textContent = 'Print / Save as PDF';
            set('pvNote', 'Opens the payslip to print, or to save as PDF.');
            off = !s;
        } else if (pane === 'all') {
            $('pvAll').innerHTML = all.length ? frame(PRINT_URL) : empty;
            go.href = PRINT_URL;
            go.textContent = 'Print / Save as PDF';
            set('pvNote', 'Every payslip in the period, one page each.');
            off = !all.length;
        } else {
            go.href = EXCEL_URL;
            go.textContent = 'Download Excel';
            set('pvNote', 'This is exactly what the Excel file will contain.');
        }
        go.setAttribute('aria-disabled', off ? 'true' : 'false');
        // The Excel file downloads in place; a payslip prints from this page.
        go.toggleAttribute('data-print-here', pane !== 'register');
    }

    // ── Print without leaving the page ──────────────────────────────────
    // The payslip page is loaded out of sight and its print dialog opened
    // here — no new tab. Ctrl/middle-click still opens it in a tab.
    let printFrame = null;
    function printHere(url, btn) {
        if (!url || url === '#') return;
        if (printFrame) printFrame.remove();
        printFrame = document.createElement('iframe');
        printFrame.setAttribute('aria-hidden', 'true');
        printFrame.style.cssText = 'position:fixed;right:0;bottom:0;width:0;height:0;border:0;visibility:hidden';
        const label = btn.innerHTML;
        btn.setAttribute('aria-busy', 'true');
        btn.style.pointerEvents = 'none';
        btn.style.opacity = '.7';
        const done = () => { btn.innerHTML = label; btn.removeAttribute('aria-busy'); btn.style.pointerEvents = ''; btn.style.opacity = ''; };
        btn.textContent = 'Preparing…';
        printFrame.addEventListener('load', () => {
            done();
            try {
                printFrame.contentWindow.focus();
                printFrame.contentWindow.print();
            } catch (e) {
                window.open(url, '_blank', 'noopener');      // the browser refused: fall back to a tab
            }
        }, { once: true });
        // print=0: the page must not open a second dialog of its own.
        printFrame.src = url + (url.includes('?') ? '&' : '?') + 'print=0';
        document.body.appendChild(printFrame);
    }
    document.addEventListener('click', e => {
        const a = e.target.closest('a[data-print-here]');
        if (!a || e.ctrlKey || e.metaKey || e.shiftKey || e.button !== 0) return;
        if (a.getAttribute('aria-disabled') === 'true') return;
        e.preventDefault();
        printHere(a.getAttribute('href'), a);
    });

    function openPv(kind, id) {
        pane = kind;
        if (id !== undefined && id !== null) chosen = String(id);
        renderPv();
        const show = () => bootstrap.Modal.getOrCreateInstance(modalEl).show();
        // One layer at a time: the panel closes before the preview opens.
        if (drawerEl.classList.contains('show')) {
            drawerEl.addEventListener('hidden.bs.offcanvas', show, { once: true });
            bootstrap.Offcanvas.getOrCreateInstance(drawerEl).hide();
        } else {
            show();
        }
    }

    root.addEventListener('click', e => {
        const b = e.target.closest('[data-prx-preview]');
        if (b) openPv(b.dataset.prxPreview);
    });
    $('rcPreview').addEventListener('click', () => { if (current) openPv('single', current.id); });
    modalEl.addEventListener('click', e => {
        const b = e.target.closest('[data-pv]');
        if (b) { pane = b.dataset.pv; renderPv(); }
    });
    $('pvEmp').addEventListener('change', e => { chosen = e.target.value; renderPv(); });
})();

// ── Sheet view (partials/payroll-sheet) ────────────────────────────────────
// Table or Sheet, remembered per browser. In the sheet: pick a cell to see its
// formula; shift-click down a column to sum a range; arrow keys move; the
// Administrator double-clicks Bonus (pay period running now) to add a bonus.
(function () {
    const list  = document.getElementById('prBreakdown');
    const sheet = document.getElementById('prSheet');
    if (!list || !sheet) return;
    const $ = id => document.getElementById(id);
    const peso = v => (v < 0 ? '−' : '') + '₱' + Math.abs(v).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

    function show(view) {
        const isSheet = view === 'sheet';
        list.dataset.view = isSheet ? 'sheet' : 'table';
        sheet.hidden = !isSheet;
        list.querySelectorAll('[data-prx-view]').forEach(b => {
            const on = b.dataset.prxView === view;
            b.classList.toggle('on', on); b.setAttribute('aria-pressed', on ? 'true' : 'false');
        });
        try { localStorage.setItem('prx_view', isSheet ? 'sheet' : 'table'); } catch (e) { /* private mode */ }
        window.dispatchEvent(new Event('resize'));   // _fill_screen re-measures
    }
    list.addEventListener('click', e => { const b = e.target.closest('[data-prx-view]'); if (b) show(b.dataset.prxView); });
    let saved = null;
    try { saved = localStorage.getItem('prx_view'); } catch (e) { /* private mode */ }
    if (saved === 'sheet') show('sheet');
    // A live update patches this card from the server's markup (which has the
    // sheet hidden): put the chosen view, and the picked cell, back.
    list.addEventListener('live:updated', () => {
        let v = 'table';
        try { v = localStorage.getItem('prx_view') || 'table'; } catch (e) { /* private mode */ }
        show(v);
        if (cur && cur.isConnected) pick(cur, false);
    });

    const grid = sheet.querySelector('.psh-grid');
    let cur = null, anchor = null;

    function mark(cells) {
        grid.querySelectorAll('td.sel, td.rng').forEach(td => td.classList.remove('sel', 'rng'));
        grid.querySelectorAll('thead th.on, .psh-rn.on').forEach(th => th.classList.remove('on'));
        cells.forEach(td => td.classList.add('rng'));
        if (cur) {
            cur.classList.remove('rng'); cur.classList.add('sel');
            grid.querySelector(`thead th[data-c="${cur.dataset.c}"]`)?.classList.add('on');
            cur.closest('tr').querySelector('.psh-rn')?.classList.add('on');
        }
        const nums = cells.filter(td => td.dataset.v !== undefined).map(td => parseFloat(td.dataset.v) || 0);
        const money = cells.some(td => /₱/.test(td.textContent));
        const fmt = v => money ? peso(v) : (Math.round(v * 100) / 100).toString();
        const sum = nums.reduce((a, b) => a + b, 0);
        $('pshSel').textContent = cells.length > 1 ? `${cells[0].dataset.c}${cells[0].dataset.r}:${cells[cells.length - 1].dataset.c}${cells[cells.length - 1].dataset.r}` : (cur ? cur.dataset.c + cur.dataset.r : '—');
        $('pshSum').textContent = nums.length ? fmt(sum) : '—';
        $('pshCount').textContent = String(cells.length);
        $('pshAvg').textContent = nums.length ? fmt(sum / nums.length) : '—';
    }

    function pick(td, extend) {
        if (!td || !td.dataset.c) return;
        if (extend && anchor && anchor.dataset.c === td.dataset.c) {
            const a = +anchor.dataset.r, b = +td.dataset.r, lo = Math.min(a, b), hi = Math.max(a, b);
            cur = td;
            mark([...grid.querySelectorAll(`td[data-c="${td.dataset.c}"]`)].filter(x => +x.dataset.r >= lo && +x.dataset.r <= hi));
        } else {
            cur = anchor = td;
            mark([td]);
        }
        $('pshName').textContent = td.dataset.c + td.dataset.r;
        const f = td.dataset.f || '';
        $('pshF').textContent = td.classList.contains('edit') ? f + ' · ' + sheet.dataset.bonusWhy : f;
        $('pshV').textContent = td.dataset.v !== undefined && /₱/.test(td.textContent) ? '= ' + peso(parseFloat(td.dataset.v) || 0) : '';
        td.focus({ preventScroll: true });
        td.scrollIntoView({ block: 'nearest', inline: 'nearest' });
    }

    grid.addEventListener('click', e => pick(e.target.closest('td'), e.shiftKey));
    grid.addEventListener('keydown', e => {
        if (!cur) return;
        const step = { ArrowUp: [0, -1], ArrowDown: [0, 1], ArrowLeft: [-1, 0], ArrowRight: [1, 0] }[e.key];
        if (e.key === 'Enter' && cur.classList.contains('can')) { e.preventDefault(); openBonus(cur); return; }
        if (!step) return;
        e.preventDefault();
        const c = String.fromCharCode(cur.dataset.c.charCodeAt(0) + step[0]), r = +cur.dataset.r + step[1];
        pick(grid.querySelector(`td[data-c="${c}"][data-r="${r}"]`) || cur, e.shiftKey && step[0] === 0);
    });

    // ── Add a bonus (Administrator, this pay period) ──
    const pop = $('pshPop');
    function openBonus(td) {
        if (sheet.dataset.canBonus !== '1') return;
        const tr = td.closest('tr[data-emp]');
        if (!tr) return;
        pop.action = sheet.dataset.bonusUrl.replace('__ID__', tr.dataset.emp);
        $('pshPopWho').textContent = 'Add a bonus · ' + (tr.querySelector('td[data-c="A"]')?.firstChild?.textContent || '').trim();
        pop.reset();
        pop.hidden = false;
        const r = td.getBoundingClientRect();
        pop.style.top = Math.min(window.innerHeight - pop.offsetHeight - 12, r.bottom + 6) + 'px';
        pop.style.left = Math.max(12, Math.min(window.innerWidth - pop.offsetWidth - 12, r.right - pop.offsetWidth)) + 'px';
        pop.querySelector('input[name="amount"]').focus();
    }
    grid.addEventListener('dblclick', e => { const td = e.target.closest('td.edit.can'); if (td) openBonus(td); });
    pop.querySelector('[data-psh-cancel]').addEventListener('click', () => { pop.hidden = true; cur?.focus(); });
    document.addEventListener('keydown', e => { if (e.key === 'Escape' && !pop.hidden) { pop.hidden = true; cur?.focus(); } });
})();
</script>
@endpush
