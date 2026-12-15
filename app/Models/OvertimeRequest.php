<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

/**
 * Overtime asked for one worker on one day — by the worker at the kiosk
 * (filed_by is null) or by the office — and the Administrator's decision.
 * Table from 2026-09-08 (overtime_requests).
 */
class OvertimeRequest extends Model
{
    public const PENDING  = 'pending';
    public const APPROVED = 'approved';
    public const REJECTED = 'rejected';

    /** The reasons a worker can pick at the kiosk; the office may type its own. */
    public const REASONS = [
        'unfinished' => 'Unfinished work',
        'engineer'   => 'The site engineer asked',
        'pouring'    => 'Concrete pouring',
        'deadline'   => 'Deadline / turnover',
        'other'      => 'Other',
    ];

    protected $fillable = ['employee_id', 'site_id', 'date', 'starts_at', 'ends_at', 'hours', 'reason', 'status',
                           'approved_by', 'approved_at', 'decision_note', 'filed_by'];

    protected $casts = [
        'date'        => 'date',
        'hours'       => 'float',
        'approved_at' => 'datetime',
    ];

    public function employee()
    {
        return $this->belongsTo(Employee::class)->withTrashed();
    }

    public function site()
    {
        return $this->belongsTo(Site::class);
    }

    public function decider()
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function filer()
    {
        return $this->belongsTo(User::class, 'filed_by');
    }

    public function window(): string
    {
        return ($this->starts_at ? Carbon::parse($this->starts_at)->format('g:i A') : '—')
            . ' – ' . ($this->ends_at ? Carbon::parse($this->ends_at)->format('g:i A') : '—');
    }
}
