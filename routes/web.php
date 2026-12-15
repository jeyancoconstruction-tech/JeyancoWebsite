<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\PayrollController;
use App\Http\Controllers\PayrollRecordsController;
use App\Http\Controllers\PayslipController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\SystemSettingsController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\AIController;
use App\Http\Controllers\SiteController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\AccountController;
use App\Http\Controllers\PasswordResetController;


Route::get('/', function () {
    return redirect()->route('login');
});

// THE KIOSK SCREEN, hosted here (RSC 2026-10-18: "Host online the kiosk, not
// just in local host"). The Pi's Chromium opens this page; the page talks to
// this site for everything, and to the Pi's own fingerprint service at
// http://127.0.0.1:5000 for the sensor. No sign-in: the kiosk is a device.
Route::get('/kiosk', [\App\Http\Controllers\KioskAppController::class, 'show'])->name('kiosk.app');

Route::middleware('guest')->group(function () {

    // LOGIN
    Route::get('/login', [AuthController::class, 'showLoginForm'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->name('login.post');

    // Sign in with Google — only for an address already on an account.
    Route::get('/auth/google',          [AuthController::class, 'redirectToGoogle'])->name('login.google');
    Route::get('/auth/google/callback', [AuthController::class, 'handleGoogleCallback'])->name('login.google.callback');

    // PASSWORD RESET — self-service, for accounts that have an email on file.
    // Accounts without one are still reset by an Admin in Account Management.
    Route::get ('/forgot-password', [PasswordResetController::class, 'request'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'email'])
         ->middleware('throttle:6,1')->name('password.email');
    Route::get ('/reset-password/{token}', [PasswordResetController::class, 'reset'])->name('password.reset');
    // Looser than the request step on purpose: every mistyped confirmation
    // counts against this, and the token itself is the real guard — 64 random
    // hex characters, single use, expiring in an hour.
    Route::post('/reset-password', [PasswordResetController::class, 'update'])
         ->middleware('throttle:15,1')->name('password.update');

    // Public self-registration is closed — accounts are issued by an Admin
    // from Account Management (/accounts).

});

// LOGOUT (accessible to all authenticated users)
Route::middleware('auth')->post('/logout', [AuthController::class, 'logout'])->name('logout');

// A password of their own, when the admin set one and asked them to change it.
// Everything else waits for this (EnsurePasswordIsChosen).
Route::middleware(['auth', 'active'])->group(function () {
    Route::get ('/account/password', [AuthController::class, 'showChoosePassword'])->name('account.password');
    Route::post('/account/password', [AuthController::class, 'choosePassword'])->name('account.password.update');
});

// SIGNED-IN ROUTES — every active account (Admin and Staff) reaches these.
// Anything reserved for Admins lives in the 'is_admin' group further down.
Route::middleware(['auth', 'active'])->group(function () {

    // USER GUIDE (RSC 2026-11-17: 'add user guide/manual in the system') — every
    // signed-in user can read it; it is listed under System Settings › Help.
    Route::get('/system-settings/user-guide', fn () => view('user-guide', [
        'guide' => json_decode((string) file_get_contents(resource_path('data/user-guide.json')), true) ?: ['intro' => '', 'groups' => []],
    ]))->name('user-guide');

    // LIVE UPDATES — the connection every page keeps open so it shows what is
    // true now. /stream is the feed; /revisions is the one-line answer a tab
    // asks for when it has no stream, or has just been looked at again.
    Route::get('/live/stream',    [\App\Http\Controllers\LiveController::class, 'stream'])->name('live.stream');
    Route::get('/live/revisions', [\App\Http\Controllers\LiveController::class, 'revisions'])->name('live.revisions');

    // Your own profile photo (the profile menu in the top bar).
    Route::post  ('/profile/photo', [\App\Http\Controllers\ProfilePhotoController::class, 'store'])->name('profile.photo.store');
    Route::delete('/profile/photo', [\App\Http\Controllers\ProfilePhotoController::class, 'destroy'])->name('profile.photo.destroy');

    // DASHBOARD
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/dashboard/map', [DashboardController::class, 'map'])->name('dashboard.map');   // JSON, read-only
    // The kiosk heartbeat check the dashboard makes (was the open /api/location/latest).
    Route::get('/dashboard/kiosk-ping', [\App\Http\Controllers\KioskLocationController::class, 'latestByQuery'])->name('dashboard.kiosk-ping');

    // EMPLOYEES (CRUD + Biometric Register)
    // The bulk-delete and enrollment routes are declared before the resource so they
    // are not captured by the "/employees/{employee}" wildcard. Enrollment lives under
    // "/employees/register" so it no longer collides with the guest "/register" page.
    Route::delete('/employees/bulk-delete', [EmployeeController::class, 'bulkDelete'])->name('employees.bulk-delete');
    Route::delete('/employees/delete-all',  [EmployeeController::class, 'deleteAll'])->name('employees.delete-all');
    // Bulk counterparts of the per-row restore / permanent delete, for the
    // Removed tab's select-all. Literal paths, so they must stay above the
    // "/employees/{employee}" wildcard further down.
    Route::patch ('/employees/bulk-restore',      [EmployeeController::class, 'bulkRestore'])->name('employees.bulk-restore');
    Route::delete('/employees/bulk-force-delete', [EmployeeController::class, 'bulkForceDelete'])->name('employees.bulk-force-delete');
    // Literal path — must stay above "/employees/{employee}".
    Route::get('/employees/export', [EmployeeController::class, 'export'])->name('employees.export');
    Route::get('/employees/register', [EmployeeController::class, 'register'])->name('employees.register');
    Route::get('/employees/register/live', [EmployeeController::class, 'registerLive'])->name('employees.register.live');

    // The bar under a selection on Employees: one change for everybody
    // ticked, from a date, and the Undo that follows it. Adding a bonus the
    // same way sits with the other bonus routes further down.
    Route::post  ('/employees/bulk-site',  [\App\Http\Controllers\EmployeeBulkController::class, 'site'])->name('employees.bulk-site');
    // Another site they also work at, added or taken off; the main site stays.
    Route::post  ('/employees/bulk-other-site', [\App\Http\Controllers\EmployeeBulkController::class, 'otherSite'])->name('employees.bulk-other-site');
    Route::post  ('/employees/bulk-shift', [\App\Http\Controllers\EmployeeBulkController::class, 'shift'])->name('employees.bulk-shift');
    Route::post  ('/employees/bulk-labor', [\App\Http\Controllers\EmployeeBulkController::class, 'labor'])->name('employees.bulk-labor');
    // Who may take overtime: allowed for the workers ticked, or stopped.
    Route::post  ('/employees/bulk-overtime', [\App\Http\Controllers\EmployeeBulkController::class, 'overtime'])->name('employees.bulk-overtime');
    Route::post  ('/employees/bulk-undo',  [\App\Http\Controllers\EmployeeBulkController::class, 'undo'])->name('employees.bulk-undo');
    // A change still waiting for its day, called off from the worker's row.
    Route::delete('/employees/changes/{change}', [\App\Http\Controllers\EmployeeBulkController::class, 'cancel'])->name('employees.changes.cancel');

    // Employee lifecycle (Register & Manage hub). Declared before the resource
    // so their suffixed paths are never swallowed by "/employees/{employee}".
    Route::post  ('/employees/{employee}/complete', [EmployeeController::class, 'complete'])->name('employees.complete');
    Route::post  ('/employees/{employee}/vale',     [EmployeeController::class, 'updateVale'])->name('employees.vale');
    // Another finger, asked of the kiosk from the worker's profile; DELETE takes it back.
    Route::post  ('/employees/{employee}/finger-request', [EmployeeController::class, 'requestFinger'])->name('employees.finger-request');
    Route::delete('/employees/{employee}/finger-request', [EmployeeController::class, 'requestFinger'])->name('employees.finger-request.cancel');
    Route::patch ('/employees/{employee}/archive',  [EmployeeController::class, 'archive'])->name('employees.archive');
    Route::patch ('/employees/{employee}/activate', [EmployeeController::class, 'activate'])->name('employees.activate');
    Route::patch ('/employees/{employee}/restore',  [EmployeeController::class, 'restore'])->name('employees.restore');
    Route::delete('/employees/{employee}/force',    [EmployeeController::class, 'forceDelete'])->name('employees.force-delete');

    Route::resource('employees', EmployeeController::class);

    // SITES (dedicated Site Management module)
    Route::get('/sites',         [SiteController::class, 'index'])->name('sites.index');  // HTML page
    Route::get('/sites/list',    [SiteController::class, 'list'])->name('sites.list');    // JSON list
    Route::post('/sites',        [SiteController::class, 'store'])->name('sites.store');
    Route::put('/sites/{id}',    [SiteController::class, 'update'])->name('sites.update');
    Route::delete('/sites/{id}', [SiteController::class, 'destroy'])->name('sites.delete');
    
    // PAYROLL — old Pay Periods URL redirects to the unified module; the
    // inline vale/deduction AJAX editors are still served here.
    Route::get('/payroll', [PayrollController::class, 'index'])->name('payroll');
    Route::post('/payroll/update-vale/{id}', [PayrollController::class, 'updateVale']);
    Route::post('/payroll/update-deductions/{id}', [PayrollController::class, 'updateDeductions']);

    // PAYROLL RECORDS — unified module (Reports / By Employee / Pay Periods)
    Route::get('/payroll-records', [PayrollRecordsController::class, 'index'])->name('payroll-records');

    // Remittance Tracker — under Payroll Records in the sidebar: each month's
    // SSS, PhilHealth, Pag-IBIG and BIR remittances, and whether they are paid.
    Route::get   ('/remittances',                   [\App\Http\Controllers\RemittanceController::class, 'index'])->name('remittances.index');
    Route::post  ('/remittances',                   [\App\Http\Controllers\RemittanceController::class, 'store'])->name('remittances.store');
    Route::get   ('/remittances/report',            [\App\Http\Controllers\RemittanceController::class, 'report'])->name('remittances.report');
    Route::get   ('/remittances/{payment}/receipt', [\App\Http\Controllers\RemittanceController::class, 'receipt'])->name('remittances.receipt');
    Route::delete('/remittances/{payment}',         [\App\Http\Controllers\RemittanceController::class, 'destroy'])->name('remittances.destroy');
    Route::get('/payroll-records/export/excel', [PayrollRecordsController::class, 'exportExcel'])->name('payroll-records.export.excel');

    // Reports were consolidated into Payroll Records — keep old links working.
    Route::get('/reports', fn () => redirect()->route('payroll-records'))->name('reports');

    // Payroll Processing was removed on 2026-09-26; its address opens the
    // page it was drawn from, so a bookmark does not end in a 404.
    Route::get('/payroll-processing', fn () => redirect()->route('payroll-records'));

    // PAYSLIPS (per-employee, per-period) — view / print / export
    // Batch A4 print (all employees for a period as cut-out slips) declared
    // before the {employee} wildcard so "batch" isn't captured as an id.
    Route::get('/payslip/batch/print', [PayslipController::class, 'printBatch'])->name('payslip.batch');
    Route::get('/payslip/{employee}/export', [PayslipController::class, 'export'])->name('payslip.export');

    // ATTENDANCE
    Route::get   ('/attendance',                     [AttendanceController::class, 'index'])->name('attendance');
    Route::delete('/attendance/history/bulk-delete', [AttendanceController::class, 'bulkDeleteHistory'])->name('attendance.history.bulk-delete');
    Route::patch ('/attendance/{attendance}/time-out', [AttendanceController::class, 'setTimeOut'])->name('attendance.time-out');
    // Undo a settled time out, or delete a day still in Needs review (2026-10-03).
    Route::patch ('/attendance/{attendance}/time-out/undo', [AttendanceController::class, 'undoTimeOut'])->name('attendance.time-out.undo');
    Route::delete('/attendance/{attendance}/day',      [AttendanceController::class, 'destroyDay'])->name('attendance.day.destroy');
    // A day with no break scans: accepted as worked straight through, declined as Not recorded, or undone (2026-09-27).
    Route::patch ('/attendance/{attendance}/break',    [AttendanceController::class, 'setBreak'])->name('attendance.break');

    // --- INSIGHTS & AI ROUTES ---
    Route::get('/analytics', [\App\Http\Controllers\AnalyticsController::class, 'index'])->name('analytics');
    Route::get('/analytics/data', [\App\Http\Controllers\AnalyticsController::class, 'data'])->name('analytics.data');

    Route::get('/ai-assistant', function () {
        return view('ai-assistant');
    })->name('ai-assistant');

    Route::post('/ai/chat', [AIController::class, 'chat'])->name('ai.chat');
    Route::get('/ai/history', [AIController::class, 'history'])->name('ai.history');
    Route::post('/ai/clear-old', [AIController::class, 'clearOldMessages'])->name('ai.clear-old');

    // --- SEARCH FUNCTIONALITY ---
    Route::get('/search', [SearchController::class, 'search'])->name('search');
    Route::get('/search/suggestions', [SearchController::class, 'suggestions'])->name('search.suggestions');

    // --- COMPLAINTS posted by workers at the kiosk ---
    Route::get  ('/complaints',             [\App\Http\Controllers\ComplaintController::class, 'index'])->name('complaints.index');
    Route::patch('/complaints/{complaint}', [\App\Http\Controllers\ComplaintController::class, 'update'])->name('complaints.update');

    // --- NOTIFICATIONS ---
    Route::get('/notifications',              [NotificationController::class, 'index'])->name('notifications.index');
    Route::patch('/notifications/read-all',   [NotificationController::class, 'readAll'])->name('notifications.readAll');
    Route::delete('/notifications/delete-all',[NotificationController::class, 'deleteAll'])->name('notifications.deleteAll');
    Route::patch('/notifications/{id}/read',  [NotificationController::class, 'markRead'])->name('notifications.read');

});

// ADMIN ONLY ROUTES — Role-Based Access Control
Route::middleware(['auth', 'active', 'is_admin'])->group(function () {

    // --- OVERTIME (RSC 2026-11-17): schedules set by the Administrator and
    // the workers' requests from the kiosk. Payroll reads both.
    Route::get  ('/overtime',                          [\App\Http\Controllers\OvertimeController::class, 'index'])->name('overtime.index');
    Route::post ('/overtime/schedules',                [\App\Http\Controllers\OvertimeController::class, 'storeSchedule'])->name('overtime.schedules.store');
    Route::patch('/overtime/schedules/{schedule}',     [\App\Http\Controllers\OvertimeController::class, 'cancelSchedule'])->name('overtime.schedules.cancel');
    Route::post ('/overtime/requests',                 [\App\Http\Controllers\OvertimeController::class, 'storeRequest'])->name('overtime.requests.store');
    Route::post ('/overtime/requests/{overtimeRequest}', [\App\Http\Controllers\OvertimeController::class, 'decide'])->name('overtime.requests.decide');

    // --- ACCOUNT MANAGEMENT (Admin issues and manages staff logins) ---
    Route::get   ('/accounts',                 [AccountController::class, 'index'])->name('accounts.index');
    Route::get   ('/accounts/create',          [AccountController::class, 'create'])->name('accounts.create');
    Route::post  ('/accounts',                 [AccountController::class, 'store'])->name('accounts.store');
    Route::post  ('/accounts/email-code',        [AccountController::class, 'sendEmailCode'])->middleware('throttle:10,1')->name('accounts.email-code');
    Route::post  ('/accounts/email-code/verify', [AccountController::class, 'verifyEmailCode'])->middleware('throttle:30,1')->name('accounts.email-code.verify');
    Route::get   ('/accounts/{account}/edit',  [AccountController::class, 'edit'])->name('accounts.edit');
    Route::put   ('/accounts/{account}',       [AccountController::class, 'update'])->name('accounts.update');
    Route::patch ('/accounts/{account}/toggle',[AccountController::class, 'toggle'])->name('accounts.toggle');
    Route::delete('/accounts/{account}',       [AccountController::class, 'destroy'])->name('accounts.destroy');

    // --- SYSTEM SETTINGS (not payroll: company identity, login rules) ---
    Route::get('/system-settings',          [SystemSettingsController::class, 'about'])->name('system-settings.about');
    Route::put('/system-settings',          [SystemSettingsController::class, 'updateAbout'])->name('system-settings.about.update');
    Route::get('/system-settings/security', [SystemSettingsController::class, 'security'])->name('system-settings.security');
    Route::put('/system-settings/security', [SystemSettingsController::class, 'updateSecurity'])->name('system-settings.security.update');
    Route::get('/system-settings/appearance', [SystemSettingsController::class, 'appearance'])->name('system-settings.appearance');
    Route::put('/system-settings/appearance', [SystemSettingsController::class, 'updateAppearance'])->name('system-settings.appearance.update');
    Route::get('/system-settings/kiosk',      [SystemSettingsController::class, 'kiosk'])->name('system-settings.kiosk');
    Route::put('/system-settings/kiosk',      [SystemSettingsController::class, 'updateKiosk'])->name('system-settings.kiosk.update');
    // Where each kiosk stands, set by the office; and a new device.
    Route::patch('/system-settings/kiosk/{kiosk}/site', [SystemSettingsController::class, 'kioskSite'])->name('system-settings.kiosk.site');
    Route::post('/system-settings/kiosk/devices',       [SystemSettingsController::class, 'storeKiosk'])->name('system-settings.kiosk.store');
    Route::delete('/system-settings/kiosk/{kiosk}',     [SystemSettingsController::class, 'destroyKiosk'])->name('system-settings.kiosk.destroy');
    // The page's one save bar: every edited section at once (2026-09-26).
    Route::put('/system-settings/all',        [SystemSettingsController::class, 'updateAll'])->name('system-settings.update-all');
    // The Notifications section is gone (2026-10-02); its address opens the page.
    Route::get('/system-settings/notifications', fn () => redirect()->route('system-settings.about'));
    Route::post('/system-settings/sign-out-all', [SystemSettingsController::class, 'signOutAll'])->name('system-settings.sign-out-all');

    // --- SETTINGS MODULE ---
    Route::get('/settings', [SettingsController::class, 'index'])->name('settings.index');
    Route::put('/settings/update', [SettingsController::class, 'update'])->name('settings.update');
    Route::post('/settings/payroll-rates', [SettingsController::class, 'storePayrollRate'])->name('payroll-rates.store');

    // Attendance is a payroll setting: it shapes the day payroll computes.
    Route::put('/settings/attendance', [SettingsController::class, 'updateAttendance'])->name('settings.attendance.update');
    Route::put('/settings/bonus',      [SettingsController::class, 'updateBonus'])->name('settings.bonus.update');

    // Bonuses given to named people. Created and deleted, never edited.
    Route::post  ('/settings/bonus/grants',          [SettingsController::class, 'storeBonusGrant'])->name('bonus-grants.store');
    Route::delete('/settings/bonus/grants/{bonus}',  [SettingsController::class, 'destroyBonusGrant'])->name('bonus-grants.destroy');

    // The same grant, given from the worker's own row on Employees, for the pay
    // period running now. Here rather than with the other employee routes
    // because a bonus is money: it belongs with who may already give one.
    Route::post  ('/employees/{employee}/bonus',         [EmployeeController::class, 'storeBonus'])->name('employees.bonus.store');
    Route::delete('/employees/{employee}/bonus/{bonus}', [EmployeeController::class, 'destroyBonus'])->name('employees.bonus.destroy');
    // And for everybody ticked on Employees at once.
    Route::post  ('/employees/bulk-bonus', [\App\Http\Controllers\EmployeeBulkController::class, 'bonus'])->name('employees.bulk-bonus');
    Route::post  ('/settings/vale/advances',                [SettingsController::class, 'storeValeAdvance'])->name('vale-advances.store');
    Route::delete('/settings/vale/advances/{valeAdvance}',  [SettingsController::class, 'destroyValeAdvance'])->name('vale-advances.destroy');
    
    // Labor Types
    Route::post('/labor-types/store', [SettingsController::class, 'storeLaborType'])->name('labor-types.store');
    Route::put('/labor-types/{id}', [SettingsController::class, 'updateLaborType'])->name('labor-types.update');
    Route::delete('/labor-types/{id}', [SettingsController::class, 'deleteLaborType'])->name('labor-types.delete');
    Route::get('/labor-types/{id}/rates', [SettingsController::class, 'getLaborTypeRates'])->name('labor-types.rates');

    // Holidays (global, date-based; synced from Google Calendar when a key is set)
    Route::post('/holidays/toggle', [SettingsController::class, 'toggleHoliday'])->name('holidays.toggle');
    Route::post('/holidays/bulk-toggle', [SettingsController::class, 'bulkToggleHolidays'])->name('holidays.bulk-toggle');
    Route::post('/holidays/sync', [SettingsController::class, 'syncHolidays'])->name('holidays.sync');
    Route::get('/holidays/calendar', [SettingsController::class, 'holidayCalendar'])->name('holidays.calendar');

});

// =========================================================================
// EXTENSION MODULES
// -------------------------------------------------------------------------
// Added alongside the routes above; none of them is modified. Each is guarded
// by 'auth' and 'active' exactly as the existing signed-in routes are, plus
// 'module:<key>' from App\Support\Modules — which governs only these routes,
// so no account loses access to a screen it could already reach.
// =========================================================================
Route::middleware(['auth', 'active'])->group(function () {

    // ── WORKFORCE · Leave & Advances ──────────────────────────────────────
    // One page with two tabs. It opens under the leave module; the advances
    // tab checks the advances module itself, and every advance write is in
    // the group below, so a role with leave but not advances reaches neither.
    Route::middleware('module:leave')->group(function () {
        Route::get  ('/leave-advances',                   [\App\Http\Controllers\LeaveAdvancesController::class, 'index'])->name('leave.index');
        Route::post ('/leave-advances/leave',             [\App\Http\Controllers\LeaveAdvancesController::class, 'storeLeave'])->name('leave.store');
        Route::patch('/leave-advances/leave/{id}/decide', [\App\Http\Controllers\LeaveAdvancesController::class, 'decide'])
            ->whereNumber('id')->name('leave.decide');

        // Where the page lived while it filed overtime, and then loans.
        Route::redirect('/leave-overtime', '/leave-advances');
        Route::redirect('/leave-loans', '/leave-advances');
    });

    // ── WORKFORCE · Cash Advances (a tab of Leave & Advances) ─────────────
    // The module key is still 'loans'. GET /loans only redirects to the tab;
    // the writes live here, and they create cash advances only.
    Route::middleware('module:loans')->group(function () {
        Route::get ('/loans',              [\App\Http\Controllers\LoanController::class, 'index'])->name('loans.index');
        Route::post('/loans',              [\App\Http\Controllers\LoanController::class, 'store'])->name('loans.store');
        Route::put ('/loans/{loan}',       [\App\Http\Controllers\LoanController::class, 'update'])->name('loans.update');
        Route::post('/loans/{loan}/payment', [\App\Http\Controllers\LoanController::class, 'recordPayment'])->name('loans.payment');
        Route::delete('/loans/{loan}',   [\App\Http\Controllers\LoanController::class, 'destroy'])->name('loans.destroy');
    });

    // Project Assignment was removed on 2026-09-26; its address opens Sites,
    // the page it sat under, so a bookmark does not end in a 404.
    Route::get('/project-assignments', fn () => redirect()->route('sites.index'));


    // ── PAYROLL · Payslips (issued from a signed-off run) ─────────────────
    Route::middleware('module:payslips')->group(function () {
        Route::get('/payslips',                  [\App\Http\Controllers\PayslipsController::class, 'index'])->name('payslips.index');
        Route::get('/payslips/run/{run}/print',  [\App\Http\Controllers\PayslipsController::class, 'printRun'])->name('payslips.print-run');
        Route::get('/payslips/{item}',           [\App\Http\Controllers\PayslipsController::class, 'show'])->name('payslips.show');
        Route::get('/payslips/{item}/print',     [\App\Http\Controllers\PayslipsController::class, 'print'])->name('payslips.print');
    });

    // ── PAYROLL · Payroll Reports (a sub-item of Payroll Records) ─────────
    Route::middleware('module:payroll-reports')->group(function () {
        Route::get('/payroll-reports', [\App\Http\Controllers\PayrollReportController::class, 'index'])->name('payroll-reports.index');
        Route::get('/payroll-reports/export', [\App\Http\Controllers\PayrollReportController::class, 'export'])->name('payroll-reports.export');
        Route::get('/payroll-reports/print', [\App\Http\Controllers\PayrollReportController::class, 'paper'])->name('payroll-reports.print');
        // Employees DTR: one worker's page for the pop-up, and its downloads.
        Route::get('/payroll-reports/dtr/{employee}', [\App\Http\Controllers\PayrollReportController::class, 'dtr'])->whereNumber('employee')->name('payroll-reports.dtr');
        Route::get('/payroll-reports/dtr/{employee}/pdf', [\App\Http\Controllers\PayrollReportController::class, 'dtrPdf'])->whereNumber('employee')->name('payroll-reports.dtr.pdf');
        Route::get('/payroll-reports/dtr/{employee}/excel', [\App\Http\Controllers\PayrollReportController::class, 'dtrExcel'])->whereNumber('employee')->name('payroll-reports.dtr.excel');
    });

    // ── SYSTEM · Device Monitoring (read-only over the kiosk's own data) ───
    Route::middleware('module:devices')->group(function () {
        Route::get('/device-monitoring', [\App\Http\Controllers\DeviceMonitoringController::class, 'index'])->name('devices.index');
        // The kiosk console: each kiosk's status, map and scans as they happen,
        // and the kiosk's own screen (its v8 files) with what it reads.
        Route::get('/device-monitoring/live', [\App\Http\Controllers\DeviceMonitoringController::class, 'live'])->name('devices.live');
        Route::get('/device-monitoring/{kiosk}/screen', [\App\Http\Controllers\DeviceMonitoringController::class, 'screen'])->name('devices.screen');
        Route::get('/device-monitoring/{kiosk}/screen-api/{what}', [\App\Http\Controllers\DeviceMonitoringController::class, 'screenApi'])
            ->where('what', 'sites|settings|today-attendance|roster')->name('devices.screen-api');
    });
});

// SYSTEM · Users & Roles and Audit Logs — Admin only, joining the existing
// admin group's guards rather than replacing them.
Route::middleware(['auth', 'active', 'is_admin'])->group(function () {
    Route::get  ('/users-roles',             [\App\Http\Controllers\UserRoleController::class, 'index'])->name('users-roles.index');
    Route::patch('/users-roles/{user}/role', [\App\Http\Controllers\UserRoleController::class, 'updateRole'])->name('users-roles.update');

    Route::get('/audit-logs', [\App\Http\Controllers\AuditLogController::class, 'index'])->name('audit-logs.index');
    Route::get('/audit-logs/export', [\App\Http\Controllers\AuditLogController::class, 'export'])->name('audit-logs.export');
});
