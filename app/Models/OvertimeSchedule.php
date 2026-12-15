<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

/** Overtime the Administrator set: which days, what time, which site, who. */
class OvertimeSchedule extends Model
{
    protected $fillable = ['date_from', 'date_to', 'weekdays', 'starts_at', 'ends_at', 'site_id', 'whole_site', 'reason', 'created_by', 'cancelled_at'];

    protected $casts = [
        'date_from'    => 'date',
        'date_to'      => 'date',
        'weekdays'     => 'array',
        'whole_site'   => 'boolean',
        'cancelled_at' => 'datetime',
    ];

    public function employees()
    {
        return $this->belongsToMany(Employee::class, 'overtime_schedule_employee');
    }

    public function site()
    {
        return $this->belongsTo(Site::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** The window's length in hours (an end before the start runs past midnight). */
    public function hours(): float
    {
        $a = Carbon::parse($this->starts_at);
        $b = Carbon::parse($this->ends_at);
        if ($b->lessThanOrEqualTo($a)) {
            $b->addDay();
        }

        return round($a->diffInMinutes($b) / 60, 2);
    }

    /** Whether the schedule is in force on a date (Y-m-d). */
    public function coversDate(string $date): bool
    {
        if ($this->cancelled_at || $date < $this->date_from->toDateString() || $date > $this->date_to->toDateString()) {
            return false;
        }

        return empty($this->weekdays) || in_array(Carbon::parse($date)->isoWeekday(), array_map('intval', $this->weekdays), true);
    }

    public function window(): string
    {
        return Carbon::parse($this->starts_at)->format('g:i A') . ' – ' . Carbon::parse($this->ends_at)->format('g:i A');
    }

    public function status(): string
    {
        $today = now()->toDateString();

        return $this->cancelled_at ? 'cancelled'
            : ($this->date_to->toDateString() < $today ? 'ended'
            : ($this->date_from->toDateString() > $today ? 'upcoming' : 'active'));
    }
}
