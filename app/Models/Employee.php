<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class Employee extends Model
{
    use SoftDeletes;

    // Lifecycle states.
    public const STATUS_PENDING  = 'pending';   // detected by a kiosk, details incomplete
    public const STATUS_ACTIVE   = 'active';     // fully registered, part of the workforce
    public const STATUS_ARCHIVED = 'archived';   // left the company, records preserved
    public const STATUS_DELETED  = 'deleted';    // deleted for good: off every list, history kept — see deleteForGood()

    /**
     * Paid for each day actually worked — what every worker is, however they
     * were hired.
     *
     * How they were hired is the other thing `employment_type` says, since
     * 2026-10-12 (Michael's Register employee mockup): Regular, who stays on
     * the Active list until somebody removes them, or Contractual, hired for
     * a set number of months and off the Active list the day after
     * `end_of_contract`. Nothing about pay differs between the two.
     *
     * Regular is stored as 'daily' because that is what every worker already
     * on file is. The older Contractual — settled against a contract total
     * and left out of payroll — was removed on 2026-10-03 and has not come
     * back: `contract_rate` is still unread.
     */
    public const EMPLOYMENT_DAILY       = 'daily';
    public const EMPLOYMENT_REGULAR     = self::EMPLOYMENT_DAILY;
    public const EMPLOYMENT_CONTRACTUAL = 'contractual';

    /** The longest a contract may be written for, in months. */
    public const CONTRACT_MONTHS_MAX = 36;

    /**
     * Columns the controller writes through identityData() rather than the
     * generic profile mapping — `name` is composed from the parts.
     */
    public const IDENTITY_FIELDS = ['first_name', 'middle_name', 'last_name', 'name_suffix'];

    /** What may follow the last name. */
    public const SUFFIXES = ['Jr.', 'Sr.', 'II', 'III', 'IV'];

    /** Every profile column the Register Employee form writes. */
    public const PROFILE_FIELDS = [
        'birth_date', 'birth_place', 'gender', 'civil_status', 'nationality', 'religion', 'blood_type',
        'phone', 'email', 'emergency_contact_name', 'emergency_contact_relation', 'emergency_contact_phone',
        'address_street', 'address_barangay', 'address_city', 'address_province', 'address_postal',
        'sss_number', 'philhealth_number', 'pagibig_number', 'tin_number',
        'job_title', 'date_hired',
        'education', 'work_experience', 'skills', 'notes',
    ];

    public const GENDERS        = ['Male', 'Female'];
    public const CIVIL_STATUSES = ['Single', 'Married', 'Widowed', 'Separated'];

    protected $fillable = [
        'name', 'rate_per_hour', 'position', 'employment_type', 'project_id', 'labor_type_id', 'shift_id',
        'site_id', 'kiosk_id', 'status', 'vale', 'fingerprint_id', 'photo', 'archived_at', 'end_of_contract',
        // Whether they may take overtime, as it stands today. Payroll reads the
        // dated record of each change instead: see App\Support\OvertimePermission.
        'overtime_allowed',
        // Not registered with SSS, PhilHealth and Pag-IBIG yet: none of the three is deducted.
        'no_contributions',
        ...self::PROFILE_FIELDS,
        ...self::IDENTITY_FIELDS,
    ];

    protected $casts = [
        'rate_per_hour' => 'float',
        'vale'          => 'float',
        'archived_at'   => 'datetime',
        'created_at'    => 'datetime',
        'updated_at'    => 'datetime',
        'birth_date'      => 'date',
        'date_hired'      => 'date',
        'end_of_contract' => 'date',
        'overtime_allowed' => 'boolean',
        'no_contributions' => 'boolean',
        'extra_finger_requested_at' => 'datetime',
        // Stored as JSON so a worker can carry several of each without
        // needing a child table per list.
        'education'       => 'array',
        'work_experience' => 'array',
        'skills'          => 'array',
    ];

    // ── Relationships ────────────────────────────────────────────────────────
    /** The main site: the one lists, reports and payroll file the worker under. */
    public function site()
    {
        return $this->belongsTo(Site::class);
    }

    /**
     * The other sites the worker also works at (2026-10-21). The kiosk at
     * any of them takes their scans; nothing else reads them.
     */
    public function otherSites()
    {
        return $this->belongsToMany(Site::class, 'employee_site')->withTimestamps()->orderBy('sites.name');
    }

    public function kiosk()
    {
        return $this->belongsTo(Kiosk::class);
    }

    public function projectSite()
    {
        return $this->belongsTo(Project::class, 'project_id');
    }

    public function laborType()
    {
        return $this->belongsTo(LaborType::class, 'labor_type_id');
    }

    /** The shift this worker is on now. What they worked is on the record. */
    public function shift()
    {
        return $this->belongsTo(Shift::class);
    }

    public function attendances()
    {
        return $this->hasMany(Attendance::class);
    }

    /** The second and later fingers. The first is fingerprint_id. */
    public function extraFingerprints()
    {
        return $this->hasMany(EmployeeFingerprint::class);
    }

    // ── Scopes ───────────────────────────────────────────────────────────────
    public function scopeActive(Builder $q): Builder
    {
        return $q->where('status', self::STATUS_ACTIVE);
    }

    public function scopePending(Builder $q): Builder
    {
        return $q->where('status', self::STATUS_PENDING);
    }

    /**
     * Everybody who has finished registering — the workforce proper.
     *
     * A pending row is not an employee yet. It is a name waiting for a
     * finger, and it has no business in a headcount, an attendance board, a
     * payroll run, or a dropdown offering somebody to file a loan against.
     *
     * Wider than active(): somebody who has left is still a person this
     * company employed, and their leave, loans and payslips have to stay
     * reachable. The only state this closes the door on is the one where
     * registration is unfinished.
     */
    public function scopeRegistered(Builder $q): Builder
    {
        return $q->where('status', '!=', self::STATUS_PENDING);
    }

    public function scopeArchived(Builder $q): Builder
    {
        return $q->where('status', self::STATUS_ARCHIVED);
    }

    /** The Removed tab: taken off the lists, and still able to come back. */
    public function scopeRemoved(Builder $q): Builder
    {
        return $q->onlyTrashed()->where('status', '!=', self::STATUS_DELETED);
    }

    // ── State helpers ────────────────────────────────────────────────────────
    // ── A contract ───────────────────────────────────────────────────────────

    public function isContractual(): bool
    {
        return $this->employment_type === self::EMPLOYMENT_CONTRACTUAL;
    }

    /**
     * The last day of a contract of so many months from the day hired: the
     * same day of the month, that many months on. A month too short for it
     * ends on its own last day — the 31st of August and six months is the
     * 28th of February, not some day in March.
     */
    public static function contractEnd(string $hired, int $months): \Carbon\Carbon
    {
        return \Carbon\Carbon::parse($hired)->startOfDay()->addMonthsNoOverflow($months);
    }

    /**
     * How many months the contract was written for, read back off the two
     * dates it was made from. Null for a regular worker.
     */
    public function contractMonths(): ?int
    {
        if (! $this->isContractual() || ! $this->date_hired || ! $this->end_of_contract) {
            return null;
        }

        for ($months = 1; $months <= self::CONTRACT_MONTHS_MAX; $months++) {
            if (self::contractEnd($this->date_hired->toDateString(), $months)->isSameDay($this->end_of_contract)) {
                return $months;
            }
        }

        // Dates somebody set another way: the nearest whole month.
        return max(1, (int) round($this->date_hired->diffInDays($this->end_of_contract) / 30.44));
    }

    /** The last day of the contract has passed. */
    public function contractIsOver(): bool
    {
        return $this->isContractual()
            && $this->end_of_contract !== null
            && $this->end_of_contract->toDateString() < now()->toDateString();
    }

    /** The day the finished contracts were last looked for, in this process. */
    private static ?string $contractsCheckedOn = null;

    protected static function booted(): void
    {
        // A contract put on file, or changed, may be over the next time anybody looks.
        static::saved(function (self $employee) {
            if ($employee->isContractual()) {
                self::$contractsCheckedOn = null;
            }
        });
    }

    /**
     * Take everybody whose contract has ended off the Active list.
     *
     * It is the Remove button, pressed by the calendar: the worker goes to
     * Removed, where their records are kept and they can be restored, and
     * every day they worked stays on the payroll it was paid in. Nothing
     * runs on a timer here, so the first request of the day does it (see
     * AppServiceProvider), and it answers from memory after that.
     *
     * Not while they are still clocked in. A night crew's last day runs past
     * midnight into the day after the contract ends, and removed, they could
     * not clock out of it. They go on the next look after they have.
     *
     * @return int how many left the list
     */
    public static function endFinishedContracts(): int
    {
        $today = now()->toDateString();

        if (self::$contractsCheckedOn === $today) {
            return 0;
        }
        self::$contractsCheckedOn = $today;

        try {
            $over = static::query()
                ->where('status', self::STATUS_ACTIVE)
                ->where('employment_type', self::EMPLOYMENT_CONTRACTUAL)
                ->whereNotNull('end_of_contract')
                ->whereDate('end_of_contract', '<', $today)   // whereDate: SQLite keeps a date with its midnight
                ->get();
        } catch (\Throwable $e) {
            return 0;
        }

        $left = 0;

        foreach ($over as $employee) {
            try {
                $stillIn = Attendance::where('employee_id', $employee->id)
                    ->whereNotNull('time_in')->whereNull('time_out')
                    ->whereDate('date', '>=', now()->subDay()->toDateString())
                    ->exists();

                if ($stillIn) {
                    // Looked at again on the next request, not tomorrow.
                    self::$contractsCheckedOn = null;
                    continue;
                }

                $ended = $employee->end_of_contract->format('M d, Y');
                $employee->delete();   // to Removed: records kept, can be restored
                $left++;

                // Nobody pressed anything: say what happened, and why.
                app(\App\Support\ActivityRecorder::class)->noteExplicit('Employees', $employee);
                AuditLog::entry([
                    'user_name'    => 'System',
                    'module'       => 'Employees',
                    'action'       => 'deleted',
                    'description'  => "The contract of {$employee->name} ended on {$ended}. They were moved to Removed; their records are kept.",
                    'subject_type' => 'Employee',
                    'subject_id'   => $employee->id,
                ]);

                foreach (User::where('is_admin', true)->where('is_active', true)->get() as $admin) {
                    \App\Notifications\EmployeeAlert::fire($admin, 'contract_ended', 'Contract ended',
                        "The contract of {$employee->name} ended on {$ended}. They are in Removed now and can be restored from there.");
                }
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return $left;
    }

    public function isPending(): bool  { return $this->status === self::STATUS_PENDING; }
    public function isActive(): bool   { return $this->status === self::STATUS_ACTIVE; }
    public function isArchived(): bool { return $this->status === self::STATUS_ARCHIVED; }

    /**
     * Delete a removed worker for good.
     *
     * They leave the Removed tab, cannot be restored, and their finger is
     * freed for the next worker (the kiosk would otherwise bring them back on
     * a scan). The row itself stays, soft-deleted. The days they worked, the
     * pay those days earned, their leave, advances and remittances all point
     * at it, and every one of those foreign keys cascades, so removing the row
     * would erase that history with it. Past weeks do not change because
     * somebody left afterwards (Michael, 2026-09-30).
     *
     * A worker still pending was never on the payroll, and their scans are
     * shown nowhere, so there is nothing to keep. That row really goes.
     */
    public function deleteForGood(): void
    {
        if ($this->photo) {
            Storage::disk('public')->delete($this->photo);
        }

        if ($this->isPending()) {
            $this->attendances()->delete();
            $this->forceDelete();
            return;
        }

        $this->forceFill(['status' => self::STATUS_DELETED, 'fingerprint_id' => null, 'photo' => null])->save();
        if (self::hasExtraFingers()) {
            $this->extraFingerprints()->delete();
        }
        if (! $this->trashed()) {
            $this->delete();
        }
    }

    // ── Fingerprint slots ────────────────────────────────────────────────────

    /**
     * Stand-in fingerprints (php artisan employees:fake-fingerprints) start
     * here: far above what any sensor holds, so no real finger matches one.
     */
    public const FAKE_FINGERPRINT_FROM = 9001;

    public static function isFakeFingerprint($fingerprintId): bool
    {
        return is_numeric($fingerprintId) && (int) $fingerprintId >= self::FAKE_FINGERPRINT_FROM;
    }

    /**
     * Free a sensor slot so it can be handed to another worker.
     *
     * fingerprint_id carries a DB-level unique index that spans soft-deleted
     * rows, and Laravel's `unique` validation rule does not filter them either.
     * So a worker who was removed or archived keeps owning their slot forever —
     * the kiosk enrolls a finger into that free sensor slot, the web refuses it
     * with "already been taken", and the slot is dead for good. Every removal
     * burns one more slot.
     *
     * A worker who is removed or archived cannot clock in, so their claim on the
     * slot is meaningless: release it. A pending stub the kiosk auto-created from
     * an unknown scan is the same physical finger, so release it too — unless it
     * already collected attendance, which the admin has to resolve deliberately.
     *
     * @return static|null  null when the slot is free to use, or the employee
     *                      still legitimately holding it.
     */
    /**
     * The pending row already standing in for this finger, if there is one.
     *
     * A fingerprint IS the identity here. When the kiosk's scan loop meets a
     * finger it does not recognise it opens a pending "Unregistered Worker"
     * placeholder — including, moments later, the very finger someone is in
     * the middle of enrolling. Registering that finger afterwards is the same
     * person arriving with their details, so the placeholder is filled in
     * rather than left behind beside a second row for the same worker.
     *
     * Adopting also keeps whatever the placeholder already logged: someone who
     * clocked in for days before an admin registered them does not lose that
     * attendance.
     */
    public static function pendingHolderOf(string $fingerprintId): ?self
    {
        return static::where('fingerprint_id', $fingerprintId)
            ->where('status', self::STATUS_PENDING)
            ->first();
    }

    public static function releaseFingerprint(string $fingerprintId, ?int $exceptEmployeeId = null): ?self
    {
        // A second or later finger of somebody else's. Freed the same way as a
        // first finger: only when its owner can no longer clock in.
        if (self::hasExtraFingers()) {
            $extra = EmployeeFingerprint::with('employee')->where('slot', $fingerprintId)->first();

            if ($extra && (int) $extra->employee_id !== (int) $exceptEmployeeId) {
                $owner = $extra->employee;

                if (! $owner || $owner->trashed() || $owner->isArchived()
                    || in_array($owner->status, [self::STATUS_DELETED], true)) {
                    $extra->delete();
                } else {
                    return $owner;
                }
            }
        }

        $holder = static::withTrashed()
            ->where('fingerprint_id', $fingerprintId)
            ->when($exceptEmployeeId, fn ($q) => $q->where('id', '!=', $exceptEmployeeId))
            ->first();

        if (! $holder) {
            return null;                                  // nobody holds it
        }

        if ($holder->trashed() || $holder->isArchived()) {
            $holder->forceFill(['fingerprint_id' => null])->save();
            return null;
        }

        // A leftover placeholder from the old self-registration flow can be
        // cleared out of the way. A real worker cannot: silently blanking a
        // named person's fingerprint is how one worker's finger ended up
        // clocking in as somebody else — the first person simply stopped
        // being recognised, with nothing anywhere to say why.
        $isPlaceholder = $holder->isPending()
            && (trim((string) $holder->name) === '' || $holder->name === 'Unregistered Worker');

        if ($isPlaceholder && $holder->attendances()->count() === 0) {
            $holder->forceFill(['fingerprint_id' => null])->save();
            return null;
        }

        return $holder;                                   // real conflict
    }

    /**
     * The worker a sensor slot belongs to — their first finger or any later
     * one. Every place that turns a scanned slot into a person asks here, so a
     * second finger clocks in, opens the DTR and posts a complaint exactly as
     * the first does.
     */
    public static function findByFingerprint(string $fingerprintId, bool $withTrashed = false): ?self
    {
        $query = fn () => $withTrashed ? static::withTrashed() : static::query();

        if ($employee = $query()->where('fingerprint_id', $fingerprintId)->first()) {
            return $employee;
        }

        if (! self::hasExtraFingers()) {
            return null;
        }

        $id = EmployeeFingerprint::where('slot', $fingerprintId)->value('employee_id');

        return $id ? $query()->whereKey($id)->first() : null;
    }

    /**
     * How many fingers a worker may have on file: what the web shows as
     * "1 of 3", "2 of 3" (2026-11-17: up to three, kiosk.fingers_max).
     */
    public static function fingersTarget(): int
    {
        return max(1, (int) config('kiosk.fingers_required', 2), (int) config('kiosk.fingers_max', 3));
    }

    /**
     * How many fingers this worker needs on file before the kiosk stops
     * listing them under ENROLL. One finger is enough to work. Each time the
     * office asks for another from the worker's profile ("Add another
     * fingerprint"), the worker is listed until one more finger is on file,
     * up to fingersTarget().
     */
    public function fingersRequired(): int
    {
        if (! $this->extraFingerRequested()) {
            return 1;
        }

        return min(self::fingersTarget(), count($this->fingerprintSlots()) + 1);
    }

    /** Whether the office has asked the kiosk for another finger. */
    public function extraFingerRequested(): bool
    {
        return self::hasFingerRequests() && $this->extra_finger_requested_at !== null;
    }

    /**
     * Whether the column for asking a second finger is there yet. A deploy can
     * land this code before its migration runs; until then nobody has been
     * asked, and asking says the update is not finished, instead of failing.
     */
    public static function hasFingerRequests(): bool
    {
        static $has = null;

        if ($has === null || app()->runningUnitTests()) {
            try {
                $has = Schema::hasColumn('employees', 'extra_finger_requested_at');
            } catch (\Throwable $e) {
                $has = false;
            }
        }

        return $has;
    }

    /** Every slot this worker owns, first finger first. */
    public function fingerprintSlots(): array
    {
        $slots = $this->fingerprint_id ? [(string) $this->fingerprint_id] : [];

        if (self::hasExtraFingers()) {
            $extras = $this->relationLoaded('extraFingerprints')
                ? $this->extraFingerprints
                : $this->extraFingerprints()->orderBy('id')->get();

            foreach ($extras as $row) {
                $slots[] = (string) $row->slot;
            }
        }

        return array_values(array_unique($slots));
    }

    /**
     * Whether the extra-fingers table is there yet. A deploy can land this
     * code a moment before its migration runs; until then a worker simply has
     * one finger, as before, instead of every scan failing on a missing table.
     */
    public static function hasExtraFingers(): bool
    {
        static $has = null;

        if ($has === null || app()->runningUnitTests()) {
            try {
                $has = Schema::hasTable('employee_fingerprints');
            } catch (\Throwable $e) {
                $has = false;
            }
        }

        return $has;
    }

    /** Whether the other-sites table is there yet: a page must still open the moment before it is migrated. */
    public static function hasOtherSites(): bool
    {
        static $has = null;

        if ($has === null || app()->runningUnitTests()) {
            try {
                $has = Schema::hasTable('employee_site');
            } catch (\Throwable $e) {
                $has = false;
            }
        }

        return $has;
    }

    /**
     * The other sites, without the main one, by name. A site that became the
     * main site by a transfer is not listed twice.
     *
     * @return \Illuminate\Support\Collection<int, Site>
     */
    public function otherSiteList()
    {
        if (! self::hasOtherSites()) {
            return collect();
        }

        return $this->otherSites->reject(fn (Site $s) => (int) $s->id === (int) $this->site_id)->values();
    }

    /** Every site the worker may scan at: the main one first, then the others. */
    public function siteIds(): array
    {
        return collect([$this->site_id])->merge($this->otherSiteList()->pluck('id'))
            ->filter()->map(fn ($id) => (int) $id)->unique()->values()->all();
    }

    public function worksAt(?int $siteId): bool
    {
        return $siteId !== null && in_array($siteId, $this->siteIds(), true);
    }

    /** The workers at a site: theirs as the main site, or as one of the others. */
    public function scopeAtSite(Builder $query, int $siteId): Builder
    {
        return $query->where(function (Builder $q) use ($siteId) {
            $q->where('site_id', $siteId);
            if (self::hasOtherSites()) {
                $q->orWhereHas('otherSites', fn (Builder $s) => $s->where('sites.id', $siteId));
            }
        });
    }

    /**
     * Put the other sites as a form sent them. The main site is never one of
     * them, and a list that was not sent at all leaves them as they are.
     */
    public function syncOtherSites(?array $ids): void
    {
        if ($ids === null || ! self::hasOtherSites()) {
            return;
        }

        $ids = collect($ids)->filter(fn ($id) => filled($id))->map(fn ($id) => (int) $id)
            ->reject(fn (int $id) => $id === (int) $this->site_id)->unique()->values()->all();

        $this->otherSites()->sync($ids);
        $this->unsetRelation('otherSites');
    }

    /** Why the slot could not be released — a message the kiosk can show as-is. */
    public static function fingerprintConflictMessage(self $holder, string $fingerprintId): string
    {
        if ($holder->isPending()) {
            return "Fingerprint #{$fingerprintId} is already logging attendance for a pending worker ("
                 . $holder->name . '). Complete or remove them on the web first.';
        }

        return "Fingerprint #{$fingerprintId} is already assigned to " . $holder->name . '.';
    }

    /**
     * Strip attributes whose column the database does not have yet.
     *
     * A deploy can land new code before its migration has run — that is
     * exactly what happened here: the Confirm button on Register & Manage
     * started answering 500 with "Unknown column 'employment_type'", because
     * the code was writing a column the live database had not been given.
     *
     * Losing the employment type for one save is a far smaller failure than
     * refusing to save the worker at all. The worker is stored, the type
     * keeps its default, and it starts sticking the moment the column exists.
     */
    public static function withoutMissingColumns(array $attributes): array
    {
        $guarded = array_merge(
            ['employment_type', 'end_of_contract'],
            self::PROFILE_FIELDS,
            self::IDENTITY_FIELDS
        );

        foreach ($guarded as $column) {
            if (array_key_exists($column, $attributes) && ! self::tableHas($column)) {
                unset($attributes[$column]);
            }
        }

        return $attributes;
    }

    /** Cached for the request — one schema query at most, not one per save. */
    private static function tableHas(string $column): bool
    {
        static $seen = [];

        if (! array_key_exists($column, $seen)) {
            try {
                $seen[$column] = Schema::hasColumn('employees', $column);
            } catch (\Throwable $e) {
                // Treat as absent so a save still goes through — but say so.
                // Swallowing this silently once turned a missing import into
                // "the column is not there", and the type stopped saving with
                // nothing anywhere to explain why.
                Log::warning("Employee: cannot check column '{$column}' — " . $e->getMessage());
                $seen[$column] = false;
            }
        }

        return $seen[$column];
    }

    /** The address as one line, skipping the parts that were left blank. */
    public function getFullAddressAttribute(): string
    {
        return collect([
            $this->address_street,
            $this->address_barangay,
            $this->address_city,
            $this->address_province,
            $this->address_postal,
        ])->filter()->implode(', ');
    }

    /** Age in whole years, or null when no birth date is on file. */
    public function getAgeAttribute(): ?int
    {
        return $this->birth_date?->age;
    }

    /** The full name, composed from the parts when they are on file. */
    public static function composeName(?string $first, ?string $middle, ?string $last, ?string $suffix = null): string
    {
        return trim(preg_replace('/\s+/', ' ', implode(' ', array_filter([
            trim((string) $first),
            trim((string) $middle),
            trim((string) $last),
            trim((string) $suffix),
        ]))));
    }

    /** The suffix a name ends in, if it ends in one: "jr" and "Jr." both read as "Jr.". */
    public static function suffixOf(string $word): ?string
    {
        $bare = strtolower(rtrim($word, '.'));

        foreach (self::SUFFIXES as $suffix) {
            if (strtolower(rtrim($suffix, '.')) === $bare) {
                return $suffix;
            }
        }

        return null;
    }

    /**
     * Best-effort split of a single stored name into parts.
     *
     * Only used to pre-fill the edit form for workers registered before the
     * name was captured in pieces — the kiosk still creates workers with a
     * bare name. One word is a first name; two are first and last; anything
     * more puts the middle words in the middle. A trailing Jr., Sr., II… is
     * the suffix, not the last name. It will not always be right, which is
     * why the admin sees the result in editable fields rather than it being
     * written to the record behind their back.
     */
    public static function splitName(?string $name): array
    {
        $parts  = preg_split('/\s+/', trim((string) $name), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $suffix = count($parts) > 1 ? self::suffixOf(end($parts)) : null;
        if ($suffix) {
            array_pop($parts);
        }

        return ['name_suffix' => $suffix ?? ''] + match (count($parts)) {
            0       => ['first_name' => '', 'middle_name' => '', 'last_name' => ''],
            1       => ['first_name' => $parts[0], 'middle_name' => '', 'last_name' => ''],
            default => [
                'first_name'  => array_shift($parts),
                'last_name'   => array_pop($parts),
                'middle_name' => implode(' ', $parts),
            ],
        };
    }

    /**
     * Get the daily rate based on labor type or fallback to rate_per_hour * 8
     */
    public function getDailyRate()
    {
        if ($this->laborType) {
            return $this->laborType->daily_rate;
        }
        return $this->rate_per_hour * 8;
    }

    /**
     * Get the OT rate based on labor type or fallback to rate_per_hour * 1.25
     */
    public function getOTRate()
    {
        if ($this->laborType) {
            return $this->laborType->ot_rate;
        }
        return $this->rate_per_hour * 1.25 * 8;
    }
}
