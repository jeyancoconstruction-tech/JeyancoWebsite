@extends('layouts')

@section('page_title', 'Overtime')

{{-- Workforce › Overtime (RSC 2026-11-17): the Administrator schedules who
     may work overtime, on which days and at what time, and decides the
     overtime the workers ask for at the kiosk. Payroll reads both. --}}

@push('styles')
<style>
.ot { display: flex; flex-direction: column; gap: 10px; }
.ot-card { background: var(--surface); border: 1px solid var(--border); border-radius: 12px; box-shadow: var(--shadow-xs); }
.ot-tabs { display: flex; gap: 4px; border-bottom: 1px solid var(--border); padding: 0 14px; }
.ot-tabs a { padding: 11px 12px; font-size: 13px; font-weight: 600; color: var(--text-secondary); border-bottom: 2px solid transparent; text-decoration: none; }
.ot-tabs a.on { color: var(--brand); border-color: var(--brand); }
.ot-tabs em { font-style: normal; background: var(--danger); color: #fff; border-radius: 999px; font-size: 10.5px; padding: 0 6px; margin-left: 5px; }
.ot-grid { display: grid; grid-template-columns: minmax(0, 1.05fr) minmax(0, 1fr); }
.ot-grid > div + div { border-left: 1px solid var(--border); }
.ot-hd { display: flex; align-items: center; gap: 10px; padding: 12px 16px; border-bottom: 1px solid var(--border); }
.ot-hd h2 { font-size: 14px; font-weight: 700; margin: 0; color: var(--text-primary); }
.ot-hd small { color: var(--text-muted); font-size: 12px; }
.ot-hd .sp { flex: 1; }
.ot-form { display: grid; grid-template-columns: 1fr 1fr; gap: 12px 14px; padding: 14px 16px; }
.ot-form .full { grid-column: 1 / -1; }
.ot-fl { display: flex; flex-direction: column; gap: 5px; font-size: 12px; font-weight: 700; color: var(--text-secondary); }
.ot-fl input, .ot-fl select, .ot-fl textarea { height: 36px; border: 1px solid var(--border-md); border-radius: 9px; padding: 0 10px; background: var(--surface); color: var(--text-primary); font: inherit; font-weight: 500; font-size: 13px; }
.ot-days { display: flex; flex-wrap: wrap; gap: 6px; }
.ot-days label { display: inline-flex; align-items: center; gap: 5px; border: 1px solid var(--border-md); border-radius: 8px; padding: 5px 9px; font-size: 12px; font-weight: 600; color: var(--text-secondary); cursor: pointer; }
.ot-days input { width: auto; height: auto; }
.ot-who { max-height: 210px; overflow: auto; border: 1px solid var(--border-md); border-radius: 9px; padding: 6px; display: grid; grid-template-columns: 1fr 1fr; gap: 2px 8px; }
.ot-who label { display: flex; align-items: center; gap: 7px; font-size: 12.5px; font-weight: 500; color: var(--text-primary); padding: 4px 6px; border-radius: 6px; cursor: pointer; }
.ot-who label:hover { background: var(--bg-subtle); }
.ot-who label[hidden] { display: none; }
.ot-who small { color: var(--text-muted); }
.ot-hint { font-size: 11.5px; color: var(--text-muted); font-weight: 500; }
.ot-btn { display: inline-flex; align-items: center; gap: 6px; white-space: nowrap; height: 34px; padding: 0 14px; border-radius: 9px; border: 1px solid var(--border-md); background: var(--surface); color: var(--text-primary); font-size: 12.5px; font-weight: 700; cursor: pointer; text-decoration: none; }
.ot-btn.pri { background: var(--brand); border-color: var(--brand); color: #fff; }
.ot-btn.ok { background: var(--success); border-color: var(--success); color: #fff; }
.ot-btn.no { color: var(--danger); }
.ot-btn.sm { height: 28px; padding: 0 10px; font-size: 12px; }
.ot-t { width: 100%; border-collapse: collapse; font-size: 12.5px; }
.ot-t th { text-align: left; font-size: 10.5px; letter-spacing: .06em; text-transform: uppercase; color: var(--text-secondary); background: var(--bg-subtle); padding: 8px 12px; border-bottom: 1px solid var(--border); }
.ot-t td { padding: 9px 12px; border-bottom: 1px solid var(--border); vertical-align: top; color: var(--text-primary); }
.ot-t td small { display: block; color: var(--text-muted); font-size: 11px; }
.ot-st { display: inline-block; font-size: 11px; font-weight: 700; border-radius: 999px; padding: 2px 9px; }
.ot-st.active, .ot-st.approved { background: var(--success-soft); color: var(--success); }
.ot-st.upcoming, .ot-st.pending { background: var(--warning-soft); color: var(--warning); }
.ot-st.ended, .ot-st.cancelled { background: var(--bg-subtle); color: var(--text-muted); }
.ot-st.rejected { background: var(--danger-soft); color: var(--danger); }
.ot-acts { display: flex; gap: 6px; justify-content: flex-end; flex-wrap: wrap; }
.ot-note { padding: 12px 16px; font-size: 12.5px; color: var(--text-secondary); line-height: 1.55; }
.ot-msg { padding: 10px 14px; border-radius: 12px; font-size: 13px; }
.ot-msg.ok { background: var(--success-soft); color: var(--text-primary); }
.ot-msg.err { background: var(--danger-soft); color: var(--text-primary); }
.ot-empty { padding: 30px 16px; text-align: center; color: var(--text-muted); font-size: 13px; }
@media (max-width: 1000px) { .ot-grid { grid-template-columns: 1fr; } .ot-grid > div + div { border-left: 0; border-top: 1px solid var(--border); } }
</style>
@endpush

@section('content')
@php
    $days = [1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'];
    $tabUrl = fn ($t) => route('overtime.index', ['tab' => $t]);
    $sitesById = $sites->keyBy('id');
@endphp
<div class="ot">
    <x-page-header :title="__('Overtime')">
        <x-slot:badge>{{ __('Schedules & Requests') }}</x-slot:badge>
    </x-page-header>

    @if(session('success'))
        <div class="ot-msg ok">{{ session('success') }}</div>
    @endif
    @if($errors->any())
        <div class="ot-msg err">{{ $errors->first() }}</div>
    @endif

    <div class="ot-card">
        <nav class="ot-tabs">
            <a href="{{ $tabUrl('schedules') }}" class="{{ $tab === 'schedules' ? 'on' : '' }}">{{ __('Schedules') }}</a>
            <a href="{{ $tabUrl('requests') }}" class="{{ $tab === 'requests' ? 'on' : '' }}">{{ __('Requests') }}@if($pending->count()) <em>{{ $pending->count() }}</em>@endif</a>
            <a href="{{ $tabUrl('history') }}" class="{{ $tab === 'history' ? 'on' : '' }}">{{ __('History') }}</a>
        </nav>

        @if($tab === 'schedules')
            <div class="ot-grid">
                <div>
                    <div class="ot-hd"><h2>{{ __('New overtime schedule') }}</h2><span class="sp"></span><small>{{ __('Who may work overtime, on which days, at what time') }}</small></div>
                    <form method="POST" action="{{ route('overtime.schedules.store') }}" class="ot-form" id="otForm">
                        @csrf
                        <label class="ot-fl">{{ __('First day') }}<input type="date" name="date_from" value="{{ old('date_from', now()->toDateString()) }}" required></label>
                        <label class="ot-fl">{{ __('Last day') }}<input type="date" name="date_to" value="{{ old('date_to', now()->toDateString()) }}" required></label>
                        <div class="ot-fl full">{{ __('Only on these days') }} <span class="ot-hint">{{ __('(leave all unticked for every day of the range)') }}</span>
                            <div class="ot-days">
                                @foreach($days as $n => $d)
                                    <label><input type="checkbox" name="weekdays[]" value="{{ $n }}" @checked(in_array($n, old('weekdays', [])))> {{ $d }}</label>
                                @endforeach
                            </div>
                        </div>
                        <label class="ot-fl">{{ __('Overtime starts') }}<input type="time" name="starts_at" value="{{ old('starts_at', '17:00') }}" required></label>
                        <label class="ot-fl">{{ __('Overtime ends') }}<input type="time" name="ends_at" value="{{ old('ends_at', '20:00') }}" required></label>
                        <label class="ot-fl">{{ __('Site') }}
                            <select name="site_id" id="otSite">
                                <option value="">{{ __('Any site') }}</option>
                                @foreach($sites as $s)
                                    <option value="{{ $s->id }}" @selected((string) old('site_id') === (string) $s->id)>{{ $s->name }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="ot-fl">{{ __('Who') }}
                            <select name="whole_site" id="otWhole">
                                <option value="0">{{ __('Selected workers') }}</option>
                                <option value="1" @selected(old('whole_site') === '1')>{{ __('Every worker of the site') }}</option>
                            </select>
                        </label>
                        <div class="ot-fl full" id="otWhoBox">{{ __('Workers') }} <span class="ot-hint" id="otCount"></span>
                            <div class="ot-who">
                                @foreach($employees as $e)
                                    <label data-site="{{ $e->site_id }}"><input type="checkbox" name="employees[]" value="{{ $e->id }}" @checked(in_array($e->id, old('employees', [])))>
                                        <span>{{ $e->name }} <small>{{ $e->position }}{{ $e->site_id && isset($sitesById[$e->site_id]) ? ' · ' . $sitesById[$e->site_id]->name : '' }}</small></span></label>
                                @endforeach
                            </div>
                        </div>
                        <label class="ot-fl full">{{ __('Reason') }}<input type="text" name="reason" maxlength="255" value="{{ old('reason') }}" placeholder="{{ __('e.g. pouring of the 2nd-floor slab') }}"></label>
                        <div class="full" style="display:flex;gap:10px;align-items:center">
                            <button type="submit" class="ot-btn pri">{{ __('Save schedule') }}</button>
                            <span class="ot-hint">{{ __('Recorded in the Audit Log. The workers see it at the kiosk when they ask for overtime.') }}</span>
                        </div>
                    </form>
                </div>
                <div>
                    <div class="ot-hd"><h2>{{ __('Scheduled overtime') }}</h2><span class="sp"></span><small>{{ $schedules->count() }}</small></div>
                    @if($schedules->isEmpty())
                        <div class="ot-empty">{{ __('No overtime scheduled yet.') }}</div>
                    @else
                        <table class="ot-t">
                            <tr><th>{{ __('Days') }}</th><th>{{ __('Time') }}</th><th>{{ __('Site · Who') }}</th><th>{{ __('Status') }}</th><th></th></tr>
                            @foreach($schedules as $s)
                                @php
                                    $st = $s->status();
                                    $wd = $s->weekdays ? collect($s->weekdays)->map(fn ($n) => $days[(int) $n] ?? '')->implode(', ') : __('every day');
                                @endphp
                                <tr>
                                    <td><b>{{ $s->date_from->format('M j') }}{{ $s->date_to->ne($s->date_from) ? ' – ' . $s->date_to->format('M j') : '' }}, {{ $s->date_to->format('Y') }}</b><small>{{ $wd }}</small></td>
                                    <td>{{ $s->window() }}<small>{{ rtrim(rtrim(number_format($s->hours(), 2), '0'), '.') }} h a day</small></td>
                                    <td>{{ $s->site->name ?? __('Any site') }}<small>{{ $s->whole_site ? __('Whole site') : $s->employees->pluck('name')->implode(', ') }}</small>@if($s->reason)<small>“{{ $s->reason }}”</small>@endif</td>
                                    <td><span class="ot-st {{ $st }}">{{ ucfirst($st) }}</span></td>
                                    <td>
                                        @if(in_array($st, ['active', 'upcoming'], true))
                                            <form method="POST" action="{{ route('overtime.schedules.cancel', $s) }}" onsubmit="return confirm('Cancel this overtime schedule?')">
                                                @csrf @method('PATCH')
                                                <button class="ot-btn sm no" type="submit">{{ __('Cancel') }}</button>
                                            </form>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </table>
                    @endif
                    <div class="ot-note"><b>{{ __('How payroll reads it:') }}</b> {{ __('on a scheduled day, the workers it names are paid overtime (125%) for the hours they work past their shift, up to the length of the window. Without a schedule, an approved request, or the "Allow overtime" switch on Employees, hours past the shift are not paid as overtime.') }}</div>
                </div>
            </div>
        @elseif($tab === 'requests')
            <div class="ot-hd"><h2>{{ __('Waiting for a decision') }}</h2><small>{{ __('asked at the kiosk, or filed by the office') }}</small></div>
            @if($pending->isEmpty())
                <div class="ot-empty">{{ __('No overtime request is waiting.') }}</div>
            @else
                <table class="ot-t">
                    <tr><th>{{ __('Worker') }}</th><th>{{ __('Day') }}</th><th>{{ __('Asked for') }}</th><th>{{ __('Why') }}</th><th>{{ __('From') }}</th><th></th></tr>
                    @foreach($pending as $r)
                        <tr>
                            <td><b>{{ $r->employee->name ?? '—' }}</b><small>{{ $r->employee->position ?? '' }}{{ $r->site ? ' · ' . $r->site->name : '' }}</small></td>
                            <td>{{ $r->date->format('D, M j') }}</td>
                            <td>{{ $r->window() }}<small>{{ rtrim(rtrim(number_format($r->hours, 2), '0'), '.') }} h</small></td>
                            <td>{{ $r->reason ?: '—' }}</td>
                            <td>{{ $r->filer->name ?? __('Kiosk') }}<small>{{ $r->created_at?->format('M j, g:i A') }}</small></td>
                            <td>
                                <form method="POST" action="{{ route('overtime.requests.decide', $r) }}" class="ot-acts">
                                    @csrf
                                    <button class="ot-btn sm no" name="decision" value="reject" type="submit">{{ __('Reject') }}</button>
                                    <button class="ot-btn sm ok" name="decision" value="approve" type="submit">{{ __('Approve') }}</button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </table>
            @endif
            <div class="ot-hd" style="border-top:1px solid var(--border)"><h2>{{ __('File a request for a worker') }}</h2><small>{{ __('for a crew without a kiosk') }}</small></div>
            <form method="POST" action="{{ route('overtime.requests.store') }}" class="ot-form" style="grid-template-columns:2fr 1fr 1fr 1fr">
                @csrf
                <label class="ot-fl">{{ __('Worker') }}
                    <select name="employee_id" required>
                        <option value="">{{ __('Choose…') }}</option>
                        @foreach($employees as $e)
                            <option value="{{ $e->id }}">{{ $e->name }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="ot-fl">{{ __('Day') }}<input type="date" name="date" value="{{ now()->toDateString() }}" required></label>
                <label class="ot-fl">{{ __('From') }}<input type="time" name="starts_at" value="17:00" required></label>
                <label class="ot-fl">{{ __('Until') }}<input type="time" name="ends_at" value="19:00" required></label>
                <label class="ot-fl full">{{ __('Reason') }}<input type="text" name="reason" maxlength="255"></label>
                <div class="full"><button type="submit" class="ot-btn pri">{{ __('File request') }}</button></div>
            </form>
            <div class="ot-note">{{ __('Approving pays the overtime the worker actually works, up to the hours asked for. A rejected request pays nothing past the shift. Each decision is recorded in the Audit Log with who made it.') }}</div>
        @else
            <div class="ot-hd"><h2>{{ __('Decided requests') }}</h2><small>{{ __('latest 100') }}</small></div>
            @if($history->isEmpty())
                <div class="ot-empty">{{ __('No decided request yet.') }}</div>
            @else
                <table class="ot-t">
                    <tr><th>{{ __('Worker') }}</th><th>{{ __('Day') }}</th><th>{{ __('Asked for') }}</th><th>{{ __('Why') }}</th><th>{{ __('Decision') }}</th></tr>
                    @foreach($history as $r)
                        <tr>
                            <td><b>{{ $r->employee->name ?? '—' }}</b><small>{{ $r->employee->position ?? '' }}</small></td>
                            <td>{{ $r->date->format('D, M j, Y') }}</td>
                            <td>{{ $r->window() }}<small>{{ rtrim(rtrim(number_format($r->hours, 2), '0'), '.') }} h</small></td>
                            <td>{{ $r->reason ?: '—' }}</td>
                            <td><span class="ot-st {{ $r->status }}">{{ ucfirst($r->status) }}</span><small>{{ $r->decider->name ?? '' }}{{ $r->approved_at ? ' · ' . $r->approved_at->format('M j, g:i A') : '' }}</small></td>
                        </tr>
                    @endforeach
                </table>
            @endif
        @endif
    </div>
</div>
@endsection

@push('scripts')
<script nonce="{{ $cspNonce ?? '' }}">
(function () {
    var site = document.getElementById('otSite'), whole = document.getElementById('otWhole'), box = document.getElementById('otWhoBox'), count = document.getElementById('otCount');
    if (!site || !whole || !box) return;
    function sync() {
        box.hidden = whole.value === '1';
        var n = 0;
        box.querySelectorAll('label[data-site]').forEach(function (l) {
            var show = !site.value || l.getAttribute('data-site') === site.value;
            l.hidden = !show; if (show) n++;
        });
        count.textContent = '(' + n + ')';
    }
    site.addEventListener('change', sync); whole.addEventListener('change', sync); sync();
})();
</script>
@endpush
