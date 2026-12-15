<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Employee;
use App\Models\Attendance;
use App\Models\LaborType;
use App\Models\Project;
use App\Models\Kiosk;
use App\Models\Site;
use App\Models\Shift;
use App\Models\SystemSetting;
use App\Models\AuditLog;
use App\Models\EmployeeFingerprint;
use App\Support\KioskScan;
use App\Support\WorkSchedule;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;

class KioskController extends Controller
{
    /**
     * A TIME OUT this soon after the TIME IN is the sensor reading the
     * same finger twice, not a shift that lasted seconds.
     */
    private const DOUBLE_READ_SECONDS = 60;

    /** The mandatory rest between the two sessions of a day, in minutes. */
    public const REST_MINUTES = 60;

    /**
     * GPS attendance validation (anti-fraud). Returns null when the clock action
     * is allowed, or a ready-to-return rejection payload when it must be blocked.
     *
     * Designated location = the kiosk's assigned site coordinates (set by the
     * admin on the dashboard map). The kiosk's current position is taken from
     * the clock request's own lat/lng when present, otherwise the latest cached
     * GPS heartbeat. GPS off / no recent fix is rejected; being farther than the
     * configured radius is rejected. A kiosk with no designated coordinates, an
     * unresolvable kiosk, or the master switch off is left ungated.
     */
    /**
     * Where the kiosk is standing right now.
     *
     * Since 2026-09-28 the office sets it: System Settings → Kiosks → Kiosk
     * site. The kiosk has no site buttons any more, and a site_id it sends is
     * ignored — the kiosk's own row is the authority, so a device carried to
     * Site B records at Site B only once the office says so, and the geofence
     * measures against that site. Only a request from an unknown device falls
     * back to the site it names.
     */
    /**
     * System Settings → Kiosks → Unknown fingerprints: admins hear about a
     * finger the kiosk does not know, once a day for each. It no longer opens
     * a pending worker — see clock() for why that was taken out.
     */
    private function tellAdminsAboutUnknownFinger(string $fp, ?Kiosk $kiosk): void
    {
        if (! SystemSetting::current()->enabled('kiosk_unknown_alert')) {
            return;
        }

        $where = $kiosk ? ($kiosk->name ?: $kiosk->code) : 'a kiosk';
        $key   = 'kiosk_unknown_' . $fp . '_' . today()->toDateString();

        foreach (\App\Models\User::where('is_admin', true)->where('is_active', true)->get() as $admin) {
            \App\Notifications\KioskAlert::fireOnce($admin, 'kiosk_unknown', $key,
                'Unregistered fingerprint',
                "Fingerprint #{$fp} was scanned at {$where} but belongs to nobody. Add the worker on the web, then enrol the finger.");
        }
    }

    private function activeSite(Request $request, ?Kiosk $kiosk): ?Site
    {
        if ($kiosk) {
            return $kiosk->site;
        }

        return $request->filled('site_id') ? Site::find($request->site_id) : null;
    }

    /**
     * A worker records attendance only at a site they are assigned to: their
     * main site, or one of the other sites they also work at (2026-10-21).
     *
     * The kiosk stands at one site at a time (set on the web), and the
     * office decides who works where. A worker from Site A scanning at the
     * Site B kiosk is refused, and so is anyone at a kiosk no site is set for.
     * The worker is named in the answer, so the kiosk can say who was refused.
     */
    private function siteGate(Employee $employee, ?Site $site): ?array
    {
        if (! $site) {
            return [
                'success'  => false,
                'code'     => 'no_site',
                'message'  => 'This kiosk has no site yet. The office sets it in System Settings → Kiosks.',
                'employee' => $this->kioskEmployeePayload($employee),
            ];
        }

        if (! $employee->worksAt((int) $site->id)) {
            $home = collect([$employee->site?->name])->merge($employee->otherSiteList()->pluck('name'))->filter()
                ->join(', ', ' and ') ?: null;

            return [
                'success'  => false,
                'code'     => 'wrong_site',
                'message'  => $home
                    ? "{$employee->name} is assigned to {$home}, not {$site->name}. Attendance is recorded only at the assigned site."
                    : "{$employee->name} is not assigned to {$site->name}. Ask the office to set their site.",
                'site'     => $site->name,
                'home'     => $home,
                'employee' => $this->kioskEmployeePayload($employee),
            ];
        }

        return null;
    }

    /**
     * Sites the kiosk can switch between.
     *
     * The kiosk used to carry a hard-coded Site A / Site B toggle, so a new site
     * added on the web was unreachable until someone edited the Pi. Driving the
     * switcher off this list means adding a site on the web is all it takes.
     */
    public function getSites()
    {
        $sites = Site::orderBy('name')->get(['id', 'name', 'location', 'latitude', 'longitude', 'geofence_radius']);

        return response()->json([
            'success' => true,
            'sites'   => $sites->map(fn ($s) => [
                'id'        => $s->id,
                // Stable key for gps_tracker.py, which names sites by slug.
                'slug'      => \Illuminate\Support\Str::slug($s->name),
                'name'      => $s->name,
                'location'  => $s->location,
                'latitude'  => $s->latitude,
                'longitude' => $s->longitude,
                // Geofence radius in metres, so the tracker stops carrying its
                // own hard-coded copy of coordinates that drift out of step with
                // whatever the admin set on the dashboard map. Each site's own,
                // as set on the Sites page.
                'radius'    => $s->geofenceRadius(),
            ])->values(),
            'count'   => $sites->count(),
            // The office-wide figure, for a site that was never given one.
            'radius'  => (int) config('kiosk.geofence_radius'),
        ]);
    }

    /**
     * The site the operator just picked on the kiosk.
     *
     * The web used to learn about a move only on the next scan or GPS
     * heartbeat, so the map and Device Monitoring could still say Site A for a
     * kiosk already standing at Site B. The kiosk now reports the pick as it
     * is made, and shows whether the web took it.
     */
    public function setActiveSite(Request $request)
    {
        $request->validate([
            'kiosk_id'   => 'nullable',
            'kiosk_code' => 'nullable|string',
            'site_id'    => 'nullable',
            'site'       => 'nullable|string',
        ]);

        $kiosk = Kiosk::resolve($request->kiosk_id, $request->kiosk_code);

        if (! $kiosk) {
            return response()->json(['success' => false, 'message' => 'Unknown kiosk.'], 404);
        }

        // 2026-09-28: the office sets the site (System Settings → Kiosks), so
        // a pick sent from the device changes nothing. An older kiosk that
        // still sends one is answered with the site it is actually set to.
        return response()->json([
            'success' => true,
            'managed' => 'web',
            'kiosk'   => $kiosk->code,
            'site'    => $this->assignedSite($kiosk),
        ]);
    }

    private function locationGate(?Kiosk $kiosk, Request $request): ?array
    {
        // Off in System Settings → Kiosks when the kiosk's location is broken,
        // so the crew can still scan in. The site check (siteGate) still holds.
        if (! SystemSetting::current()->checksKioskLocation()) {
            return null;
        }
        if (! $kiosk) {
            return null; // can't identify the device → don't block existing flows
        }

        $site = $kiosk->site;
        if (! $site) {
            return null; // no site at all: siteGate() refuses it, by name
        }

        // A site with no location on the Sites page used to be let through
        // unchecked — so a kiosk anywhere could record for it. Now the kiosk
        // refuses until the office sets the location: "outside the radius"
        // cannot be told apart from "nobody said where the site is".
        $destLat = $site->latitude;
        $destLng = $site->longitude;
        if ($destLat === null || $destLng === null) {
            return [
                'success' => false,
                'code'    => 'no_site_location',
                'message' => "{$site->name} has no location on the Sites page yet, so the kiosk cannot check that it is on site. Set the location there first.",
            ];
        }

        // Current position: the coordinates sent with the scan, else the
        // kiosk's latest position. Real-time attendance only (RSC): the
        // position must be a live satellite fix. A kiosk whose GPS is offline,
        // has no fix (indoors, under a roof) or has gone quiet is refused —
        // its last known position is not used.
        $curLat = $request->input('lat');
        $curLng = $request->input('lng');

        if ($curLat === null || $curLng === null) {
            $fix = \App\Support\KioskStatus::of($kiosk)['fix']
                ?? ($request->kiosk_id ? Cache::get('kiosk_location_' . $request->kiosk_id) : null);

            if ($fix && ($fix['lat'] ?? null) !== null && ($fix['lng'] ?? null) !== null) {
                $maxAge = (int) (config('kiosk.location_max_age') ?: config('kiosk.offline_after'));
                $live   = ($fix['status'] ?? null) === 'fix'
                    && isset($fix['last_seen'])
                    && Carbon::parse($fix['last_seen'])->diffInSeconds(now()) <= $maxAge;

                if (! $live) {
                    return [
                        'success' => false,
                        'code'    => 'gps_offline',
                        'message' => "The kiosk's GPS has no live satellite fix, so attendance cannot be recorded right now.",
                    ];
                }

                $curLat = $fix['lat'];
                $curLng = $fix['lng'];
            }
        }

        if ($curLat === null || $curLng === null) {
            return [
                'success' => false,
                'code'    => 'no_gps',
                'message' => 'The kiosk has never reported its location, so attendance cannot be accepted. Turn the GPS on and try again.',
            ];
        }

        $distance = $this->haversineMeters((float) $curLat, (float) $curLng, (float) $destLat, (float) $destLng);
        $radius   = $site->geofenceRadius();

        if ($distance > $radius) {
            return [
                'success'    => false,
                'code'       => 'outside_location',
                'message'    => 'The kiosk is ' . number_format($distance) . ' m from ' . $site->name
                                . ' (limit ' . $radius . ' m), so attendance cannot be accepted.',
                'distance_m' => round($distance, 1),
                'last_known' => false,
            ];
        }

        return null; // within the designated location → allowed
    }

    /** Great-circle distance in metres. */
    private function haversineMeters(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $earth = 6_371_000;
        $dLat  = deg2rad($lat2 - $lat1);
        $dLon  = deg2rad($lon2 - $lon1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLon / 2) ** 2;

        return $earth * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }

    /**
     * Get all labor types for position dropdown
     */
    /**
     * The workforce this kiosk should show, and who still needs a finger.
     *
     * The kiosk used to be where a worker typed their own name, position and
     * site — on a touchscreen, standing on a site, with the office having no
     * say until an admin approved it afterwards. The details belong where the
     * office already keeps them, so this turns the kiosk around: the admin
     * enters the worker on the web, and the kiosk only collects the one thing
     * a browser cannot — the fingerprint.
     *
     * Scoped to where the device is standing, so a kiosk at Site C lists the
     * people working at Site C, as their main site or one of their others.
     * Those still missing a finger come first, because they are the only rows
     * anyone needs to act on.
     */
    public function roster(Request $request)
    {
        $kiosk = Kiosk::resolve($request->kiosk_id, $request->kiosk_code);
        $site  = $this->activeSite($request, $kiosk);

        $employees = Employee::with(Employee::hasExtraFingers() ? ['laborType', 'shift', 'extraFingerprints'] : ['laborType', 'shift'])
            ->whereIn('status', [Employee::STATUS_ACTIVE, Employee::STATUS_PENDING])
            ->when($site, fn ($q) => $q->atSite($site->id))
            ->orderBy('name')
            ->get();

        $required = (int) config('kiosk.fingers_required', 2);
        $max      = max($required, (int) config('kiosk.fingers_max', 3));

        $rows = $employees->map(function (Employee $e) use ($max) {
            $enrolled = ! empty($e->fingerprint_id);
            $slots    = $e->fingerprintSlots();
            $required = $e->fingersRequired();

            return [
                'id'               => $e->id,
                'name'             => $e->name,
                'position'         => $e->position ?: ($e->laborType->name ?? 'Worker'),
                'shift'            => $this->shiftPayload($e),
                'fingerprint_id'   => $e->fingerprint_id,
                // Every finger on file, and how many the office asks for. A
                // worker stays on the kiosk's ENROLL list until `complete`.
                'fingerprint_ids'  => $slots,
                'fingers'          => count($slots),
                'fingers_required' => $required,
                'fingers_max'      => $max,
                'complete'         => count($slots) >= $required,
                'enrolled'         => $enrolled,
                // What the kiosk puts on the badge. "Pending" here means the
                // finger is missing — not the admin-approval status, which the
                // worker standing at the kiosk has no way to act on.
                'state'            => $enrolled ? 'enrolled' : 'pending',
                // Lets the kiosk mark a just-added name so the person holding
                // the tablet can see their new hire arrive without reloading.
                'added_at'         => optional($e->created_at)->toIso8601String(),
                'is_new'           => $e->created_at
                    && $e->created_at->greaterThan(now()->subHours(24)),
            ];
        });

        // Needs-a-finger first, newest of those at the very top; everyone
        // already enrolled follows alphabetically.
        //
        // The order follows the actual job. Someone is standing at the kiosk
        // because a name was just added in the office, and that name is the one
        // they are looking for — putting it under "A" in a fifty-row list makes
        // them hunt for the thing they came to do. The enrolled half is a
        // reference list instead, so alphabetical is right there.
        $sorted = $rows->sortBy([
            fn ($a, $b) => ($a['complete'] ? 1 : 0) <=> ($b['complete'] ? 1 : 0),
            fn ($a, $b) => $a['complete']
                ? strcasecmp($a['name'], $b['name'])
                : strcmp((string) $b['added_at'], (string) $a['added_at']),
        ])->values();

        return response()->json([
            'success'   => true,
            'site'      => $site ? ['id' => $site->id, 'name' => $site->name] : null,
            'employees' => $sorted,
            'counts'    => [
                'total'      => $sorted->count(),
                'pending'    => $sorted->where('enrolled', false)->count(),
                'enrolled'   => $sorted->where('enrolled', true)->count(),
                'incomplete' => $sorted->where('complete', false)->count(),
            ],
            'fingers_required' => $required,
        ]);
    }

    public function getLaborTypes()
    {
        $laborTypes = LaborType::select('id', 'name', 'daily_rate')->get()
            ->map(function ($lt) {
                return [
                    'id'          => $lt->id,
                    'name'        => $lt->name,
                    'daily_rate'  => $lt->daily_rate,
                    'hourly_rate' => $lt->getHourlyRate(),
                ];
            });

        return response()->json($laborTypes);
    }

    /**
     * Get all projects for registration dropdown
     */
    public function getProjects()
    {
        $projects = Project::select('id', 'name')
            ->orderBy('name')
            ->get();

        return response()->json([
            'success'  => true,
            'projects' => $projects
        ]);
    }

    /**
     * Get all employees for dropdown
     */
    public function getEmployees()
    {
        $employees = Employee::select('id', 'name')->get();

        return response()->json($employees);
    }

    /**
     * Register new employee from kiosk
     */
    public function registerEmployee(Request $request)
    {
        // Accept BOTH the structured payload (labor_type_id / project_id) and the
        // kiosk UI's simpler payload (position name + project name).
        $request->validate([
            'name'          => 'required|string|max:255',
            'labor_type_id' => 'nullable|exists:labor_types,id',
            'position'      => 'nullable|string|max:255',
            'project_id'    => 'nullable|exists:projects,id',
            'project'       => 'nullable|string|max:255',
            'kiosk_id'      => 'nullable',
            'kiosk_code'    => 'nullable|string',
            'site_id'       => 'nullable|exists:sites,id',
            'fingerprint_id'=> 'nullable|string',
        ]);

        $kiosk = Kiosk::resolve($request->kiosk_id, $request->kiosk_code);

        // Keep the slot the kiosk just enrolled. Dropping it used to leave the
        // worker unable to clock in, and now that the sensor syncs against
        // active-fingerprints it would also get wiped off the R307 within a
        // minute as an orphan.
        $fp = null;

        // A pending row already holding this finger is this same worker, met
        // earlier by the scan loop. Fill it in instead of creating a second.
        $adopt = null;

        if ($request->filled('fingerprint_id')) {
            $fp     = (string) $request->fingerprint_id;
            $adopt  = Employee::pendingHolderOf($fp);

            if (! $adopt && $holder = Employee::releaseFingerprint($fp)) {
                return response()->json([
                    'success' => false,
                    'message' => Employee::fingerprintConflictMessage($holder, $fp),
                ]);
            }
        }

        // Resolve labor type from an explicit id, otherwise by matching the
        // position name to an existing labor type (so its rate is applied).
        $laborType = null;
        if ($request->filled('labor_type_id')) {
            $laborType = LaborType::find($request->labor_type_id);
        } elseif ($request->filled('position')) {
            $laborType = LaborType::whereRaw('LOWER(name) = ?', [strtolower(trim($request->position))])->first();
        }

        $position   = $laborType?->name ?? ($request->position ?: 'Worker');
        $hourlyRate = $laborType ? $laborType->getHourlyRate() : 0;

        // The kiosk's REGISTER form sends the chosen site by name in `project`
        // (its "PROJECT / SITE" field). A name that matches a real site IS a
        // site: recording it as a project created a shadow "Site B" row in the
        // projects table while employees.site_id — the column the whole web
        // reads — stayed on whatever site the device happened to sit at. The
        // worker picked Site B and the system showed Site A.
        $namedSite = $request->filled('project')
            ? Site::whereRaw('LOWER(name) = ?', [strtolower(trim($request->project))])->first()
            : null;

        // Explicit site_id wins, then the site named in the form, then wherever
        // the device is standing.
        $employeeSite = $request->filled('site_id')
            ? Site::find($request->site_id)
            : ($namedSite ?: $kiosk?->site);

        // Only a name that is NOT one of our sites is a genuine project.
        $projectId = $request->project_id;
        if (!$projectId && $request->filled('project') && !$namedSite) {
            $projectId = Project::firstOrCreate(['name' => trim($request->project)])->id;
        }

        $attributes = [
            'name'          => $request->name,
            'labor_type_id' => $laborType?->id,
            'position'      => $position,
            'rate_per_hour' => $hourlyRate,
            'project_id'    => $projectId,
            'kiosk_id'      => $kiosk?->id,
            'site_id'       => $employeeSite?->id,
            'fingerprint_id'=> $fp,
            // A worker the kiosk enrols starts on the day crew rather than on no
            // crew at all; the office moves them across on the employee list.
            'shift_id'      => Shift::defaultForNewHire(),
            // Kiosk registrations wait for admin acceptance before joining the
            // active workforce — the admin Accepts or Rejects them on the
            // Register & Manage page.
            'status'        => Employee::STATUS_PENDING,
        ];

        if ($adopt) {
            $adopt->fill($attributes)->save();
            $employee = $adopt->refresh();
        } else {
            $employee = Employee::create($attributes);
        }

        return response()->json([
            'success'  => true,
            'message'  => $employee->name . ' submitted — awaiting admin approval.',
            'employee' => [
                'id'           => $employee->id,
                'name'         => $employee->name,
                'position'     => $employee->position,
                'rate_per_hour'=> $employee->rate_per_hour,
                'fingerprint_id'=> $employee->fingerprint_id,
            ]
        ]);
    }

    /**
     * Get system settings and labor types for biometric display
     */
    public function getSettings(Request $request)
    {
        $this->noteSettingsRead($request);

        $kiosk = Kiosk::resolve($request->kiosk_id, $request->kiosk_code);
        $this->noteScreen($request, $kiosk);

        return response()->json($this->settingsAnswer((string) $request->query('v'), $kiosk));
    }

    /** The site the office set this kiosk to, as the kiosk shows it. */
    public function assignedSite(?Kiosk $kiosk): ?array
    {
        $site = $kiosk?->site;

        return $site ? [
            'id'       => $site->id,
            'name'     => $site->name,
            'slug'     => \Illuminate\Support\Str::slug($site->name),
            'location' => $site->location,
        ] : null;
    }

    /**
     * What /settings answers, for a kiosk that holds version $v. Shared with
     * the kiosk monitor in System Settings, which reads the same settings
     * without being counted as the kiosk checking in.
     */
    /** Changes whenever a site the kiosk shows is added, removed or edited. */
    private function sitesVersion(): string
    {
        $sites = Site::orderBy('id')->get(['id', 'name', 'location', 'latitude', 'longitude', 'geofence_radius']);

        return substr(sha1($sites->map(fn (Site $s) => [$s->id, $s->name, $s->location, $s->latitude, $s->longitude, $s->geofenceRadius()])->toJson()), 0, 12);
    }

    public function settingsAnswer(string $v = '', ?Kiosk $kiosk = null): array
    {
        $system = SystemSetting::current();

        // How the kiosk records a scan, and the hours of every shift. The
        // kiosk asks every few seconds, so a change saved on the web reaches
        // it almost at once — nobody touches the Pi.
        $attendance = [
            'mode'                 => $system->kioskMode(),
            // No duplicate-scan setting since 2026-09-27 (one time in and one
            // time out per session instead). Still sent, as 0, so a kiosk
            // that reads it does not fall back to a guard of its own.
            'repeat_guard_seconds' => 0,
            'idle_return_seconds'  => (int) ($system->kiosk_idle_return_seconds ?? 60),
            'shifts'               => Shift::query()->orderBy('crosses_midnight')->orderBy('id')->get()
                ->filter(fn (Shift $s) => $s->hasSchedule())
                ->map(fn (Shift $s) => $this->kioskShift($s))
                ->values()
                ->all(),
        ];

        // A fingerprint of all of that. The kiosk sends back the one it holds;
        // while nothing has changed the answer is a few bytes, so asking often
        // costs next to nothing.
        $version = substr(sha1(json_encode($attendance)), 0, 16);

        // The office's clock, on every answer. A Pi has no clock battery: one
        // that boots without signal can be hours off, and the kiosk decides
        // AM / PM and whether TIME IN is open from the time. It sets its own
        // clock by this one instead.
        $clock = ['server_time' => now()->getTimestampMs(), 'tz_offset' => now()->utcOffset(),
                  // A fingerprint of the site list. A site added, renamed or
                  // moved on the web changes it, and the kiosk re-reads its
                  // sites at once instead of on its five-minute refresh.
                  'sites_v' => $this->sitesVersion(),
                  // The site the office set this kiosk to (System Settings →
                  // Kiosks). On every answer, so a switch reaches the kiosk
                  // within one question.
                  'site'    => $this->assignedSite($kiosk),
                  // The web's build: a kiosk on an older one reloads itself.
                  'build'   => KioskAppController::build()];

        if ($v === $version) {
            return ['success' => true, 'same' => true, 'v' => $version] + $clock;
        }

        return $clock + [
            'success'     => true,
            'v'           => $version,
            'labor_types' => LaborType::select('id', 'name', 'daily_rate')->get(),
            'attendance'  => $attendance,
        ];
    }

    /**
     * Remember when each kiosk last asked, so System Settings → Kiosk can say
     * whether a change has reached it yet.
     *
     * Written at most every 30 seconds: the kiosk asks every few, and a write
     * each time would be a database write every few seconds for no gain.
     */
    private function noteSettingsRead(Request $request): void
    {
        $kiosk = Kiosk::resolve($request->kiosk_id, $request->kiosk_code);
        if (! $kiosk) {
            return;
        }

        $read = $kiosk->settingsReadAt();
        if ($read === null || $read->lt(now()->subSeconds(30))) {
            Cache::put(Kiosk::SETTINGS_READ_KEY . $kiosk->code, now()->toIso8601String(), now()->addDays(30));
        }
    }

    /** Where the kiosk's own screen is, for Device Monitoring to follow. */
    public const SCREEN_KEY = 'kiosk_screen_';

    /**
     * What the kiosk is showing right now — the tab, and who is using it —
     * sent with every settings question and straight after each tap. Device
     * Monitoring's copy of the screen follows it, so the office sees the
     * kiosk move as the worker taps. Names only: a worker's DTR and the words
     * of a complaint never leave the kiosk this way.
     */
    private function noteScreen(Request $request, ?Kiosk $kiosk): void
    {
        $tab = (string) $request->query('tab', '');
        if (! $kiosk || ! in_array($tab, ['attendance', 'dtr', 'report', 'register'], true)) {
            return;
        }

        $view = json_decode((string) $request->query('view', ''), true);
        $view = is_array($view) ? $view : [];
        $text = fn ($v, $n = 80) => is_string($v) && $v !== '' ? mb_substr(strip_tags($v), 0, $n) : null;

        Cache::put(self::SCREEN_KEY . $kiosk->id, [
            'tab'   => $tab,
            'who'   => $text($view['who'] ?? null),
            'step'  => $text($view['step'] ?? null, 40),
            'armed' => in_array($view['armed'] ?? null, ['time_in', 'time_out'], true) ? $view['armed'] : null,
            'week'  => (int) ($view['week'] ?? 0) === 1 ? 1 : 0,
            // How the screen looks: light or dark, and whether the tab dock is up.
            'theme' => ($view['theme'] ?? null) === 'light' ? 'light' : 'dark',
            'dock'  => (int) ($view['dock'] ?? 1) === 0 ? 0 : 1,
            'at'    => now()->toIso8601String(),
        ], now()->addMinutes(10));
    }

    /** A shift's day as the kiosk draws it, in 24-hour "H:i" times. */
    private function kioskShift(Shift $shift): array
    {
        $s   = $shift->schedule();
        $day = '2026-01-05';
        $w   = WorkSchedule::windows($s, $day);
        $hm  = fn (Carbon $at) => $at->format('H:i');

        return [
            'id'       => $shift->id,
            'name'     => $shift->name,
            'night'    => (bool) $shift->crosses_midnight,
            'opens'    => $hm($w['AM'][0]->copy()->subMinutes((int) $s['opens'])),
            'am_start' => $hm($w['AM'][0]),
            'am_end'   => $hm($w['AM'][1]),
            'pm_start' => $hm($w['PM'][0]),
            'pm_end'   => $hm($w['PM'][1]),
            'cut'      => $hm(WorkSchedule::lunchCut($s, $day)),
        ];
    }

    /**
     * Get employee by biometric/fingerprint ID
     */
    public function getEmployeeByBiometric(Request $request)
    {
        $request->validate([
            'fingerprint_id' => 'required|string',
        ]);

        $employee = Employee::findByFingerprint((string) $request->fingerprint_id);

        if (!$employee) {
            return response()->json([
                'success' => false,
                'message' => 'Employee not found with this fingerprint ID'
            ]);
        }

        $laborType = $employee->laborType;

        return response()->json([
            'success'  => true,
            'employee' => [
                'id'           => $employee->id,
                'name'         => $employee->name,
                'position'     => $employee->position,
                'rate_per_hour'=> $employee->rate_per_hour,
                'labor_type'   => $laborType ? [
                    'id'         => $laborType->id,
                    'name'       => $laborType->name,
                    'daily_rate' => $laborType->daily_rate,
                    'hourly_rate'=> $laborType->getHourlyRate(),
                ] : null,
            ]
        ]);
    }

    /**
     * Get all employees with their labor type and rate information
     */
    public function getEmployeesWithDetails()
    {
        $employees = Employee::with(['laborType', 'shift'])->get()->map(function ($emp) {
            return [
                'id'           => $emp->id,
                'name'         => $emp->name,
                'position'     => $emp->position,
                'rate_per_hour'=> $emp->rate_per_hour,
                'fingerprint_id'=> $emp->fingerprint_id,
                'shift'        => $this->shiftPayload($emp),
                'labor_type'   => $emp->laborType ? [
                    'id'         => $emp->laborType->id,
                    'name'       => $emp->laborType->name,
                    'daily_rate' => $emp->laborType->daily_rate,
                    'hourly_rate'=> $emp->laborType->getHourlyRate(),
                ] : null,
            ];
        });

        return response()->json($employees);
    }

    /**
     * Record attendance (time_in / time_out)
     */
    public function attendance(Request $request)
    {
        $request->validate([
            'employee_id' => 'required|exists:employees,id',
            // 'auto' is a kiosk without buttons: the web decides IN or OUT.
            'type'        => 'required|in:time_in,time_out,auto',
            'kiosk_id'    => 'nullable',
            'kiosk_code'  => 'nullable|string',
            'site_id'     => 'nullable|exists:sites,id',
            'lat'         => 'nullable|numeric|between:-90,90',
            'lng'         => 'nullable|numeric|between:-180,180',
            'scan_token'  => 'nullable|string|max:64',
        ]);

        // Real-time attendance only: the record must come from a finger read
        // at a kiosk moments ago, for this same worker. A request made by hand
        // with somebody's employee id records nothing (config kiosk.device_key).
        if (KioskScan::enforced() && ! KioskScan::consume($request->input('scan_token'), (int) $request->employee_id)) {
            return response()->json([
                'success' => false,
                'code'    => 'stale_scan',
                'message' => 'The scan is no longer valid. Scan your finger again.',
            ]);
        }

        $kiosk = Kiosk::resolve($request->kiosk_id, $request->kiosk_code);
        $site  = $this->activeSite($request, $kiosk);

        // Anti-fraud GPS gate (same rule as /clock) when the kiosk identifies itself.
        if ($gate = $this->locationGate($kiosk, $request)) {
            return response()->json($gate);
        }

        $employee = Employee::with('shift')->findOrFail($request->employee_id);

        if ($refused = $this->siteGate($employee, $site)) {
            return response()->json($refused);
        }

        $now      = Carbon::now()->setTimezone('Asia/Manila');

        $type = $request->type;
        if ($type === 'auto') {
            $type = $this->resolveAuto($employee, $now);
            if (is_array($type)) {
                return response()->json($type);
            }
        }

        $result = $this->recordClock($employee, $type, $site, $kiosk, $now);

        return response()->json($request->type === 'auto' ? $result + ['auto' => true] : $result);
    }

    /**
     * Record a TIME IN or TIME OUT for one worker, by the rules of their shift.
     *
     * The one place the kiosk writes attendance from — /attendance and /clock
     * both land here, so the two can never disagree:
     *
     *   • TIME IN is open only around the worker's own shift: a day-shift worker
     *     cannot clock in at night. TIME OUT is always accepted, so the rule can
     *     never keep somebody "on site".
     *   • One TIME IN and one TIME OUT per session (Michael, 2026-09-27). Once
     *     a session has both, the kiosk refuses anything more for it — the
     *     office corrects a mistaken time-out on the Attendance page. It used to
     *     open a second stretch, and before that it overwrote the first one.
     *   • A second read of the same finger within a minute of a TIME IN or a
     *     TIME OUT records nothing: the sensor read twice, nobody came back.
     *   • TIME IN while a stretch from an earlier session is still open closes
     *     that one at its session's end, marked AUTO for the office to review.
     *     A worker who forgot to clock out at lunch used to be refused all
     *     afternoon ("Already timed in for the PM session").
     */
    private function recordClock(Employee $employee, string $type, ?Site $site, ?Kiosk $kiosk, Carbon $now): array
    {
        $shift = Shift::forEmployee($employee);
        $sched = $shift && $shift->hasSchedule() ? $shift->schedule() : null;
        $who   = $this->kioskEmployeePayload($employee);

        // A pending registration is a name waiting for a finger, not a member
        // of the workforce — and the kiosk's own sign-up creates one holding a
        // fingerprint, so "we recognise this finger" was never the same
        // question as "this person is registered". Until registration is
        // finished they are outside attendance and payroll, which has to mean
        // no day can be opened for them here either.
        if ($employee->isPending()) {
            return [
                'success'  => false,
                'code'     => 'not_registered',
                'employee' => $who,
                'message'  => $employee->name . ' is not registered yet. Enrol their '
                            . 'fingerprint at the kiosk, then they can time in.',
            ];
        }

        Attendance::closeStale($employee->id, $now);
        $open = Attendance::openRow($employee->id, $now);

        // ── TIME OUT ─────────────────────────────────────────────────────────
        if ($type === 'time_out') {
            if (! $open) {
                return [
                    'success'  => false,
                    'code'     => 'no_open',
                    'employee' => $who,
                    'message'  => 'No open time in to close. If you forgot to time in, ask the office.',
                ];
            }

            // A finger held a moment too long reads twice, and the second read
            // closed the day the first one opened. That left a whole shift
            // recorded as a few seconds — worth no hours, but counted as a
            // clock-in of its own on every screen that lists them, which is
            // how one worker came to have three sign-ins for one night.
            $openedAt = WorkSchedule::moment($open->time_in, (string) $open->date);

            if ($openedAt->diffInSeconds($now, true) < self::DOUBLE_READ_SECONDS) {
                return [
                    'success'  => false,
                    'code'     => 'just_timed_in',
                    'employee' => $who,
                    'since'    => WorkSchedule::label($openedAt),
                    'message'  => 'Timed in a moment ago, at ' . WorkSchedule::label($openedAt)
                                . '. Press TIME OUT again when you are leaving.',
                ];
            }

            $open->time_out = $now;
            $open->save();

            // In at the start and out at the end, nothing at the break: the
            // office is asked whether it was worked straight through.
            $open->flagIfBreakUnscanned();

            $payload = [
                'success'       => true,
                'type'          => 'time_out',
                'session'       => $open->session,
                'session_label' => $shift?->sessionLabel($open->session) ?? "{$open->session} SESSION",
                'employee'      => $who,
                'message'       => 'Time-out recorded.',
                'attendance'    => $this->attendancePayload($open),
            ];

            if ($sched) {
                // Whole minutes, as payroll counts them.
                $in    = WorkSchedule::moment($open->time_in, (string) $open->date)->startOfMinute();
                $day   = WorkSchedule::shiftDayFor($sched, $in);

                // What the morning already took, so a worker back from lunch
                // is not offered a second day's worth of regular hours.
                $used  = Attendance::regularMinutesUsed($employee->id, $day, $sched, $open->id);

                // Inside the grace period the pay runs from the session's
                // start — unless an earlier stretch already opened it.
                $session = WorkSchedule::sessionOf($sched, $open->session, $in);
                $first   = ! Attendance::where('employee_id', $employee->id)
                    ->whereKeyNot($open->id)
                    ->whereDate('date', $day)
                    ->where('session', $session)
                    ->where('time_in', '<', $open->time_in)
                    ->exists();

                $from  = WorkSchedule::paidFrom($sched, $in, $day, $session, $first);
                $split = WorkSchedule::split($sched, $from, $now->copy()->startOfMinute(), $day, $used);

                // Only somebody the office allows to take overtime is told
                // they have some: for anybody else payroll does not record it.
                if ($split['ot'] > 0 && \App\Support\OvertimePermission::load()->allowedOn((int) $employee->id, $day)) {
                    // Where the overtime began, which is no longer always the
                    // end of the shift: a day that buys eight of its eleven
                    // hours turns over in the middle of the afternoon.
                    $otFrom = WorkSchedule::overtimeStart($split)
                        ?? WorkSchedule::sessionEnd($sched, 'PM', $day);

                    $payload['ot_hours'] = round($split['ot'], 2);
                    $payload['ot_from']  = WorkSchedule::label($otFrom);
                    $payload['ot_to']    = WorkSchedule::label($now);
                }
            }

            return $payload;
        }

        // ── TIME IN ──────────────────────────────────────────────────────────
        if ($sched && ! WorkSchedule::acceptsTimeInAt($sched, $now)) {
            [$opens, $closes] = $shift->timeInWindowLabels($now);

            return [
                'success'  => false,
                'code'     => 'wrong_shift',
                'employee' => $who,
                'shift'    => $shift->name,
                'opens'    => $opens,
                'closes'   => $closes,
                'message'  => "{$employee->name} is on the {$shift->name} shift. TIME IN is open {$opens}–{$closes}.",
            ];
        }

        $session    = $sched ? WorkSchedule::sessionAt($sched, $now) : ($now->hour < 12 ? 'AM' : 'PM');
        $shiftDay   = $sched ? WorkSchedule::shiftDayFor($sched, $now) : $now->toDateString();
        $autoClosed = null;

        if ($open) {
            $openIn      = WorkSchedule::moment($open->time_in, (string) $open->date);
            $openSession = in_array($open->session, ['AM', 'PM'], true) ? $open->session : null;
            $sameStretch = ! $sched
                || (WorkSchedule::shiftDayFor($sched, $openIn) === $shiftDay && $openSession === $session);

            if ($sameStretch) {
                return [
                    'success'  => false,
                    'code'     => 'already_in',
                    'employee' => $who,
                    'since'    => WorkSchedule::label($openIn),
                    'message'  => 'Already timed in since ' . WorkSchedule::label($openIn) . '. To leave, press TIME OUT.',
                ];
            }
        }

        // The same finger read twice as somebody times out. At lunch the second
        // read would otherwise open the afternoon at 12:02, and the real 1:00 PM
        // scan would then close it.
        if (($last = $this->lastPunch($employee->id, $now)) && $last[1] === 'time_out'
            && $last[0]->diffInSeconds($now, true) < self::DOUBLE_READ_SECONDS) {
            return [
                'success'  => false,
                'code'     => 'just_timed_out',
                'employee' => $who,
                'since'    => WorkSchedule::label($last[0]),
                'message'  => 'Timed out a moment ago, at ' . WorkSchedule::label($last[0]) . '. Nothing else was recorded.',
            ];
        }

        // One TIME IN and one TIME OUT per session.
        $label = $shift?->sessionLabel($session) ?? "{$session} SESSION";
        $done  = Attendance::where('employee_id', $employee->id)
            ->whereDate('date', $shiftDay)
            ->where('session', $session)
            ->whereNotNull('time_out')
            ->orderByDesc('time_out')
            ->first();

        if ($done) {
            $out = WorkSchedule::moment($done->time_out, (string) $done->date);

            return [
                'success'       => false,
                'code'          => 'session_done',
                'employee'      => $who,
                'session'       => $session,
                'session_label' => $label,
                'since'         => WorkSchedule::label($out),
                'message'       => 'The ' . $label . ' is done: timed out at ' . WorkSchedule::label($out)
                                 . '. Each session takes one time in and one time out. If this is a mistake, ask the office.',
            ];
        }

        // The mandatory rest (RSC 2026-11-17: "the workers must have mandatory
        // rest period (1 hour)"). Back for the second session before a full
        // hour has passed since the first one was timed out: nothing is
        // recorded, and the kiosk says when the worker may time in again.
        if ($session === 'PM') {
            $am = Attendance::where('employee_id', $employee->id)
                ->whereDate('date', $shiftDay)
                ->where('session', 'AM')
                ->whereNotNull('time_out')
                ->orderByDesc('time_out')
                ->first();
            if ($am) {
                $restFrom = WorkSchedule::moment($am->time_out, (string) $am->date);
                $restEnds = $restFrom->copy()->addMinutes(self::REST_MINUTES);
                if ($now->lessThan($restEnds)) {
                    return [
                        'success'   => false,
                        'code'      => 'rest_period',
                        'employee'  => $who,
                        'since'     => WorkSchedule::label($restFrom),
                        'until'     => WorkSchedule::label($restEnds),
                        'left'      => (int) ceil($now->diffInSeconds($restEnds, true) / 60),
                        'message'   => 'Rest period: 1 hour. You timed out at ' . WorkSchedule::label($restFrom)
                                     . '. You can time in again at ' . WorkSchedule::label($restEnds) . '.',
                    ];
                }
            }
        }

        if ($open) {
            $openIn      = WorkSchedule::moment($open->time_in, (string) $open->date);
            $openSession = in_array($open->session, ['AM', 'PM'], true) ? $open->session : null;
            $openDay     = WorkSchedule::shiftDayFor($sched, $openIn);
            $end         = WorkSchedule::sessionEnd($sched, $openSession ?? WorkSchedule::sessionAt($sched, $openIn), $openDay);
            $closeAt     = $end->lessThan($now) ? $end : $now->copy();

            $open->autoClose($closeAt, 'Timed in for the next session without timing out');
            $autoClosed = ['session' => $open->session, 'at' => WorkSchedule::label($closeAt)];
        }

        $row = Attendance::create([
            'employee_id' => $employee->id,
            'shift_id'    => $shift?->id,
            'site_id'     => $site?->id,
            'kiosk_id'    => $kiosk?->id,
            'date'        => $shiftDay,
            'session'     => $session,
            'time_in'     => $now,
        ]);

        // Back for the second session: the morning's break was taken after all.
        if ($session === 'PM') {
            Attendance::clearBreakFlag($employee->id, $shiftDay);
        }

        $payload = [
            'success'       => true,
            'type'          => 'time_in',
            'session'       => $session,
            'session_label' => $label,
            'employee'      => $who,
            'message'       => 'Time-in recorded.',
            'attendance'    => $this->attendancePayload($row),
        ];

        if ($autoClosed) {
            $payload['auto_closed'] = $autoClosed;
        }

        if ($sched) {
            $starts = WorkSchedule::sessionStart($sched, $session, $shiftDay);
            if ($now->lessThan($starts)) {
                $payload['paid_from'] = WorkSchedule::label($starts);
            }
        }

        return $payload;
    }

    /**
     * Turn a scan from a kiosk without buttons into TIME IN or TIME OUT.
     *
     * Returns the type to record, or a ready answer when nothing should be
     * recorded: the kiosk is set to buttons, or this is the same worker
     * scanning again within the repeat guard.
     */
    private function resolveAuto(Employee $employee, Carbon $now): string|array
    {
        $system = SystemSetting::current();
        $who    = $this->kioskEmployeePayload($employee);

        // The setting is the authority, not the kiosk: an old kiosk, or one
        // that has not read the change yet, cannot record in the wrong mode.
        if ($system->kioskMode() !== SystemSetting::KIOSK_AUTO) {
            return [
                'success'  => false,
                'code'     => 'mode_buttons',
                'mode'     => SystemSetting::KIOSK_BUTTONS,
                'employee' => $who,
                'message'  => 'This kiosk is set to use the TIME IN and TIME OUT buttons. Press one, then scan.',
            ];
        }

        // recordClock turns a pending registration away with its own answer.
        if ($employee->isPending()) {
            return 'time_in';
        }

        Attendance::closeStale($employee->id, $now);

        // No repeat guard of its own since 2026-09-27: recordClock allows one
        // time in and one time out per session, and turns away a second read
        // of the same finger within a minute either way.

        $open = Attendance::openRow($employee->id, $now);
        if (! $open) {
            return 'time_in';
        }

        $shift = Shift::forEmployee($employee);
        $sched = $shift && $shift->hasSchedule() ? $shift->schedule() : null;

        if (! $sched) {
            return 'time_out';
        }

        return WorkSchedule::autoAction($sched, $open->session, WorkSchedule::moment($open->time_in, (string) $open->date), $now);
    }

    /**
     * The worker's most recent punch in the last day: [moment, 'time_in'|'time_out'].
     * A time out the system filled in (AUTO) is a guess, not a punch, so it is left out.
     */
    private function lastPunch(int $employeeId, Carbon $now): ?array
    {
        $since = $now->copy()->subDay()->format('Y-m-d H:i:s');

        $in = Attendance::where('employee_id', $employeeId)
            ->where('time_in', '>=', $since)
            ->orderByDesc('time_in')
            ->first();

        $out = Attendance::where('employee_id', $employeeId)
            ->where('time_out', '>=', $since)
            ->where(fn ($q) => $q->whereNull('close_type')->orWhere('close_type', '!=', 'auto'))
            ->orderByDesc('time_out')
            ->first();

        $punches = [];
        if ($in) {
            $punches[] = [WorkSchedule::moment($in->time_in, (string) $in->date), 'time_in'];
        }
        if ($out) {
            $punches[] = [WorkSchedule::moment($out->time_out, (string) $out->date), 'time_out'];
        }

        usort($punches, fn ($a, $b) => $b[0] <=> $a[0]);

        return $punches[0] ?? null;
    }

    /** One attendance row as the kiosk shows it. */
    private function attendancePayload(Attendance $row): array
    {
        return [
            'id'          => $row->id,
            'employee_id' => $row->employee_id,
            'date'        => $row->date,
            'session'     => $row->session,
            'time_in'     => $row->time_in  ? Carbon::parse($row->time_in)->format('H:i:s')  : null,
            'time_out'    => $row->time_out ? Carbon::parse($row->time_out)->format('H:i:s') : null,
            'close_type'  => $row->close_type,
        ];
    }

    /**
     * Get attendance records with employee details
     * Used by OT / Night Diff tab
     */
    public function getAttendanceRecords(Request $request)
    {
        $request->validate([
            'from' => 'required|date',
            'to'   => 'required|date|after_or_equal:from',
        ]);

        $query = Attendance::with('employee')
            ->whereBetween('date', [$request->from, $request->to])
            ->whereNotNull('time_in')
            ->whereNotNull('time_out')
            ->orderBy('date', 'asc');

        if ($request->filled('employee_id')) {
            $query->where('employee_id', $request->employee_id);
        }

        $records = $query->get()->map(function ($att) {
            return [
                'id'            => $att->id,
                'employee_id'   => $att->employee_id,
                'employee_name' => optional($att->employee)->name ?? '---',
                'position'      => optional($att->employee)->position ?? 'Worker',
                'rate_per_hour' => optional($att->employee)->rate_per_hour ?? 0,
                'date'          => $att->date,
                // Combine date + time for accurate OT/ND calculation
                'time_in'       => $att->date . ' ' . Carbon::parse($att->time_in)->format('H:i:s'),
                'time_out'      => $att->date . ' ' . Carbon::parse($att->time_out)->format('H:i:s'),
            ];
        });

        return response()->json([
            'success' => true,
            'records' => $records
        ]);
    }

    /**
     * Save fingerprint ID to employee (called by Python scanner after enrollment)
     */
    public function saveFingerprint(Request $request)
    {
        $request->validate([
            'employee_id'   => 'required|exists:employees,id',
            'fingerprint_id'=> 'required|string',
        ]);

        $employee = Employee::findOrFail($request->employee_id);
        $fp       = (string) $request->fingerprint_id;

        // A `unique` rule here would reject the slot whenever a removed or
        // archived worker still owned it — which is most of them, since the
        // unique index spans soft-deleted rows. Reclaim the slot instead, and
        // only refuse when someone who can actually clock in still holds it.
        if ($holder = Employee::releaseFingerprint($fp, $employee->id)) {
            return response()->json([
                'success' => false,
                'message' => Employee::fingerprintConflictMessage($holder, $fp),
            ]);
        }

        // A worker who already has a first finger: this is another finger
        // (RSC 2026-10-18 — several fingers per worker), kept beside it. The
        // first finger is never replaced from the kiosk.
        if ($employee->fingerprint_id && (string) $employee->fingerprint_id !== $fp && Employee::hasExtraFingers()) {
            $slots = $employee->fingerprintSlots();
            $max   = max((int) config('kiosk.fingers_required', 2), (int) config('kiosk.fingers_max', 3));

            if (! in_array($fp, $slots, true)) {
                if (count($slots) >= $max) {
                    return response()->json([
                        'success' => false,
                        'code'    => 'fingers_full',
                        'message' => "{$employee->name} already has {$max} fingers on file.",
                    ]);
                }

                EmployeeFingerprint::create(['employee_id' => $employee->id, 'slot' => $fp]);
                $slots[] = $fp;
            }

            // The office asked for another finger and now has it: the request
            // is answered, and the worker leaves the ENROLL list.
            // One new finger answers one request (up to three on file).
            $complete = count($slots) >= $employee->fingersRequired();
            if ($employee->extraFingerRequested()) {
                $employee->forceFill(['extra_finger_requested_at' => null])->save();
                $complete = true;
            }

            return response()->json([
                'success'         => true,
                'message'         => $employee->name . ' finger ' . count($slots) . ' saved at ID #' . $fp,
                'employee_id'     => $employee->id,
                'fingerprint_id'  => $fp,
                'fingerprint_ids' => $slots,
                'fingers'         => count($slots),
                'complete'        => $complete,
                'status'          => $employee->status,
                'activated'       => false,
            ]);
        }

        $employee->fingerprint_id = $fp;

        // Enrolment is what activates a worker registered on the web. They are
        // created pending precisely because nobody has read their finger yet;
        // this call is that moment, so they join the workforce here.
        //
        // Only a pending worker is promoted. An archived leaver re-enrolling a
        // finger must not quietly return to the active roster — bringing
        // someone back is an admin decision, made on Register & Manage.
        $activated = $employee->isPending();
        if ($activated) {
            $employee->status = Employee::STATUS_ACTIVE;
        }

        $employee->save();

        $slots = $employee->fingerprintSlots();

        return response()->json([
            'success'       => true,
            'message'       => $activated
                ? $employee->name . ' is now active — fingerprint enrolled at ID #' . $fp
                : $employee->name . ' fingerprint enrolled at ID #' . $fp,
            'employee_id'   => $employee->id,
            'fingerprint_id'=> $employee->fingerprint_id,
            'fingerprint_ids' => $slots,
            'fingers'       => count($slots),
            'complete'      => count($slots) >= $employee->fingersRequired(),
            'status'        => $employee->status,
            'activated'     => $activated,
        ]);
    }

    /**
     * Primary kiosk endpoint — clock in/out by fingerprint.
     *
     * The Site A kiosk only knows the fingerprint ID it scanned. This single
     * call:
     *   1. Resolves the kiosk (defaults to Site A) and stamps last_seen_at.
     *   2. Finds the employee by fingerprint — auto-creating a PENDING stub
     *      for an unknown fingerprint so it surfaces on the Register Employee
     *      page for the admin to complete.
     *   3. Records the time_in / time_out for the current AM/PM session.
     *
     * The attendance written here flows straight into Dashboard, Attendance and
     * Payroll because those modules read from the shared `attendances` table.
     */
    public function clock(Request $request)
    {
        $request->validate([
            'fingerprint_id' => 'required|string',
            'type'           => 'required|in:time_in,time_out,auto',
            'kiosk_id'       => 'nullable',
            'kiosk_code'     => 'nullable|string',
            'site_id'        => 'nullable|exists:sites,id',
            'lat'            => 'nullable|numeric|between:-90,90',
            'lng'            => 'nullable|numeric|between:-180,180',
        ]);

        $kiosk = Kiosk::resolve($request->kiosk_id, $request->kiosk_code);
        if ($kiosk) {
            $kiosk->forceFill(['last_seen_at' => now()])->save();
        }

        // Resolve the site BEFORE the gate so the geofence measures against the
        // site the operator switched to, not the one the device sat at last.
        $site = $this->activeSite($request, $kiosk);

        // Anti-fraud: reject before creating any employee/attendance if the kiosk
        // is outside its designated location or has no GPS fix.
        if ($gate = $this->locationGate($kiosk, $request)) {
            return response()->json($gate);
        }

        $fp = (string) $request->fingerprint_id;

        // Include soft-deleted so a previously removed worker who scans again is
        // restored rather than colliding on the unique fingerprint_id.
        $employee = Employee::findByFingerprint($fp, true);
        if ($employee && $employee->trashed()) {
            $employee->restore();
        }

        // An unknown finger used to open a pending "Unregistered Worker" here,
        // back when the kiosk was where a worker registered themselves and an
        // admin completed the row afterwards.
        //
        // Workers now start on the web and the kiosk only attaches a finger to
        // one, so inventing a person no longer leads anywhere — and it caused
        // real damage. Enrolling stores the template on the sensor a moment
        // before the browser reports it, and any read in that gap opened a
        // placeholder holding the slot. Attaching then quietly stripped that
        // placeholder and left it behind, nameless, beside the real worker.
        //
        // An unknown finger is now simply unknown.
        $isNew = false;
        if (!$employee) {
            $this->tellAdminsAboutUnknownFinger($fp, $kiosk);

            return response()->json([
                'success'   => false,
                'not_found' => true,
                'message'   => 'This fingerprint is not registered yet. '
                             . 'Add the worker on the web first, then enrol '
                             . 'their finger at the kiosk.',
            ]);
        }

        if (!$employee->kiosk_id && $kiosk) {
            // Trace an existing worker back to the kiosk that detected them.
            $employee->forceFill(['kiosk_id' => $kiosk->id])->save();
        }

        if ($refused = $this->siteGate($employee, $site)) {
            return response()->json($refused);
        }

        // Same rules as /attendance — the shift window, a fresh stretch after a
        // time-out, AUTO-closing a forgotten session — from the one method.
        $now  = Carbon::now()->setTimezone('Asia/Manila');
        $type = $request->type;
        if ($type === 'auto') {
            $type = $this->resolveAuto($employee->loadMissing('shift'), $now);
            if (is_array($type)) {
                return response()->json($type + ['is_new' => $isNew, 'pending' => $employee->isPending()]);
            }
        }

        $result = $this->recordClock($employee->loadMissing('shift'), $type, $site, $kiosk, $now);
        if ($request->type === 'auto') {
            $result['auto'] = true;
        }

        return response()->json($result + [
            'is_new'  => $isNew,
            'pending' => $employee->isPending(),
        ]);
    }

    /**
     * Pi kiosk endpoint — resolve a scanned fingerprint into an employee and
     * the NEXT attendance action (time_in / time_out).
     *
     * This endpoint does NOT write the attendance row: the kiosk UI records it
     * by calling POST /api/kiosk/attendance with the returned employee + type.
     * Keeping the write in one place avoids double-logging.
     *
     * Unknown fingerprints auto-create a PENDING worker (surfaces on the
     * Register & Manage page); soft-deleted workers are restored on re-scan.
     */
    public function scanAttendance(Request $request)
    {
        $request->validate([
            'fingerprint_id' => 'required|string',
            'kiosk_id'       => 'nullable',
            'kiosk_code'     => 'nullable|string',
            'site_id'        => 'nullable|exists:sites,id',
        ]);

        $kiosk = Kiosk::resolve($request->kiosk_id, $request->kiosk_code);
        if ($kiosk) {
            $kiosk->forceFill(['last_seen_at' => now()])->save();
        }

        $site = $this->activeSite($request, $kiosk);

        $fp = (string) $request->fingerprint_id;

        $employee = Employee::findByFingerprint($fp, true);
        if ($employee && $employee->trashed()) {
            $employee->restore();
        }

        // An unknown finger used to open a pending "Unregistered Worker" here,
        // back when the kiosk was where a worker registered themselves and an
        // admin completed the row afterwards.
        //
        // Workers now start on the web and the kiosk only attaches a finger to
        // one, so inventing a person no longer leads anywhere — and it caused
        // real damage. Enrolling stores the template on the sensor a moment
        // before the browser reports it, and any read in that gap opened a
        // placeholder holding the slot. Attaching then quietly stripped that
        // placeholder and left it behind, nameless, beside the real worker.
        //
        // An unknown finger is now simply unknown.
        $isNew = false;
        if (!$employee) {
            $this->tellAdminsAboutUnknownFinger($fp, $kiosk);

            return response()->json([
                'success'   => false,
                'not_found' => true,
                'message'   => 'This fingerprint is not registered yet. '
                             . 'Add the worker on the web first, then enrol '
                             . 'their finger at the kiosk.',
            ]);
        }

        // Proof of this scan, for the TIME IN / TIME OUT it leads to — and for
        // the worker's own DTR or a complaint, which still open when the
        // attendance itself is refused below. One token per finger read.
        $token = ['scan_token' => KioskScan::issue($employee, $kiosk)];

        // The worker belongs to another site, or the kiosk has none: refused
        // before the kiosk offers TIME IN at all.
        if ($refused = $this->siteGate($employee, $site)) {
            return response()->json($refused + $token);
        }

        // Outside the site's radius (or the site has no location): refused at
        // the scan, with the worker named, so TIME IN is never offered.
        if ($gate = $this->locationGate($kiosk, $request)) {
            return response()->json($gate + ['employee' => $this->kioskEmployeePayload($employee)] + $token);
        }

        if (!$employee->kiosk_id && $kiosk) {
            $employee->forceFill(['kiosk_id' => $kiosk->id])->save();
        }

        // Say so here rather than suggesting TIME IN and having the write
        // refuse it a moment later — the worker would see the kiosk offer
        // them a button and then turn them away for no stated reason.
        if ($employee->isPending()) {
            return response()->json([
                'success'  => false,
                'code'     => 'not_registered',
                'employee' => $this->kioskEmployeePayload($employee),
                'pending'  => true,
                'message'  => $employee->name . ' is not registered yet. Enrol their '
                            . 'fingerprint at the kiosk, then they can time in.',
            ] + $token);
        }

        // Suggest the next action — WITHOUT writing anything; /attendance does
        // the write. An open stretch suggests TIME OUT, none suggests TIME IN.
        //
        // This used to answer "already completed the AM session" once a session
        // had an in and an out, and a worker back from a mistaken time-out was
        // turned away. The kiosk's buttons now say what the worker means; the
        // suggestion is only what an older kiosk without buttons acts on.
        $now = Carbon::now()->setTimezone('Asia/Manila');
        Attendance::closeStale($employee->id, $now);

        $open    = Attendance::openRow($employee->id, $now);
        $shift   = Shift::forEmployee($employee);
        $sched   = $shift && $shift->hasSchedule() ? $shift->schedule() : null;
        $session = $open?->session
            ?? ($sched ? WorkSchedule::sessionAt($sched, $now) : ($now->hour < 12 ? 'AM' : 'PM'));

        return response()->json([
            'success'  => true,
            'type'     => $open ? 'time_out' : 'time_in',
            'session'  => $session,
            'session_label' => $shift?->sessionLabel($session) ?? "{$session} SESSION",
            'open'     => $open ? [
                'session' => $open->session,
                'since'   => WorkSchedule::label(WorkSchedule::moment($open->time_in, (string) $open->date)),
            ] : null,
            'message'  => $isNew ? 'New fingerprint detected — pending registration.' : 'Fingerprint recognized.',
            'is_new'   => $isNew,
            'pending'  => $employee->isPending(),
            'employee' => $this->kioskEmployeePayload($employee),
        ] + $token);
    }

    /**
     * Realtime "who is on site" board for the kiosk.
     *
     * Returns today's attendance grouped per employee with separate AM/PM
     * in/out, total hours, computed overtime (> 8h/day) and a live working flag.
     */
    public function todayAttendance(Request $request)
    {
        $kiosk = Kiosk::resolve($request->kiosk_id, $request->kiosk_code);
        $site  = $this->activeSite($request, $kiosk);
        $now   = Carbon::now()->setTimezone('Asia/Manila');
        $today = $now->format('Y-m-d');

        // What a day buys before overtime starts: the standard day less its
        // unpaid meal period, the same figure payroll divides by. This board
        // read a bare 8, so an office running nine hours with an hour of lunch
        // was shown overtime an hour before anybody had earned any.
        $sysDay = SystemSetting::current();
        $paidStandard = max(1.0, (float) $sysDay->standard_hours_per_day
                                 - (int) $sysDay->unpaid_break_minutes / 60);

        // Scope to where the device is standing. Without this the Site B board
        // listed everyone who clocked in anywhere today.
        //
        // Today's date alone is not the day the board has to show. A night
        // shift clocks in the evening before and is still on site at one in the
        // morning, on a row dated yesterday — under a plain date filter the
        // foreman's board went blank on exactly the crew still working. Rows
        // left open from yesterday are pulled in as well, within the same
        // window a shift can still be running.
        // A day nobody closed, closed now at the end of its session — so the
        // board stops showing somebody "working" hours after they went home.
        Attendance::closeStale(null, $now);

        // From this date the board counts hours the way payroll does: inside
        // the shift's sessions, with overtime after it ends.
        $rulesFrom = $sysDay->schedule_rules_from
            ? Carbon::parse($sysDay->schedule_rules_from)->toDateString()
            : null;

        $yesterday = $now->copy()->subDay()->toDateString();

        $rows = Attendance::with(['employee.shift', 'shift'])
            ->ofRegistered()
            ->whereNotNull('time_in')
            ->where(function ($q) use ($today, $yesterday, $now) {
                $q->whereIn('date', [$today, $yesterday])
                  ->orWhere(fn ($o) => $o->whereNull('time_out')
                                         ->where('time_in', '>=', $now->copy()->subHours(18)));
            })
            ->when($site, fn ($q) => $q->where('site_id', $site->id))
            ->orderBy('time_in')
            ->get()
            ->groupBy('employee_id');

        // Who may take overtime, read once for the whole board. The board
        // shows overtime only for them: for anybody else payroll does not
        // record it, and a figure here would promise pay that is not coming.
        $mayOvertime = \App\Support\OvertimePermission::load();

        $records = [];
        $moments = ['am_in' => [], 'pm_in' => [], 'out' => []];   // for the summary
        foreach ($rows as $empId => $recs) {
            $emp = $recs->first()->employee;
            if (!$emp) continue;

            $shift = Shift::forEmployee($emp);
            $sched = $shift && $shift->hasSchedule() ? $shift->schedule() : null;

            // Which rows are "today" for this worker: their current shift day —
            // a night crew's 3 AM still belongs to last evening's shift — plus
            // anything still open. Without a schedule, today's date as before.
            $shiftDay = $sched ? WorkSchedule::shiftDayFor($sched, $now) : $today;
            $recs = $recs->filter(function ($r) use ($sched, $shiftDay, $today, $now) {
                if (! $r->time_out) {
                    return WorkSchedule::moment($r->time_in, (string) $r->date)
                        ->greaterThanOrEqualTo($now->copy()->subHours(18));
                }
                return (string) $r->date === ($sched ? $shiftDay : $today);
            })->values();

            if ($recs->isEmpty()) continue;

            $scheduled = $sched && $rulesFrom && $shiftDay >= $rulesFrom;

            $amRows = $recs->where('session', 'AM')->values();
            $pmRows = $recs->where('session', 'PM')->values();
            $am     = $amRows->first();
            $pm     = $pmRows->first();
            $amLast = $amRows->last();
            $pmLast = $pmRows->last();

            // When the crew arrived, and when the last of them left.
            if ($am?->time_in) {
                $moments['am_in'][] = WorkSchedule::moment($am->time_in, (string) $am->date);
            }
            if ($pm?->time_in) {
                $moments['pm_in'][] = WorkSchedule::moment($pm->time_in, (string) $pm->date);
            }
            foreach ([$amLast, $pmLast] as $last) {
                if ($last?->time_out && $last->close_type !== 'auto') {
                    $moments['out'][] = WorkSchedule::moment($last->time_out, (string) $last->date);
                }
            }

            if ($scheduled) {
                $regular = $ot = 0.0;
                $working = false;
                $lastIn  = null;

                // The day's regular hours, spent once across its records
                // rather than offered afresh to each. Keyed by workday: the
                // rows here can span two of them.
                $usedByDay = [];

                $opened = [];   // sessions an earlier stretch already opened, by day

                // In time order, so each day's regular hours are spent by the
                // stretches that came first, and the first in each session is
                // the one the grace period forgives.
                foreach ($recs->sortBy(fn ($r) => (string) $r->time_in) as $r) {
                    // Whole minutes, as payroll counts them.
                    $in = WorkSchedule::moment($r->time_in, (string) $r->date)->startOfMinute();
                    if ($r->time_out) {
                        [, $out] = WorkSchedule::stretch($r->time_in, $r->time_out, (string) $r->date);
                    } else {
                        $working = true;
                        $lastIn  = $r->time_in;
                        $out     = $now->copy()->startOfMinute();
                    }
                    if ($out->lessThan($in)) {
                        $out = $in->copy();
                    }

                    $onDay    = (string) $r->date;
                    $session  = WorkSchedule::sessionOf($sched, $r->session, $in);
                    $from     = WorkSchedule::paidFrom($sched, $in, $onDay, $session, ! isset($opened[$onDay . '|' . $session]));
                    $opened[$onDay . '|' . $session] = true;

                    $split    = WorkSchedule::split($sched, $from, $out, $onDay, $usedByDay[$onDay] ?? 0);

                    $usedByDay[$onDay] = ($usedByDay[$onDay] ?? 0)
                                       + (int) round($split['regular'] * 60);

                    $regular += $split['regular'];
                    $ot      += $split['ot'];
                }

                if (! $mayOvertime->allowedOn((int) $empId, $shiftDay)) {
                    $ot = 0;
                }

                $records[] = $this->boardRow($emp, $empId, $shift, $am, $pm, $amLast, $pmLast, $amRows, $pmRows, $recs, [
                    'total_hours'    => round($regular, 2),
                    'overtime_hours' => round($ot, 2),
                    'ot_running'     => $working && $ot > 0,
                    'working'        => $working,
                    'since'          => $working ? $this->fmt12($lastIn) : null,
                    'scheduled'      => true,
                    'state'          => $this->boardState($sched, $shiftDay, $pm, $amLast, $working, $working && $ot > 0, $now),
                    'late_minutes'   => $this->lateMinutes($sched, $shiftDay, $am),
                ]);
                continue;
            }

            // A session still running counts up to now. It used to count as
            // nothing, so a worker who clocked in at 7am and was still on site
            // at 8pm showed zero hours and no overtime — the board could only
            // report overtime after they had already gone home, which is too
            // late for the foreman standing in front of it.
            $totalMin = 0;
            $working  = false;
            $lastIn   = null;

            foreach ($recs as $r) {
                if (! $r->time_in) {
                    continue;
                }

                // Whole minutes, as payroll counts them.
                $from = Carbon::parse($r->time_in)->startOfMinute();

                if ($r->time_out) {
                    $totalMin += abs($from->diffInMinutes(Carbon::parse($r->time_out)->startOfMinute()));
                } else {
                    $working = true;
                    $lastIn  = $r->time_in;
                    $totalMin += max(0, $from->diffInMinutes($now->copy()->startOfMinute(), false));
                }
            }

            $totalHours = round($totalMin / 60, 2);
            $overtime   = $mayOvertime->allowedOn((int) $empId, $shiftDay)
                ? max(0, round($totalHours - $paidStandard, 2))
                : 0;

            // Overtime being earned right now, as opposed to a finished day
            // that happened to run long. The board marks the two differently:
            // one is a number to record, the other is a decision to make.
            $otRunning = $working && $overtime > 0;

            $records[] = $this->boardRow($emp, $empId, $shift, $am, $pm, $amLast, $pmLast, $amRows, $pmRows, $recs, [
                'total_hours'    => $totalHours,
                'overtime_hours' => $overtime,
                'ot_running'     => $otRunning,
                'working'        => $working,
                'since'          => $working ? $this->fmt12($lastIn) : null,
                'state'          => $this->boardState($sched, $shiftDay, $pm, $amLast, $working, $otRunning, $now),
                'late_minutes'   => $this->lateMinutes($sched, $shiftDay, $am),
            ]);
        }

        // Currently-working first, then by name.
        usort($records, function ($a, $b) {
            if ($a['working'] !== $b['working']) return $b['working'] <=> $a['working'];
            return strcasecmp($a['name'], $b['name']);
        });

        return response()->json([
            'success'  => true,
            'date'     => $today,
            'kiosk'    => $kiosk?->name ?? 'Site A Kiosk',
            'working'  => collect($records)->where('working', true)->count(),
            'total'    => count($records),
            'overtime' => collect($records)->where('overtime_hours', '>', 0)->count(),
            // How many are ON overtime this minute — the number the foreman
            // can still act on.
            'ot_now'   => collect($records)->where('ot_running', true)->count(),
            // Every total the kiosk's SUMMARY tab shows, counted here so the
            // kiosk and the office can never disagree.
            'summary'  => $this->boardSummary($records, $moments),
            'records'  => $records,
        ]);
    }

    /**
     * Fingerprint slots the sensor should be holding (kiosk ↔ web two-way sync).
     *
     * The Pi polls this every ~60s and deletes any slot on the R307 that is not
     * in `fingerprint_ids` — so archiving or removing a worker on the web wipes
     * their finger from the sensor without anyone touching the kiosk.
     *
     * Who stays enrolled: every non-archived, non-deleted employee that has a
     * fingerprint_id. Pending workers count — the kiosk enrolled them, their
     * details just are not filled in yet, and dropping them would erase a finger
     * the admin has not reviewed. Archived and soft-deleted workers fall out.
     *
     * The list is deliberately NOT scoped to the calling kiosk: a superset is
     * harmless (a slot the sensor does not have is a no-op), while a too-narrow
     * list would make a kiosk delete fingers that are still valid.
     */
    public function activeFingerprints()
    {
        $employees = Employee::whereNotNull('fingerprint_id')
            ->where('status', '!=', Employee::STATUS_ARCHIVED)
            ->orderBy('name')
            ->get();

        // Sensor slot numbers. fingerprint_id is a string column, so drop any
        // non-numeric value rather than letting (int) cast it to slot 0.
        // The second and later fingers too: left out, the Pi's sync would wipe
        // them off the sensor a minute after they were enrolled.
        $extras = Employee::hasExtraFingers()
            ? EmployeeFingerprint::whereHas('employee', fn ($q) => $q->whereNull('deleted_at')
                    ->whereNotIn('status', [Employee::STATUS_ARCHIVED, Employee::STATUS_DELETED]))
                ->pluck('slot')
            : collect();

        $fingerprintIds = $employees
            ->pluck('fingerprint_id')
            ->merge($extras)
            ->filter(fn ($id) => is_numeric($id))
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        return response()->json([
            'success'         => true,
            'fingerprint_ids' => $fingerprintIds,                              // e.g. [1, 2, 5, 8]
            'employees'       => $employees->map(fn ($e) => $this->kioskEmployeePayload($e))->values(),
            'count'           => $employees->count(),
        ]);
    }

    /**
     * One worker's line on the board.
     *
     * AM/PM in is the first stretch's time in and AM/PM out the last stretch's
     * time out. A second stretch in the same session shows as a count, and an
     * AUTO close is flagged, so the foreman can tell a time nobody clocked from
     * one somebody did. Every stretch is listed for the detail view.
     */
    private function boardRow(Employee $emp, $empId, ?Shift $shift, $am, $pm, $amLast, $pmLast, $amRows, $pmRows, $recs, array $totals): array
    {
        return [
            'employee_id'  => $empId,
            'name'         => $emp->name,
            'position'     => $emp->position ?: 'Worker',
            'pending'      => $emp->isPending(),
            'shift'        => $this->shiftPayload($emp),
            'night'        => (bool) $shift?->crosses_midnight,
            'am_in'        => $this->fmt12($am?->time_in),
            'am_out'       => $this->fmt12($amLast?->time_out),
            'pm_in'        => $this->fmt12($pm?->time_in),
            'pm_out'       => $this->fmt12($pmLast?->time_out),
            'am_count'     => $amRows->count(),
            'pm_count'     => $pmRows->count(),
            'am_out_auto'  => $amLast?->close_type === 'auto',
            'pm_out_auto'  => $pmLast?->close_type === 'auto',
            'needs_review' => $recs->contains(fn ($r) => (bool) $r->needs_review),
            'entries'      => $recs->map(fn ($r) => [
                'session' => $r->session,
                'in'      => $this->fmt12($r->time_in),
                'out'     => $this->fmt12($r->time_out),
                'auto'    => $r->close_type === 'auto',
            ])->values()->all(),
            'status'       => $totals['working'] ? 'working' : 'done',
        ] + $totals + ['scheduled' => false];
    }

    /**
     * Where a worker stands this minute, in the board's words: working, ot
     * (working past the paid day), lunch, notback (the break is over and they
     * have not scanned back), or done.
     */
    private function boardState(?array $sched, string $shiftDay, $pm, $amLast, bool $working, bool $otRunning, Carbon $now): string
    {
        if ($working) {
            return $otRunning ? 'ot' : 'working';
        }

        if ($sched && $amLast?->time_out && ! $pm) {
            $w = WorkSchedule::windows($sched, $shiftDay);

            if ($now->lessThan($w['PM'][1])) {
                return $now->lessThan($w['PM'][0]) ? 'lunch' : 'notback';
            }
        }

        return 'done';
    }

    /** Minutes the morning's first time in came past the shift's start and grace; 0 when on time. */
    private function lateMinutes(?array $sched, string $shiftDay, $am): int
    {
        if (! $sched || ! $am?->time_in) {
            return 0;
        }

        $in    = WorkSchedule::moment($am->time_in, (string) $am->date)->startOfMinute();
        $start = WorkSchedule::sessionStart($sched, 'AM', $shiftDay);
        $late  = (int) $start->diffInMinutes($in, false);

        return $late > (int) ($sched['grace'] ?? 0) ? $late : 0;
    }

    /** The totals behind the kiosk's SUMMARY tab. */
    private function boardSummary(array $records, array $moments): array
    {
        $rows = collect($records);

        $span = function (array $list): ?array {
            if (! $list) {
                return null;
            }
            usort($list, fn ($a, $b) => $a <=> $b);

            return ['first' => WorkSchedule::label($list[0]), 'last' => WorkSchedule::label(end($list))];
        };

        $lastOut = null;
        foreach ($moments['out'] as $at) {
            if (! $lastOut || $at->greaterThan($lastOut)) {
                $lastOut = $at;
            }
        }

        return [
            'working'        => $rows->where('working', true)->count(),
            'on_site'        => $rows->count(),
            'on_lunch'       => $rows->whereIn('state', ['lunch', 'notback'])->count(),
            'not_back'       => $rows->where('state', 'notback')->count(),
            'done'           => $rows->where('state', 'done')->count(),
            'overtime'       => $rows->where('overtime_hours', '>', 0)->count(),
            'overtime_hours' => round((float) $rows->sum('overtime_hours'), 2),
            'ot_now'         => $rows->where('ot_running', true)->count(),
            'needs_review'   => $rows->where('needs_review', true)->count(),
            'late'           => $rows->where('late_minutes', '>', 0)->count(),
            'day'            => $rows->where('night', false)->count(),
            'night'          => $rows->where('night', true)->count(),
            'last_out'       => $lastOut ? WorkSchedule::label($lastOut) : null,
            'punches'        => [
                'am_in'       => $rows->whereNotNull('am_in')->count(),
                'am_out'      => $rows->whereNotNull('am_out')->count(),
                'pm_in'       => $rows->whereNotNull('pm_in')->count(),
                'pm_out'      => $rows->whereNotNull('pm_out')->count(),
                'am_out_auto' => $rows->where('am_out_auto', true)->count(),
                'am_in_span'  => $span($moments['am_in']),
                'pm_in_span'  => $span($moments['pm_in']),
            ],
        ];
    }

    /** Format a stored timestamp as a 12-hour clock string (or null). */
    private function fmt12($value): ?string
    {
        return $value ? Carbon::parse($value)->format('g:i A') : null;
    }

    /**
     * Compact employee shape returned to the kiosk display.
     */
    /**
     * A worker's shift, as the kiosk sees it.
     *
     * The kiosk is a separate application: it can only know about the crews if
     * the API tells it, so every payload that names a worker names their shift
     * too. Null where nobody has assigned one — that is a real state the board
     * should be able to show, not something to paper over with a default.
     */
    private function shiftPayload(?Employee $employee): ?array
    {
        $shift = $employee?->shift;

        return $shift ? [
            'id'               => $shift->id,
            'name'             => $shift->name,
            'starts_at'        => (string) $shift->starts_at,
            'crosses_midnight' => (bool) $shift->crosses_midnight,
        ] : null;
    }

    private function kioskEmployeePayload(Employee $employee): array
    {
        return [
            'id'             => $employee->id,
            'name'           => $employee->name,
            'position'       => $employee->position,
            'rate_per_hour'  => $employee->rate_per_hour,
            'fingerprint_id' => $employee->fingerprint_id,
            'status'         => $employee->status,
            'shift'          => $this->shiftPayload($employee),
        ];
    }
}