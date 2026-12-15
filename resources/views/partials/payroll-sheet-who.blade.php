{{-- Column A of the payroll sheet: the worker, what to know about their
     period (late, leave, days in review) and their payslip. $s is the slip
     payroll-records.blade.php built for them. --}}
<div class="psh-who">
    <span class="psh-av" style="background:{{ $s['color'] }}">{{ $s['initial'] }}</span>
    <div class="nm">
        <b>{{ $s['name'] }}</b><small>{{ $s['code'] }}</small>
        @if($s['late'] > 0 || $s['leaveDays'] > 0 || $s['review'] > 0)
            <div class="bd">
                @if($s['late'] > 0)
                    <span class="pr-late" title="{{ __('Total past the grace period this period') }}">{{ $s['late'] }}m {{ __('late') }}</span>
                @endif
                @if($s['leaveDays'] > 0)
                    <span class="pr-leave" title="{{ __('Approved leave in this period') }}">{{ __('Leave') }} · {{ rtrim(rtrim(number_format($s['leaveDays'], 2), '0'), '.') }}d</span>
                @endif
                @if($s['review'] > 0)
                    <span class="pr-review" title="{{ __('Waiting for review on Attendance — not paid until it is settled') }}">{{ __('In review') }} · {{ $s['review'] }}d</span>
                @endif
            </div>
        @endif
    </div>
    <button type="button" class="psh-slip" title="{{ __('Open the payslip') }}" aria-label="{{ __('Open the payslip of :name', ['name' => $s['name']]) }}">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" aria-hidden="true"><path d="M14 3H7a2 2 0 00-2 2v14a2 2 0 002 2h10a2 2 0 002-2V8z"/><path d="M14 3v5h5M9 13h6M9 17h4"/></svg>
    </button>
</div>
