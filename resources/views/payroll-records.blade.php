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

/* The summary folds away under the period bar so the sheet gets the room;
   the button keeps the net total in view while it is shut. */
.prx-top { display: none; flex-direction: column; gap: 10px; }
.prx-top.open { display: flex; animation: prxDrop .18s ease-out; }
@keyframes prxDrop { from { opacity: 0; transform: translateY(-6px); } to { opacity: 1; transform: none; } }
.prx-fold {
    display: inline-flex; align-items: center; gap: 8px; height: 32px; padding: 0 10px 0 12px; border-radius: 9px;
    border: 1px solid var(--border-md); background: var(--surface); color: var(--text-secondary);
    font-size: 12.5px; font-weight: 600; cursor: pointer; white-space: nowrap;
}
.prx-fold:hover { border-color: var(--brand); color: var(--text-primary); }
.prx-fold .n { color: var(--brand); font-weight: 800; font-variant-numeric: tabular-nums; }
.prx-fold svg { width: 15px; height: 15px; transition: transform .18s; }
.prx-fold[aria-expanded="true"] { border-color: var(--brand); background: var(--brand-subtle); color: var(--brand); }
.prx-fold[aria-expanded="true"] svg { transform: rotate(180deg); }
@media print { .prx-fold { display: none !important; } }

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
/* Column A: the worker, their notes (late, leave, in review) and the payslip. */
.psh-who { display: flex; align-items: center; gap: 8px; min-width: 0; }
/* The ribbon, the sheet tabs, the filters (2026-12-15: "like Excel"). */
.psh { --xl: #107c41; --xl-soft: color-mix(in srgb, #107c41 12%, var(--surface)); }
.psh-rb { display: flex; align-items: stretch; gap: 0; padding: 6px 8px; border-bottom: 1px solid var(--border); background: var(--surface); flex-wrap: wrap; }
.psh-rg { display: flex; flex-direction: column; align-items: center; justify-content: space-between; padding: 0 10px; border-right: 1px solid var(--border); }
.psh-rg small { font-size: 10px; color: var(--text-muted); margin-top: 2px; }
.psh-rbs { display: flex; gap: 3px; align-items: center; }
.psh-rbs button { display: flex; flex-direction: column; align-items: center; gap: 1px; min-width: 52px; padding: 3px 6px; border: 0; border-radius: 6px; background: none; color: var(--text-primary); cursor: pointer; }
.psh-rbs button b { font-size: 14px; line-height: 1.2; }
.psh-rbs button i { font-style: normal; font-size: 10.5px; color: var(--text-secondary); white-space: nowrap; }
.psh-rbs button:hover { background: var(--bg-subtle); }
.psh-rbs button.on { background: var(--xl-soft); color: var(--xl); }
.psh-rbs button.xl { background: var(--xl); color: #fff; } .psh-rbs button.xl i { color: #e6f4ea; }
.psh-find { display: flex; align-items: center; gap: 6px; height: 32px; border: 1px solid var(--border-md); border-radius: 8px; padding: 0 8px; margin: 0; }
.psh-find input { border: 0; outline: none; background: transparent; color: var(--text-primary); width: 150px; font: inherit; font-size: 12.5px; }
.psh-auto { margin-left: auto; align-self: center; font-size: 11.5px; color: var(--xl); font-weight: 600; padding: 0 8px; }
.psh-head td { position: sticky; padding-right: 22px !important; }
.psh-fa { position: absolute; right: 4px; top: 50%; transform: translateY(-50%); width: 16px; height: 16px; padding: 0; border: 1px solid var(--border-md); border-radius: 3px; background: var(--surface); color: var(--text-secondary); font-size: 9px; line-height: 1; cursor: pointer; }
.psh-fa.on { background: var(--xl); border-color: var(--xl); color: #fff; }
.psh-tabs { display: flex; align-items: stretch; height: 30px; border-top: 1px solid var(--border); background: var(--bg-subtle); font-size: 12.5px; }
.psh-tabs button { border: 0; border-right: 1px solid var(--border); background: none; padding: 0 16px; color: var(--text-secondary); cursor: pointer; font: inherit; }
.psh-tabs button.on { background: var(--surface); color: var(--xl); font-weight: 800; box-shadow: inset 0 2px 0 var(--xl); }
.psh-tabs .sp { flex: 1; }
.psh-tabnote { align-self: center; padding: 0 12px; font-size: 11.5px; color: var(--xl); font-weight: 600; }
.psh-pane[hidden] { display: none !important; }
.psh-dtr td.hrs.on { background: color-mix(in srgb, #107c41 8%, var(--surface)); font-weight: 700; text-align: center; }
.psh-dtr td.hrs { text-align: center; }
.psh-grid td.hit { background: #fde68a !important; }
.psh-grid tr.psh-off { display: none; }
.psh.nogrid .psh-grid th, .psh.nogrid .psh-grid td { border-color: transparent; }
.psh-grid td code.psh-fml { font-family: ui-monospace, Consolas, monospace; font-size: 11px; color: #1d4ed8; }
.psh-dd { position: fixed; z-index: 1085; width: 240px; padding: 8px; border-radius: 10px; background: var(--surface); border: 1px solid var(--border-md); box-shadow: var(--shadow-lg, 0 12px 32px rgba(0,0,0,.18)); font-size: 12.5px; }
.psh-dd[hidden] { display: none; }
.psh-dd b { display: block; padding: 4px 6px; }
.psh-dd button.it { display: block; width: 100%; text-align: left; border: 0; background: none; padding: 6px; border-radius: 6px; color: var(--text-primary); cursor: pointer; font: inherit; }
.psh-dd button.it:hover { background: var(--bg-subtle); }
.psh-dd hr { border: 0; border-top: 1px solid var(--border); margin: 6px 0; }
.psh-dd .vals { max-height: 200px; overflow: auto; }
.psh-dd label { display: flex; gap: 8px; align-items: center; padding: 4px 6px; margin: 0; cursor: pointer; }
.psh-dd .ft { display: flex; justify-content: flex-end; gap: 6px; margin-top: 6px; }
@media print { .sidebar, .topbar, .prx-period, .prx-sum, .prx-held, .psh-rb, .psh-tabs, .psh-status, .page-head-actions { display: none !important; } .psh-wrap { overflow: visible !important; max-height: none !important; } }
.psh-who .nm { min-width: 0; }
.psh-who .nm b { font-weight: 600; }
.psh-who .nm small { color: var(--text-muted); font-size: 11px; margin-left: 4px; }
.psh-who .bd { display: flex; gap: 4px; margin-top: 2px; flex-wrap: wrap; }
.psh-who .bd span { margin-left: 0 !important; }
.psh-slip { margin-left: auto; width: 24px; height: 24px; border-radius: 6px; border: 1px solid var(--border-md); background: var(--surface); color: var(--text-secondary);
            display: grid; place-items: center; cursor: pointer; flex: none; padding: 0; }
.psh-slip:hover { color: var(--brand); border-color: var(--brand); }
.psh-slip svg { width: 13px; height: 13px; }
.psh-grid td[data-c="A"] { min-width: 250px; }
.psh-grid td small.d { display: block; font-size: 10px; color: var(--text-muted); }
.psh { display: flex; flex-direction: column; min-height: 0; }
.psh[hidden] { display: none; }
.psh-fbar { display: flex; align-items: stretch; border-bottom: 1px solid var(--border); background: var(--bg-subtle); font-size: 12.5px; min-height: 34px; }
.psh-name { width: 64px; flex: none; display: grid; place-items: center; font-weight: 800; color: var(--text-primary); border-right: 1px solid var(--border); font-variant-numeric: tabular-nums; }
.psh-fx { width: 34px; flex: none; display: grid; place-items: center; font-style: italic; font-weight: 800; color: var(--xl); border-right: 1px solid var(--border); font-family: Georgia, serif; }
.psh-f { flex: 1; min-width: 0; padding: 0 12px; display: flex; align-items: center; font-family: ui-monospace, Consolas, monospace; font-size: 12px; color: var(--text-primary); overflow: hidden; white-space: nowrap; text-overflow: ellipsis; }
.psh-val { flex: none; padding: 0 12px; display: flex; align-items: center; font-weight: 800; color: var(--brand); font-variant-numeric: tabular-nums; }
.psh-wrap { overflow: auto; flex: 1; min-height: 0; }
.psh-grid { border-collapse: separate; border-spacing: 0; width: 100%; min-width: 1060px; font-size: 12.5px; }
.psh-grid th, .psh-grid td { border-right: 1px solid var(--border); border-bottom: 1px solid var(--border); padding: 5px 9px; white-space: nowrap; height: 32px; }
.psh-grid thead th { position: sticky; top: 0; z-index: 3; background: var(--bg-subtle); color: var(--text-muted); font-size: 11px; font-weight: 600; text-align: center; height: 24px; padding: 2px 6px; }
.psh-grid thead th.on { background: var(--xl-soft); color: var(--xl); box-shadow: inset 0 -2px 0 var(--xl); }
.psh-corner { width: 40px; left: 0; z-index: 4 !important; }
.psh-rn { position: sticky; left: 0; z-index: 2; width: 40px; min-width: 40px; background: var(--bg-subtle); color: var(--text-muted); font-size: 11px; font-weight: 600; text-align: center; }
.psh-rn.on { background: var(--xl-soft); color: var(--xl); }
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
.psh-grid td.sel { box-shadow: inset 0 0 0 2px var(--xl); background: var(--xl-soft); }
.psh-grid td.rng { background: var(--xl-soft); }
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

        {{-- Folds the summary away so the sheet gets the whole screen. --}}
        <button type="button" class="prx-fold" id="prFold" aria-controls="prTop" aria-expanded="false">
            <span class="t">{{ __('Summary') }}</span>
            <b class="n">{{ $peso($summary['net']) }}</b>
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg>
        </button>
    </form>

    {{-- The summary and the notes under it, folded away unless opened. --}}
    <div class="prx-top" id="prTop">
    <script>
        // Set before the page paints, so it never flashes open then shut.
        try { if (localStorage.getItem('prx.summary') === 'open') document.getElementById('prTop').classList.add('open'); } catch (e) {}
    </script>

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

    </div>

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
            <span class="prx-note" data-prx-tblnote>{{ __('Double-click a name, or its payslip icon, for the full payslip') }}</span>
        </div>
        @include('partials.payroll-sheet')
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
@push('scripts')
<script>
// ── Summary fold ────────────────────────────────────────────────────────
// The button in the period bar opens and shuts the summary; the choice is
// kept for the next visit, and the sheet is refitted to the room it leaves.
(function () {
    const top = document.getElementById('prTop');
    const btn = document.getElementById('prFold');
    if (!top || !btn) return;
    const sync = () => btn.setAttribute('aria-expanded', top.classList.contains('open') ? 'true' : 'false');
    sync();
    btn.addEventListener('click', () => {
        top.classList.toggle('open');
        try { localStorage.setItem('prx.summary', top.classList.contains('open') ? 'open' : 'shut'); } catch (e) {}
        sync();
        document.dispatchEvent(new Event('fill-screen:refit'));
    });
    // A live refresh rewrites the summary; the button's net follows it.
    document.addEventListener('live:updated', () => {
        const v = document.querySelector('#prSummary .prx-hero .v');
        const n = btn.querySelector('.n');
        if (v && n) n.textContent = v.textContent.trim();
    });
})();
</script>
@endpush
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
    // From the sheet: the payslip icon on a name, a double-click on the
    // name, or Enter with the name picked.
    list.addEventListener('click', e => {
        const b = e.target.closest('.psh-slip');
        const row = b && b.closest('tr[data-slip]');
        if (row) { e.stopPropagation(); openSlip(row); }
    });
    list.addEventListener('dblclick', e => {
        const a = e.target.closest('td[data-c="A"]');
        const row = a && a.closest('tr[data-slip]');
        if (row) openSlip(row);
    });
    list.addEventListener('keydown', e => {
        if (e.key === 'Enter' && e.target.matches('td[data-c="A"]')) {
            const row = e.target.closest('tr[data-slip]');
            if (row) { e.preventDefault(); openSlip(row); }
        }
    });

    // ── Preview & download ──────────────────────────────────────────────
    const modalEl = $('exportPreviewModal');
    let pane = 'single', chosen = null;

    /** Every worker's slip on the page, once each, in the order listed. */
    function slips() {
        const seen = new Map();
        list.querySelectorAll('tr[data-slip]').forEach(r => {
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

// ── Sheet (partials/payroll-sheet) ──────────────────────────────────────────
// The breakdown as a working spreadsheet (2026-12-15): sheets Payroll and
// Daily Hours (DTR), a ribbon (sort, filter, find, show formulas, gridlines,
// export .xlsx, copy, print), column filters, a formula bar and a status bar.
// Every figure is the one payroll computed; nothing here changes the pay,
// except the Administrator's bonus (double-click Bonus, pay period now).
// Delegated from the card, so it keeps working when the live feed redraws it.
(function () {
    const list = document.getElementById('prBreakdown');
    if (!list) return;
    const $ = id => document.getElementById(id);
    const peso = v => (v < 0 ? '−' : '') + '₱' + Math.abs(v).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const st = { tab: 'pay', cur: null, anchor: null, showF: false, grid: true, hidden: {}, q: '' };
    const sheet = () => document.getElementById('prSheet');
    const grid = () => list.querySelector(`.psh-pane[data-pane="${st.tab}"] .psh-grid`) || list.querySelector('.psh-grid');
    const bodyRows = g => [...g.querySelectorAll('tbody tr[data-emp]')];
    const cellText = td => (td.querySelector('.nm b') ? td.querySelector('.nm b').textContent + ' ' + (td.querySelector('.nm small')?.textContent || '') : td.textContent).replace(/\s+/g, ' ').trim();
    const cellVal = td => td.dataset.v !== undefined ? parseFloat(td.dataset.v) || 0 : cellText(td).toLowerCase();

    function mark(cells) {
        const g = grid();
        list.querySelectorAll('.psh-grid td.sel, .psh-grid td.rng').forEach(td => td.classList.remove('sel', 'rng'));
        list.querySelectorAll('.psh-grid thead th.on, .psh-grid .psh-rn.on').forEach(th => th.classList.remove('on'));
        cells.forEach(td => td.classList.add('rng'));
        if (st.cur) {
            st.cur.classList.remove('rng'); st.cur.classList.add('sel');
            g.querySelector(`thead th[data-c="${st.cur.dataset.c}"]`)?.classList.add('on');
            st.cur.closest('tr').querySelector('.psh-rn')?.classList.add('on');
        }
        const nums = cells.filter(td => td.dataset.v !== undefined).map(td => parseFloat(td.dataset.v) || 0);
        const money = cells.some(td => /₱/.test(td.textContent));
        const fmt = v => money ? peso(v) : (Math.round(v * 100) / 100).toString();
        const sum = nums.reduce((x, y) => x + y, 0);
        $('pshSel').textContent = cells.length > 1 ? `${cells[0].dataset.c}${cells[0].dataset.r}:${cells[cells.length - 1].dataset.c}${cells[cells.length - 1].dataset.r}` : (st.cur ? st.cur.dataset.c + st.cur.dataset.r : '—');
        $('pshSum').textContent = nums.length ? fmt(sum) : '—';
        $('pshCount').textContent = String(cells.length);
        $('pshAvg').textContent = nums.length ? fmt(sum / nums.length) : '—';
    }
    function pick(td, extend) {
        if (!td || !td.dataset.c || !td.closest('.psh-grid')) return;
        const g = grid();
        if (extend && st.anchor && st.anchor.dataset.c === td.dataset.c && g.contains(st.anchor)) {
            const lo = Math.min(+st.anchor.dataset.r, +td.dataset.r), hi = Math.max(+st.anchor.dataset.r, +td.dataset.r);
            st.cur = td;
            mark([...g.querySelectorAll(`td[data-c="${td.dataset.c}"]`)].filter(x => +x.dataset.r >= lo && +x.dataset.r <= hi && !x.closest('tr').classList.contains('psh-off')));
        } else { st.cur = st.anchor = td; mark([td]); }
        $('pshName').textContent = td.dataset.c + td.dataset.r;
        const f = td.dataset.f || '';
        const sh = sheet();
        $('pshF').textContent = td.classList.contains('edit') ? f + ' · ' + (sh ? sh.dataset.bonusWhy : '') : f;
        $('pshV').textContent = td.dataset.v !== undefined && /₱/.test(td.textContent) ? '= ' + peso(parseFloat(td.dataset.v) || 0) : '';
        td.focus({ preventScroll: true });
        td.scrollIntoView({ block: 'nearest', inline: 'nearest' });
    }

    // ── Sheets ──
    function showTab(t) {
        st.tab = t;
        list.querySelectorAll('.psh-pane').forEach(p => { p.hidden = p.dataset.pane !== t; });
        list.querySelectorAll('[data-psh-tab]').forEach(b => b.classList.toggle('on', b.dataset.pshTab === t));
        st.cur = st.anchor = null; mark([]); $('pshF').textContent = ''; $('pshV').textContent = '';
        applyFind();
    }

    // ── Sort, by the picked column (or the one whose ▾ was used) ──
    function sortBy(col, dir) {
        const g = grid(), tb = g.querySelector('tbody'), tot = tb.querySelector('tr.psh-tot');
        const rows = bodyRows(g);
        rows.sort((x, y) => {
            const a = cellVal(x.querySelector(`td[data-c="${col}"]`) || x), b = cellVal(y.querySelector(`td[data-c="${col}"]`) || y);
            return (a > b ? 1 : a < b ? -1 : 0) * dir;
        });
        rows.forEach(r => tb.insertBefore(r, tot));
    }

    // ── Filter: per column, the values ticked ──
    const dd = document.createElement('div'); dd.className = 'psh-dd'; dd.hidden = true; document.body.appendChild(dd);
    function openFilter(btn) {
        const col = btn.dataset.col, g = grid();
        const vals = [...new Set(bodyRows(g).map(r => cellText(r.querySelector(`td[data-c="${col}"]`) || r)))].sort();
        const off = st.hidden[st.tab + col] || new Set();
        const head = btn.closest('td').firstChild.textContent.trim();
        dd.innerHTML = `<b>${head}</b><button type="button" class="it" data-dd="asc">⇅ Sort A → Z</button><button type="button" class="it" data-dd="desc">⇅ Sort Z → A</button><hr>
            <label><input type="checkbox" data-all ${off.size ? '' : 'checked'}> (Select all)</label><div class="vals">${vals.map(v => `<label><input type="checkbox" value="${v.replace(/"/g, '&quot;')}" ${off.has(v) ? '' : 'checked'}> ${v || '(blank)'}</label>`).join('')}</div>
            <div class="ft"><button type="button" class="prx-btn" data-dd="cancel">Cancel</button><button type="button" class="prx-btn pri" data-dd="ok">OK</button></div>`;
        dd.dataset.col = col; dd.hidden = false;
        const r = btn.getBoundingClientRect();
        dd.style.top = Math.min(window.innerHeight - dd.offsetHeight - 10, r.bottom + 4) + 'px';
        dd.style.left = Math.max(10, Math.min(window.innerWidth - dd.offsetWidth - 10, r.left - 200)) + 'px';
    }
    dd.addEventListener('click', e => {
        const b = e.target.closest('[data-dd]'), col = dd.dataset.col;
        if (e.target.matches('[data-all]')) { dd.querySelectorAll('.vals input').forEach(i => { i.checked = e.target.checked; }); return; }
        if (!b) return;
        if (b.dataset.dd === 'asc' || b.dataset.dd === 'desc') { sortBy(col, b.dataset.dd === 'asc' ? 1 : -1); dd.hidden = true; return; }
        if (b.dataset.dd === 'ok') {
            const off = new Set([...dd.querySelectorAll('.vals input')].filter(i => !i.checked).map(i => i.value));
            if (off.size) st.hidden[st.tab + col] = off; else delete st.hidden[st.tab + col];
            applyFilters();
        }
        dd.hidden = true;
    });
    document.addEventListener('mousedown', e => { if (!dd.hidden && !dd.contains(e.target) && !e.target.closest('.psh-fa')) dd.hidden = true; });
    function applyFilters() {
        list.querySelectorAll('.psh-pane').forEach(p => {
            const g = p.querySelector('.psh-grid'), t = p.dataset.pane; if (!g) return;
            let shown = 0, total = 0;
            bodyRows(g).forEach(r => {
                total++;
                const off = Object.entries(st.hidden).some(([k, set]) => k.startsWith(t) && set.has(cellText(r.querySelector(`td[data-c="${k.slice(t.length)}"]`) || r)));
                r.classList.toggle('psh-off', off); if (!off) shown++;
            });
            g.querySelectorAll('.psh-fa').forEach(b => b.classList.toggle('on', !!st.hidden[t + b.dataset.col]));
            if (t === st.tab) { const n = $('pshFiltNote'); n.hidden = shown === total; n.textContent = shown + ' of ' + total + ' rows shown (filter on) — totals are for all rows'; }
        });
    }

    // ── Find ──
    function applyFind() {
        list.querySelectorAll('.psh-grid td.hit').forEach(td => td.classList.remove('hit'));
        if (!st.q) return null;
        const hits = [...grid().querySelectorAll('tbody td')].filter(td => !td.closest('tr').classList.contains('psh-off') && cellText(td).toLowerCase().includes(st.q));
        hits.forEach(td => td.classList.add('hit'));
        $('pshSel').textContent = hits.length + ' found';
        return hits;
    }

    // ── Show formulas ──
    function applyFormulas() {
        list.querySelectorAll('.psh-grid td[data-f^="="]').forEach(td => {
            if (st.showF && td.dataset.html === undefined) { td.dataset.html = td.innerHTML; td.innerHTML = '<code class="psh-fml"></code>'; td.firstChild.textContent = td.dataset.f; }
            else if (!st.showF && td.dataset.html !== undefined) { td.innerHTML = td.dataset.html; delete td.dataset.html; }
        });
        list.querySelector('[data-psh-act="formulas"]')?.classList.toggle('on', st.showF);
    }

    // ── Copy (as rows and columns, to paste into Excel) ──
    function tableAoA(g, withFormulas) {
        const rows = [...g.querySelectorAll('tbody tr')].filter(r => !r.classList.contains('psh-off'));
        return rows.map(r => [...r.querySelectorAll('td')].map(td => {
            if (withFormulas && td.dataset.xf) return { f: td.dataset.xf, v: parseFloat(td.dataset.v) || 0 };
            if (td.dataset.v !== undefined && td.dataset.c !== 'A') return parseFloat(td.dataset.v) || 0;
            return td.dataset.html !== undefined ? (new DOMParser().parseFromString(td.dataset.html, 'text/html').body.textContent || '').replace(/\s+/g, ' ').trim() : cellText(td);
        }));
    }
    async function copy() {
        const g = grid();
        const sel = [...g.querySelectorAll('td.sel, td.rng')];
        const text = sel.length > 1 || (sel.length === 1 && st.cur)
            ? sel.map(td => td.dataset.v !== undefined ? td.dataset.v : cellText(td)).join('\n')
            : tableAoA(g, false).map(r => r.join('\t')).join('\n');
        try { await navigator.clipboard.writeText(text); $('pshSel').textContent = 'Copied'; } catch (e) { $('pshSel').textContent = 'Copy blocked by the browser'; }
    }

    // ── Export .xlsx: a real workbook, with live formulas ──
    function loadXlsx() {
        if (window.XLSX) return Promise.resolve(window.XLSX);
        return new Promise((ok, no) => {
            const sc = document.createElement('script');
            sc.src = 'https://cdnjs.cloudflare.com/ajax/libs/xlsx/0.18.5/xlsx.full.min.js';
            sc.onload = () => ok(window.XLSX); sc.onerror = no; document.head.appendChild(sc);
        });
    }
    async function exportXlsx() {
        const btn = list.querySelector('[data-psh-act="xlsx"] i'); const was = btn ? btn.textContent : '';
        if (btn) btn.textContent = 'Preparing…';
        try {
            const X = await loadXlsx();
            const wb = X.utils.book_new();
            list.querySelectorAll('.psh-pane .psh-grid').forEach(g => {
                const aoa = tableAoA(g, true);
                const ws = X.utils.aoa_to_sheet([]);
                aoa.forEach((row, ri) => row.forEach((v, ci) => {
                    const ref = X.utils.encode_cell({ r: ri, c: ci });
                    ws[ref] = typeof v === 'object' ? { t: 'n', f: v.f, v: v.v, z: '#,##0.00' } : (typeof v === 'number' ? { t: 'n', v, z: '#,##0.00' } : { t: 's', v: String(v) });
                }));
                ws['!ref'] = X.utils.encode_range({ s: { r: 0, c: 0 }, e: { r: aoa.length - 1, c: Math.max(...aoa.map(r => r.length)) - 1 } });
                ws['!cols'] = aoa[0].map((_, i) => ({ wch: i === 0 ? 30 : 13 }));
                ws['!freeze'] = { xSplit: 1, ySplit: 1 };
                X.utils.book_append_sheet(wb, ws, (g.dataset.title || 'Sheet').slice(0, 31));
            });
            const when = (document.querySelector('.prx-when small')?.textContent || '').replace(/[^\d]+/g, '-').replace(/^-|-$/g, '');
            X.writeFile(wb, 'payroll-records_' + (when || 'period') + '.xlsx');
        } catch (e) { alert('The Excel file could not be made. Check the internet connection and try again.'); }
        if (btn) btn.textContent = was;
    }

    // ── Wiring (delegated) ──
    list.addEventListener('click', e => {
        const act = e.target.closest('[data-psh-act]');
        if (act) {
            const a = act.dataset.pshAct;
            if (a === 'sort-asc' || a === 'sort-desc') sortBy(st.cur ? st.cur.dataset.c : 'A', a === 'sort-asc' ? 1 : -1);
            else if (a === 'filter-clear') { st.hidden = {}; applyFilters(); }
            else if (a === 'formulas') { st.showF = !st.showF; applyFormulas(); }
            else if (a === 'grid') { st.grid = !st.grid; sheet()?.classList.toggle('nogrid', !st.grid); act.classList.toggle('on', st.grid); }
            else if (a === 'copy') copy();
            else if (a === 'print') window.print();
            else if (a === 'xlsx') exportXlsx();
            return;
        }
        const tab = e.target.closest('[data-psh-tab]'); if (tab) { showTab(tab.dataset.pshTab); return; }
        const fa = e.target.closest('.psh-fa'); if (fa) { e.stopPropagation(); openFilter(fa); return; }
        const td = e.target.closest('.psh-grid td'); if (td && !e.target.closest('.psh-slip')) pick(td, e.shiftKey);
    });
    list.addEventListener('input', e => { if (e.target.id === 'pshFind') { st.q = e.target.value.trim().toLowerCase(); applyFind(); } });
    list.addEventListener('keydown', e => {
        if (e.target.id === 'pshFind' && e.key === 'Enter') { const h = applyFind(); if (h && h.length) { const i = (h.indexOf(st.cur) + 1) % h.length; pick(h[i]); } e.preventDefault(); return; }
        if (!st.cur || !e.target.closest('.psh-grid')) return;
        const step = { ArrowUp: [0, -1], ArrowDown: [0, 1], ArrowLeft: [-1, 0], ArrowRight: [1, 0] }[e.key];
        if (e.key === 'Enter' && st.cur.classList.contains('can')) { e.preventDefault(); openBonus(st.cur); return; }
        if (!step) return;
        e.preventDefault();
        const g = grid(), c = String.fromCharCode(st.cur.dataset.c.charCodeAt(0) + step[0]);
        let tr = st.cur.closest('tr');
        if (step[1]) { do { tr = step[1] > 0 ? tr.nextElementSibling : tr.previousElementSibling; } while (tr && tr.classList.contains('psh-off')); }
        const next = tr ? tr.querySelector(`td[data-c="${c}"]`) : null;
        pick(next || st.cur, e.shiftKey && step[0] === 0);
    });
    document.addEventListener('keydown', e => {
        if (!list.isConnected) return;
        if ((e.ctrlKey || e.metaKey) && e.key === 'f' && list.contains(document.activeElement)) { e.preventDefault(); $('pshFind')?.focus(); }
        if ((e.ctrlKey || e.metaKey) && e.key === '`') { e.preventDefault(); st.showF = !st.showF; applyFormulas(); }
        if ((e.ctrlKey || e.metaKey) && e.key === 'c' && st.cur && document.activeElement && document.activeElement.closest('.psh-grid')) { e.preventDefault(); copy(); }
    });
    // A live update redraws the card from the server: put the view back.
    list.addEventListener('live:updated', () => {
        showTab(st.tab); applyFilters(); applyFormulas();
        sheet()?.classList.toggle('nogrid', !st.grid);
        if (st.q && $('pshFind')) { $('pshFind').value = st.q; applyFind(); }
    });

    // ── Add a bonus (Administrator, this pay period) ──
    function openBonus(td) {
        const sh = sheet(), pop = $('pshPop');
        if (!sh || !pop || sh.dataset.canBonus !== '1') return;
        const tr = td.closest('tr[data-emp]'); if (!tr) return;
        pop.action = sh.dataset.bonusUrl.replace('__ID__', tr.dataset.emp);
        $('pshPopWho').textContent = 'Add a bonus · ' + (tr.querySelector('td[data-c="A"] .nm b')?.textContent || '').trim();
        pop.reset(); pop.hidden = false;
        const r = td.getBoundingClientRect();
        pop.style.top = Math.min(window.innerHeight - pop.offsetHeight - 12, r.bottom + 6) + 'px';
        pop.style.left = Math.max(12, Math.min(window.innerWidth - pop.offsetWidth - 12, r.right - pop.offsetWidth)) + 'px';
        pop.querySelector('input[name="amount"]').focus();
    }
    list.addEventListener('dblclick', e => { const td = e.target.closest('.psh-grid td.edit.can'); if (td) openBonus(td); });
    list.addEventListener('click', e => { if (e.target.closest('[data-psh-cancel]')) { $('pshPop').hidden = true; st.cur?.focus(); } });
    document.addEventListener('keydown', e => { const pop = $('pshPop'); if (e.key === 'Escape' && pop && !pop.hidden) { pop.hidden = true; st.cur?.focus(); } });
})();

</script>
@endpush
