<?php

use App\Http\Controllers\AreaController;
use App\Http\Controllers\BackupController;
use App\Http\Controllers\CostReportController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DashboardGuestController;
use App\Http\Controllers\EmailNotificationSettingController;
use App\Http\Controllers\GearboxPmRemarkController;
use App\Http\Controllers\GearboxRecordController;
use App\Http\Controllers\GearboxReportController;
use App\Http\Controllers\GreasingController;
use App\Http\Controllers\GreasingFindingController;
use App\Http\Controllers\GreasingPointController;
use App\Http\Controllers\GreasingScheduleController;
use App\Http\Controllers\GreasingReportController;
use App\Http\Controllers\GroupController;
use App\Http\Controllers\ImportTemplateController;
use App\Http\Controllers\MachineChecklistController;
use App\Http\Controllers\MachineController;
use App\Http\Controllers\MachineHistoryController;
use App\Http\Controllers\MachineMaintenanceRequirementController;
use App\Http\Controllers\MachineMeasurementController;
use App\Http\Controllers\MachineProblemController;
use App\Http\Controllers\MachineProblemFindingController;
use App\Http\Controllers\MachineQrController;
use App\Http\Controllers\MachineReportController;
use App\Http\Controllers\OilAuditController;
use App\Http\Controllers\OilAuditReportController;
use App\Http\Controllers\OilLevelMonitoringController;
use App\Http\Controllers\PicDisciplineEntryController;
use App\Http\Controllers\PicDisciplineReportController;
use App\Http\Controllers\PMReportController;
use App\Http\Controllers\PMChecklistExportController;
use App\Http\Controllers\PMScheduleController;
use App\Http\Controllers\PMStatusBoardController;
use App\Http\Controllers\PmPendingController;
use App\Http\Controllers\PredictiveController;
use App\Http\Controllers\PredictiveDataController;
use App\Http\Controllers\PredictiveOptionController;
use App\Http\Controllers\ProblemReportController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\QrScannerController;
use App\Http\Controllers\SmallPmController;
use App\Http\Controllers\SmallPmRowController;
use App\Http\Controllers\SparepartController;
use App\Http\Controllers\SparepartInjectionController;
use App\Http\Controllers\SparepartPlanningController;
use App\Http\Controllers\SparepartReportController;
use App\Http\Controllers\SyncOperationController;
use App\Http\Controllers\TodayActivityController;
use App\Http\Controllers\TodayActivityMonitorController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\WeeklyPlanController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'welcome')->name('home');

// FreeDOMS offline-first — Service Worker navigation fallback (Phase 1,
// Task 3). Public, self-contained, no user/server data — see
// resources/views/offline.blade.php and public/sw.js. Not linked from
// anywhere in the UI; only ever reached by the Service Worker when a page
// navigation fails while offline.
Route::view('/offline', 'offline')->name('offline');

Route::get('/dashboard-guest', [DashboardGuestController::class, 'index'])->name('dashboard-guest');

Route::resource('machine-history', MachineHistoryController::class)->only(['index', 'show']);
Route::get('/machine-history/{machineNumber}/detail/{pmSchedule}', [MachineHistoryController::class, 'detail'])->name('machine-history.detail');
Route::get('/m/{machine}', [MachineHistoryController::class, 'show']);

// Public PM Status Board — read-only, no login required (same guest pattern
// as machine-history above). For Production team to check PM OPEN/CLOSED
// status and GAP DAY before requesting a schedule shift. Reuses the
// existing PM Schedule data/status; adds no new PM workflow.
// Area is a route segment (not a filter) so each area gets its own public
// URL and data never mixes across areas. The valid slug list is master
// data (see Area Management), not a compile-time whereIn — a whereIn here
// would go stale under `route:cache` the moment a new area is added, so the
// controller resolves the slug against Area itself and 404s on an unknown
// or inactive one.
Route::get('/pm-status/{area}', [PMStatusBoardController::class, 'index'])
    ->name('pm-status.show');
Route::get('/pm-status/{area}/bulan', [PMStatusBoardController::class, 'month'])
    ->name('pm-status.month');

Route::get('/scan', [QrScannerController::class, 'index'])->name('qr.scan');

// Public operational monitoring board (wall/TV display) — no login, all
// roles + guests. Deliberately kept out of the authenticated sidebar.
// /monitor/data backs the 60s in-place auto-refresh (no full page reload).
Route::get('/monitor', [TodayActivityMonitorController::class, 'index'])->name('monitor');
Route::get('/monitor/data', [TodayActivityMonitorController::class, 'data'])->name('monitor.data');

Route::middleware('auth')->group(function () {

    Route::get('/profile', [ProfileController::class, 'edit'])
        ->name('profile.edit');

    Route::put('/profile', [ProfileController::class, 'update'])
        ->name('profile.update');

    Route::put('/profile/password', [ProfileController::class, 'updatePassword'])
        ->name('profile.password.update');

    // FreeDOMS offline-first sync endpoint (Phase 1, Task 2). A single
    // route carries every transaction type (PM_START, PM_SAVE,
    // PM_CHECKLIST_SAVE, OIL_AUDIT_CREATE, OIL_AUDIT_FOLLOW_UP_SAVE), each
    // with a different role scope — so it sits under plain 'auth' and
    // SyncOperationController enforces the per-type role scope itself,
    // rather than one role:... middleware group covering every case.
    // Purely additive: existing pm-schedules.* / oil-audits.* routes below
    // are untouched and remain the only way to use those features online.
    Route::post('/api/sync', [SyncOperationController::class, 'handle'])->name('api.sync');
    // Read-only latest checklist state, used by the Sync Status conflict resolver.
    Route::get('/api/sync/pm-schedules/{pmSchedule}/checklist-state', [SyncOperationController::class, 'pmChecklistState'])->name('api.sync.pm-checklist-state');

    // Group detail (which machines belong to a group) is read-only and
    // open to every authenticated role, unlike the rest of groups.* which
    // is restricted to ADMIN/KOORDINATOR/SUPERVISOR below. Constrained to
    // digits so it doesn't swallow /groups/create (registered later, below)
    // by capturing "create" as the {group} id and 404ing on binding.
    Route::get('/groups/{group}', [GroupController::class, 'show'])->name('groups.show')->where('group', '[0-9]+');
});

// Virtual Maintenance Environment viewer. NOT public (unlike /monitor):
// authenticated ADMIN / KOORDINATOR / SUPERVISOR only, area-scoped in
// VmeAccess, and 404 unless the VME display switch is ON. Read-only.
Route::middleware(['auth', 'role:ADMIN,KOORDINATOR,SUPERVISOR'])->group(function () {
    Route::get('/vme', [\App\Http\Controllers\VmeController::class, 'index'])->name('vme.index');
    Route::get('/vme/snapshot', [\App\Http\Controllers\VmeController::class, 'snapshot'])->name('vme.snapshot');
    Route::get('/vme/config', [\App\Http\Controllers\VmeController::class, 'config'])->name('vme.config');
    Route::get('/vme/pics/{user}', [\App\Http\Controllers\VmeController::class, 'pic'])->name('vme.pic')->whereNumber('user');
    Route::get('/vme/ai/{key}', [\App\Http\Controllers\VmeController::class, 'ai'])->name('vme.ai')->where('key', '[a-z0-9_]+');
    Route::get('/vme/machines/{machine}', [\App\Http\Controllers\VmeController::class, 'machine'])->name('vme.machine')->whereNumber('machine');
});

Route::middleware([
    'auth',
    'role:ADMIN',
])->group(function () {
    Route::resource('users', UserController::class)
        ->only([
            'index',
            'create',
            'store',
            'edit',
            'update',
            'destroy',
        ]);

    Route::get('/settings/email-notifications', [EmailNotificationSettingController::class, 'edit'])->name('email-notifications.edit');
    Route::put('/settings/email-notifications', [EmailNotificationSettingController::class, 'update'])->name('email-notifications.update');
    Route::post('/settings/email-notifications/test', [EmailNotificationSettingController::class, 'test'])->name('email-notifications.test');

    // Backup & Data Protection (ADMIN only). Files are kept on the private disk
    // and only streamed by the download route; they are never under public/.
    Route::get('/backup', [BackupController::class, 'index'])->name('backup.index');
    Route::post('/backup/database', [BackupController::class, 'storeDatabase'])->name('backup.database.store');
    Route::post('/backup/source', [BackupController::class, 'storeSource'])->name('backup.source.store');
    Route::get('/backup/{backupRun}/download', [BackupController::class, 'download'])->name('backup.download');

    // Audit Log (ADMIN only). Read-only: no route edits or deletes an entry;
    // the retention job in bootstrap/app.php is the only thing that removes them.
    Route::get('/audit-logs', [\App\Http\Controllers\AuditLogController::class, 'index'])->name('audit-logs.index');
    Route::get('/audit-logs/export', [\App\Http\Controllers\AuditLogController::class, 'export'])->name('audit-logs.export');
    Route::get('/audit-logs/{auditLog}', [\App\Http\Controllers\AuditLogController::class, 'show'])->name('audit-logs.show')->whereNumber('auditLog');

    // Maintenance Intelligence Center (ADMIN only). Static overview of the AI
    // agent + Virtual Maintenance Environment workstreams. Deliberately not in
    // the sidebar; reachable only from the landing page navbar for ADMIN.
    Route::view('/maintenance-intelligence', 'maintenance-intelligence.index')->name('maintenance-intelligence.index');
    Route::get('/maintenance-intelligence/sparepart-analyst', [\App\Http\Controllers\MaintenanceIntelligence\SparepartAnalystController::class, 'index'])->name('maintenance-intelligence.sparepart-analyst');
    Route::post('/maintenance-intelligence/sparepart-analyst/run', [\App\Http\Controllers\MaintenanceIntelligence\SparepartAnalystController::class, 'run'])->name('maintenance-intelligence.sparepart-analyst.run');
    Route::get('/maintenance-intelligence/sparepart-analyst/{run}/export', [\App\Http\Controllers\MaintenanceIntelligence\SparepartAnalystController::class, 'export'])->name('maintenance-intelligence.sparepart-analyst.export')->whereNumber('run');

    Route::get('/maintenance-intelligence/problem-predictor', [\App\Http\Controllers\MaintenanceIntelligence\ProblemPredictorController::class, 'index'])->name('maintenance-intelligence.problem-predictor');
    Route::get('/maintenance-intelligence/problem-predictor/dataset', [\App\Http\Controllers\MaintenanceIntelligence\ProblemDatasetController::class, 'index'])->name('maintenance-intelligence.problem-predictor.dataset');
    Route::get('/maintenance-intelligence/problem-predictor/dataset/download', [\App\Http\Controllers\MaintenanceIntelligence\ProblemDatasetController::class, 'download'])->name('maintenance-intelligence.problem-predictor.dataset.download');
    Route::get('/maintenance-intelligence/problem-predictor/ml', [\App\Http\Controllers\MaintenanceIntelligence\ProblemMlController::class, 'prediction'])->name('maintenance-intelligence.problem-predictor.ml');
    Route::get('/maintenance-intelligence/problem-predictor/model', [\App\Http\Controllers\MaintenanceIntelligence\ProblemMlController::class, 'model'])->name('maintenance-intelligence.problem-predictor.model');
    Route::get('/maintenance-intelligence/problem-predictor/model/download', [\App\Http\Controllers\MaintenanceIntelligence\ProblemMlController::class, 'download'])->name('maintenance-intelligence.problem-predictor.model.download');
    Route::post('/maintenance-intelligence/problem-predictor/run', [\App\Http\Controllers\MaintenanceIntelligence\ProblemPredictorController::class, 'run'])->name('maintenance-intelligence.problem-predictor.run');

    // Virtual Maintenance Environment management (ADMIN only, inside MIC).
    Route::get('/maintenance-intelligence/vme', [\App\Http\Controllers\MaintenanceIntelligence\VmeAdminController::class, 'index'])->name('maintenance-intelligence.vme');
    Route::get('/maintenance-intelligence/vme/ai-runs', [\App\Http\Controllers\MaintenanceIntelligence\VmeAdminController::class, 'aiRuns'])->name('maintenance-intelligence.vme.ai-runs');
    Route::put('/maintenance-intelligence/vme/settings', [\App\Http\Controllers\MaintenanceIntelligence\VmeAdminController::class, 'updateSettings'])->name('maintenance-intelligence.vme.settings');
    Route::put('/maintenance-intelligence/vme/users/{user}/avatar', [\App\Http\Controllers\MaintenanceIntelligence\VmeAdminController::class, 'updateAvatar'])->name('maintenance-intelligence.vme.avatar')->whereNumber('user');

    Route::resource('areas', AreaController::class)
        ->only([
            'index',
            'create',
            'store',
            'edit',
            'update',
        ]);

    Route::resource('machine-maintenance-requirements', MachineMaintenanceRequirementController::class)
        ->except(['show']);
});

// Weekly PM Plan: Monday-Friday plan per area, composed into the production
// email. Area access is checked inside WeeklyPlanController (User::hasArea).
Route::middleware(['auth', 'role:ADMIN,KOORDINATOR,SUPERVISOR'])->prefix('weekly-plan')->name('weekly-plan.')->group(function () {
    Route::get('/', [WeeklyPlanController::class, 'index'])->name('index');
    Route::get('/{area}/{week}', [WeeklyPlanController::class, 'show'])->name('show');
    Route::put('/plans/{plan}/items', [WeeklyPlanController::class, 'saveItems'])->name('items.save')->whereNumber('plan');
    Route::put('/plans/{plan}/day-limits', [WeeklyPlanController::class, 'saveDayLimits'])->name('day-limits.save')->whereNumber('plan');
    Route::post('/plans/{plan}/autofill', [WeeklyPlanController::class, 'autofill'])->name('autofill')->whereNumber('plan');
    Route::post('/plans/{plan}/day-defaults', [WeeklyPlanController::class, 'restoreDayDefaults'])->name('day-defaults.restore')->whereNumber('plan');
    Route::get('/plans/{plan}/pic-sync', [WeeklyPlanController::class, 'picSyncPreview'])->name('pic-sync.preview')->whereNumber('plan');
    Route::post('/plans/{plan}/pic-sync', [WeeklyPlanController::class, 'picSyncApply'])->name('pic-sync.apply')->whereNumber('plan');
    Route::post('/plans/{plan}/mark-sent', [WeeklyPlanController::class, 'markSent'])->name('mark-sent')->whereNumber('plan');
});

// Small PM: schedules per row of machines, one tab per kind of work. Same
// split as Greasing: everyone (PIC included) lists / starts / executes,
// ADMIN / KOORDINATOR plan. Area checks live in SmallPmController.
Route::middleware(['auth', 'role:ADMIN,KOORDINATOR,SUPERVISOR,PIC'])->prefix('small-pm')->name('small-pm.')->group(function () {
    Route::get('/', [SmallPmController::class, 'index'])->name('index');
    Route::post('/{schedule}/start', [SmallPmController::class, 'start'])->name('start')->whereNumber('schedule');
    Route::get('/{schedule}/execute', [SmallPmController::class, 'execute'])->name('execute')->whereNumber('schedule');
    Route::post('/{schedule}/execute', [SmallPmController::class, 'storeExecution'])->name('execute.store')->whereNumber('schedule');
    Route::patch('/{schedule}/findings/{finding}', [SmallPmController::class, 'updateFinding'])->name('findings.update')->whereNumber(['schedule', 'finding']);
});

Route::middleware(['auth', 'role:ADMIN,KOORDINATOR'])->prefix('small-pm')->name('small-pm.')->group(function () {
    Route::get('/create', [SmallPmController::class, 'create'])->name('create');
    Route::post('/', [SmallPmController::class, 'store'])->name('store');
    Route::post('/import', [SmallPmController::class, 'import'])->name('import');
    Route::post('/generate', [SmallPmController::class, 'generate'])->name('generate');
    Route::get('/{schedule}/edit', [SmallPmController::class, 'edit'])->name('edit')->whereNumber('schedule');
    Route::put('/{schedule}', [SmallPmController::class, 'update'])->name('update')->whereNumber('schedule');
    Route::delete('/{schedule}', [SmallPmController::class, 'destroy'])->name('destroy')->whereNumber('schedule');
    Route::post('/{schedule}/assign-pic', [SmallPmController::class, 'assignPic'])->name('assign-pic')->whereNumber('schedule');
});

// Machine QR Management (Master): QR Code Management + Last PM Override.
// ADMIN / KOORDINATOR only — SUPERVISOR is deliberately NOT in this group.
// Area scoping is enforced inside MachineQrController on every endpoint.
Route::middleware(['auth', 'role:ADMIN,KOORDINATOR'])->prefix('machine-qr')->name('machine-qr.')->group(function () {
    Route::get('/', [MachineQrController::class, 'index'])->name('index');
    Route::get('/ids', [MachineQrController::class, 'ids'])->name('ids');
    Route::get('/machines', [MachineQrController::class, 'machines'])->name('machines');
    Route::get('/count', [MachineQrController::class, 'count'])->name('count');
    Route::post('/export', [MachineQrController::class, 'export'])->name('export');
    Route::get('/{machine}/preview', [MachineQrController::class, 'preview'])->name('preview')->whereNumber('machine');
    Route::get('/{machine}/download', [MachineQrController::class, 'download'])->name('download')->whereNumber('machine');
    Route::post('/overrides', [MachineQrController::class, 'storeOverride'])->name('overrides.store');
    Route::delete('/overrides/{machine}', [MachineQrController::class, 'resetOverride'])->name('overrides.reset')->whereNumber('machine');
    Route::get('/overrides/{machine}/history', [MachineQrController::class, 'history'])->name('overrides.history')->whereNumber('machine');
});

// PM Schedule export + reopen-edit: ADMIN / KOORDINATOR only — SUPERVISOR
// and PIC are deliberately excluded. Registered before the pm-schedules
// resource below so the literal /export path isn't swallowed by its
// {pm_schedule} show route.
Route::middleware(['auth', 'role:ADMIN,KOORDINATOR'])->group(function () {
    Route::get('/pm-schedules/export', [PMScheduleController::class, 'export'])->name('pm-schedules.export');
    Route::get('/machine-checklists/export', [PMChecklistExportController::class, 'index'])->name('machine-checklists.export');
    Route::get('/machine-checklists/export/blank', [PMChecklistExportController::class, 'blank'])->name('machine-checklists.export.blank');
    Route::get('/pm-schedules/{pmSchedule}/checklist-pdf', [PMChecklistExportController::class, 'schedule'])->name('pm-schedules.checklist-pdf');
    Route::post('/pm-schedules/{pmSchedule}/reopen-edit', [PMScheduleController::class, 'reopenEdit'])->name('pm-schedules.reopen-edit');
});

// Scan QR -> Fill PM shortcut. All four roles can reach the page; the
// controller itself gates the actual behavior to PIC with a 403. Registered
// before the pm-schedules resource below (and before its own later
// resource registration) so the literal /pm-schedules/scan path isn't
// swallowed by any {pmSchedule} show route.
Route::middleware(['auth', 'role:ADMIN,KOORDINATOR,PIC,SUPERVISOR'])->group(function () {
    Route::get('/pm-schedules/scan', [PMScheduleController::class, 'scan'])->name('pm-schedules.scan');
    // Constraint allows slashes in the segment so a scanned/pasted full QR
    // URL (see MachineQrDocx::url()) still reaches the controller to be
    // normalized, instead of 404ing at the router before it gets there.
    Route::get('/pm-schedules/scan/{machineNumber}', [PMScheduleController::class, 'scanResolve'])
        ->where('machineNumber', '.*')
        ->name('pm-schedules.scan.resolve');
});

// Kedisiplinan PIC: ADMIN/KOORDINATOR full access (view + inline edit on the
// same page), SUPERVISOR read-only (RoleMiddleware treats the `reports.`
// prefix as GET-only for SUPERVISOR), PIC excluded entirely from both
// routes. The report page itself (reports.pic-discipline) is also where
// manual items are edited inline — see PicDisciplineReportController.
Route::middleware(['auth', 'role:ADMIN,KOORDINATOR,SUPERVISOR'])->group(function () {
    Route::get('/reports/pic-discipline', [PicDisciplineReportController::class, 'index'])->name('reports.pic-discipline');
    Route::get('/reports/pic-discipline/export', [PicDisciplineReportController::class, 'export'])->name('reports.pic-discipline.export');
});
Route::middleware(['auth', 'role:ADMIN,KOORDINATOR'])->group(function () {
    Route::post('/pic-discipline/entries/{entry}', [PicDisciplineEntryController::class, 'update'])->name('pic-discipline.entries.update');
});

Route::middleware([
    'auth',
    'role:ADMIN,KOORDINATOR,SUPERVISOR',
])->group(function () {
    Route::resource('machines', MachineController::class);
    Route::put('/machines/{machine}', [MachineController::class, 'update'])->name('machines.update');
    Route::get('/machines/{machine}/edit', [MachineController::class, 'edit'])->name('machines.edit');
    Route::get('/machines/import', [MachineController::class, 'importForm'])->name('machines.import.form');
    Route::post('/machines/import', [MachineController::class, 'import'])->name('machines.import');

    Route::resource('groups', GroupController::class)->except(['show']);
    Route::post('/small-pm-rows/import', [SmallPmRowController::class, 'import'])->name('small-pm-rows.import');
    Route::resource('small-pm-rows', SmallPmRowController::class);

    Route::resource('greasings', GreasingController::class)->except(['index']);
    Route::post('/greasings/import', [GreasingController::class, 'import'])->name('greasings.import');
    Route::post('/greasings/{greasing}/assign-pic', [GreasingController::class, 'assignPic'])->name('greasings.assign-pic');

    Route::post('/greasing-points/import', [GreasingPointController::class, 'import'])->name('greasing-points.import');
    Route::post('/greasing-points/generate', [GreasingPointController::class, 'generate'])->name('greasing-points.generate');
    Route::resource('greasing-points', GreasingPointController::class)->except(['show']);
    Route::post('/greasing-schedules/toggle-week', [GreasingScheduleController::class, 'toggleWeek'])->name('greasing-schedules.toggle-week');
    Route::post('/greasing-schedules/group-pic', [GreasingScheduleController::class, 'setGroupPic'])->name('greasing-schedules.group-pic');

    // Sparepart Planning (Mandatory Sparepart + Estimasi Kebutuhan). The
    // group is ADMIN/KOORDINATOR/SUPERVISOR (PIC excluded); SUPERVISOR is
    // read-only via RoleMiddleware and the controller re-checks every write.
    Route::get('/sparepart-planning', [SparepartPlanningController::class, 'index'])->name('sparepart-planning.index');
    Route::get('/sparepart-planning/export', [SparepartPlanningController::class, 'export'])->name('sparepart-planning.export');
    Route::post('/sparepart-planning/mandatory', [SparepartPlanningController::class, 'store'])->name('sparepart-planning.store');
    Route::get('/sparepart-planning/mandatory/{mandatorySparepart}/edit', [SparepartPlanningController::class, 'edit'])->name('sparepart-planning.edit');
    Route::put('/sparepart-planning/mandatory/{mandatorySparepart}', [SparepartPlanningController::class, 'update'])->name('sparepart-planning.update');
    Route::delete('/sparepart-planning/mandatory/{mandatorySparepart}', [SparepartPlanningController::class, 'destroy'])->name('sparepart-planning.destroy');

    // Sparepart Injection (tab of Master > Sparepart). PIC excluded by this
    // group; SUPERVISOR limited to the GET index/show pages by RoleMiddleware.
    Route::get('/sparepart-injection', [SparepartInjectionController::class, 'index'])->name('sparepart-injection.index');
    Route::post('/sparepart-injection', [SparepartInjectionController::class, 'store'])->name('sparepart-injection.store');
    Route::get('/sparepart-injection/{import}', [SparepartInjectionController::class, 'show'])->name('sparepart-injection.show')->whereNumber('import');

    Route::resource('spareparts', SparepartController::class);
    Route::post('/spareparts/import', [SparepartController::class, 'import'])->name('spareparts.import');

    Route::resource('machine-measurements', MachineMeasurementController::class);
    Route::post('/machine-measurements/import', [MachineMeasurementController::class, 'import'])->name('machine-measurements.import');

    Route::resource('machine-problems', MachineProblemController::class);
    Route::post('/machine-problems/import', [MachineProblemController::class, 'import'])->name('machine-problems.import');
    Route::get('/machine-problems/check-duplicate', [MachineProblemController::class, 'checkDuplicate'])->name('machine-problems.checkDuplicate');
    Route::get('/machine-problems/by-type/{type}', [MachineProblemController::class, 'getByType']);

    Route::resource('machine-problem-findings', MachineProblemFindingController::class);
    Route::post('/machine-problem-findings/import', [MachineProblemFindingController::class, 'import'])->name('machine-problem-findings.import');

    Route::resource('machine-checklists', MachineChecklistController::class);
    Route::post('/machine-checklists/import', [MachineChecklistController::class, 'import'])->name('machine-checklists.import');

    Route::resource('pm-schedules', PMScheduleController::class);
    Route::post('/pm-schedules/import', [PMScheduleController::class, 'import'])->name('pm-schedules.import');
    Route::post('/pm-schedules/{pmSchedule}/assign-pic', [PMScheduleController::class, 'assignPic'])->name('pm-schedules.assign-pic');
    Route::post('/pm-schedules/{pmSchedule}/revert-to-open', [PMScheduleController::class, 'revertToOpen'])->name('pm-schedules.revert-to-open');

    // Manual Activity — start / edit from the Activity Control
    // Panel. ADMIN / KOORDINATOR only; the controller re-checks the role and
    // area scope. PM / Greasing / Oil Audit are not mutated here.
    Route::post('/today-activity/manual', [TodayActivityController::class, 'storeManual'])->name('today-activity.manual.store');
    Route::patch('/today-activity/manual/{manualActivity}', [TodayActivityController::class, 'updateManual'])->name('today-activity.manual.update');
    // PIC availability — mark a NOT-STARTED PIC inactive for today / clear it.
    Route::post('/today-activity/inactive', [TodayActivityController::class, 'setInactive'])->name('today-activity.inactive.set');
    Route::delete('/today-activity/inactive/{picAvailability}', [TodayActivityController::class, 'clearInactive'])->name('today-activity.inactive.clear');

    Route::get('/import-templates', [ImportTemplateController::class, 'index'])->name('import-templates');
    Route::get('/import-templates/{type}', [ImportTemplateController::class, 'download'])->name('import-templates.download');
});

Route::middleware([
    'auth',
    'role:ADMIN,KOORDINATOR,PIC,SUPERVISOR',
])->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    Route::get('/today-activity', [TodayActivityController::class, 'index'])->name('today-activity.index');
    // Monitor-only finish, never completes module work. PIC is limited to their own account in the controller.
    Route::post('/today-activity/finish', [TodayActivityController::class, 'finishActivity'])->name('today-activity.finish');

    Route::get('spareparts', [SparepartController::class, 'index'])->name('spareparts.index');

    Route::resource('pm-schedules', PMScheduleController::class)->except(['create', 'store', 'destroy', 'import']);
    Route::get('/pm-schedules/{pmSchedule}/checklist', [PMScheduleController::class, 'checklist'])->name('pm-schedules.checklist');
    Route::post('/pm-schedules/{pmSchedule}/checklist', [PMScheduleController::class, 'saveChecklist'])->name('pm-schedules.checklist.save');
    Route::post('/pm-schedules/{pmSchedule}/start', [PMScheduleController::class, 'start'])->name('pm-schedules.start');
    Route::get('/pm-schedules/{pmSchedule}/pdf', [PMScheduleController::class, 'exportPdf'])->name('pm-schedules.pdf');

    Route::get('/reports/pm', [PMReportController::class, 'index'])->name('reports.pm');
    Route::get('/reports/greasing', [GreasingReportController::class, 'index'])->name('reports.greasing');
    Route::get('/reports/sparepart', [SparepartReportController::class, 'index'])->name('reports.sparepart');
    Route::get('/reports/machine', [MachineReportController::class, 'index'])->name('reports.machine');
    Route::get('/reports/problem', [ProblemReportController::class, 'index'])->name('reports.problem');
    Route::get('/reports/cost', [CostReportController::class, 'index'])->name('reports.cost');

    Route::get('/greasings', [GreasingController::class, 'index'])->name('greasings.index');
    Route::post('/greasings/{greasing}/start', [GreasingController::class, 'start'])->name('greasings.start');
    Route::get('/greasings/{greasing}/execute', [GreasingController::class, 'execute'])->name('greasings.execute');
    Route::post('/greasings/{greasing}/execute', [GreasingController::class, 'storeExecution'])->name('greasings.execute.store');
    Route::post('/greasings/{greasing}/findings', [GreasingController::class, 'storeFinding'])->name('greasings.findings.store');
    Route::patch('/greasings/{greasing}/findings/{finding}', [GreasingController::class, 'updateFinding'])->name('greasings.findings.update');
    Route::delete('/greasings/{greasing}/findings/{finding}', [GreasingController::class, 'destroyFinding'])->name('greasings.findings.destroy');

    Route::get('/greasing-schedules', [GreasingScheduleController::class, 'index'])->name('greasing-schedules.index');
    Route::get('/greasing-schedules/full', [GreasingScheduleController::class, 'full'])->name('greasing-schedules.full');
    Route::get('/greasing-schedules/{greasing}/execute', [GreasingScheduleController::class, 'execute'])->name('greasing-schedules.execute');
    Route::post('/greasing-schedules/{greasing}/execute', [GreasingScheduleController::class, 'saveChecklist'])->name('greasing-schedules.execute.store');
    Route::get('/greasing-findings', [GreasingFindingController::class, 'index'])->name('greasing-findings.index');

    Route::get('/oil-level-monitoring', [OilLevelMonitoringController::class, 'index'])->name('oil-level-monitoring.index');
    Route::get('/oil-level-monitoring/overview-data', [OilLevelMonitoringController::class, 'overviewData'])->name('oil-level-monitoring.overview-data');
    Route::get('/oil-level-monitoring/{machine:machine_number}', [OilLevelMonitoringController::class, 'show'])->name('oil-level-monitoring.show');
    Route::get('/oil-level-monitoring/{machine:machine_number}/data', [OilLevelMonitoringController::class, 'data'])->name('oil-level-monitoring.data');
});

// Oil Audit is a permanent WWD-only business rule (see OilAudit::AREA), not
// something that scales to every area — the extra 'area:WWD' middleware
// enforces it declaratively alongside the base-role check, since
// OilAuditController itself has no per-user area check of its own.
Route::middleware([
    'auth',
    'role:ADMIN,KOORDINATOR,PIC,SUPERVISOR',
    'area:WWD',
])->group(function () {
    Route::get('/oil-audits/scan', [OilAuditController::class, 'scan'])->name('oil-audits.scan');
    Route::post('/oil-audits/start', [OilAuditController::class, 'startDaily'])->name('oil-audits.start-daily');
    Route::get('/oil-audits/entry/{machineNumber}', [OilAuditController::class, 'entry'])->name('oil-audits.entry');
    Route::post('/oil-audits', [OilAuditController::class, 'store'])->name('oil-audits.store');
    Route::get('/oil-audit-report', [OilAuditController::class, 'action'])->name('oil-audits.report');
    Route::get('/oil-audit-report/more', [OilAuditController::class, 'actionMore'])->name('oil-audits.report.more');
    Route::post('/oil-audit-report/start', [OilAuditController::class, 'startDailyAction'])->name('oil-audits.report.start-daily');
    Route::get('/oil-audit-report/{machineNumber}', [OilAuditController::class, 'history'])->name('oil-audits.history');
    Route::delete('/oil-audits/{oilAudit}', [OilAuditController::class, 'destroy'])->name('oil-audits.destroy');
    Route::post('/oil-audits/priority/{machine}', [OilAuditController::class, 'markPriority'])->name('oil-audits.priority.mark');
    Route::delete('/oil-audits/priority/{priority}', [OilAuditController::class, 'clearPriority'])->name('oil-audits.priority.clear');
    Route::put('/oil-audits/{oilAudit}/condition', [OilAuditController::class, 'updateCondition'])->name('oil-audits.condition.update');
    Route::post('/oil-audits/{oilAudit}/follow-up', [OilAuditController::class, 'storeFollowUp'])->name('oil-audits.follow-up.store');
    Route::put('/oil-audits/{oilAudit}/follow-up', [OilAuditController::class, 'updateFollowUp'])->name('oil-audits.follow-up.update');
    Route::delete('/oil-audits/{oilAudit}/follow-up', [OilAuditController::class, 'destroyFollowUp'])->name('oil-audits.follow-up.destroy');

    Route::get('/reports/oil-audit', [OilAuditReportController::class, 'index'])->name('reports.oil-audit');
    Route::get('/reports/gearbox', [GearboxReportController::class, 'index'])->name('reports.gearbox');
});

// Manual rows and PM row remarks of Gearbox Report Data (WWD-only). The prefix is deliberately not
// `reports.`, which RoleMiddleware would open to SUPERVISOR for GET.
Route::middleware(['auth', 'role:ADMIN,KOORDINATOR,PIC', 'area:WWD'])->group(function () {
    Route::resource('gearbox-records', GearboxRecordController::class)->except(['index', 'show']);
    Route::get('/gearbox-pm-remarks/{pmSchedule}/edit', [GearboxPmRemarkController::class, 'edit'])->name('gearbox-pm-remarks.edit');
    Route::put('/gearbox-pm-remarks/{pmSchedule}', [GearboxPmRemarkController::class, 'update'])->name('gearbox-pm-remarks.update');
});

// Action Predictive (Vibration / Air Leaked WOs + dashboard). Every role that
// can see the module is listed here; SUPERVISOR is view-only through
// RoleMiddleware (only predictive.index / predictive.show are GET pages with
// the .index/.show suffix). Area scope and per-action rights (claim = PIC,
// action = the claiming PIC, reopen = ADMIN or KOORDINATOR, create/edit/delete/import = ADMIN or
// KOORDINATOR of the area) are enforced again inside PredictiveController and
// PredictiveWorkOrder, so a forged URL or POST cannot cross areas.
Route::middleware(['auth', 'role:ADMIN,KOORDINATOR,PIC,SUPERVISOR'])->prefix('predictive')->name('predictive.')->group(function () {
    Route::get('/', [PredictiveController::class, 'index'])->name('index');
    Route::get('/machines', [PredictiveController::class, 'machines'])->name('machines');
    Route::post('/start', [PredictiveController::class, 'start'])->name('start');
    Route::post('/work-orders', [PredictiveController::class, 'store'])->name('store');
    Route::post('/import', [PredictiveController::class, 'import'])->name('import');
    Route::get('/work-orders/{workOrder}', [PredictiveController::class, 'show'])->name('show')->whereNumber('workOrder');
    Route::put('/work-orders/{workOrder}', [PredictiveController::class, 'update'])->name('update')->whereNumber('workOrder');
    Route::delete('/work-orders/{workOrder}', [PredictiveController::class, 'destroy'])->name('destroy')->whereNumber('workOrder');
    Route::post('/work-orders/{workOrder}/claim', [PredictiveController::class, 'claim'])->name('claim')->whereNumber('workOrder');
    Route::post('/work-orders/{workOrder}/action', [PredictiveController::class, 'storeAction'])->name('action')->whereNumber('workOrder');
    Route::post('/work-orders/{workOrder}/reopen', [PredictiveController::class, 'reopen'])->name('reopen')->whereNumber('workOrder');

    // Data Predictive tab. The list is predictive.index?tab=data.
    Route::post('/data', [PredictiveDataController::class, 'store'])->name('data.store');
    Route::post('/data/import', [PredictiveDataController::class, 'import'])->name('data.import');
    Route::put('/data/{data}', [PredictiveDataController::class, 'update'])->name('data.update')->whereNumber('data');
    Route::delete('/data/{data}', [PredictiveDataController::class, 'destroy'])->name('data.destroy')->whereNumber('data');
});

// Predictive Problem / Finding master (one list per category and area).
// ADMIN manages every area, KOORDINATOR only their own (re-checked per write
// in PredictiveOptionController). SUPERVISOR, PIC and GUEST are not in this group.
Route::middleware(['auth', 'role:ADMIN,KOORDINATOR'])->prefix('predictive/master')->name('predictive.master.')->group(function () {
    Route::get('/', [PredictiveOptionController::class, 'index'])->name('index');
    Route::post('/import', [PredictiveOptionController::class, 'import'])->name('import');
    Route::post('/problems', [PredictiveOptionController::class, 'storeProblem'])->name('problems.store');
    Route::put('/problems/{problem}', [PredictiveOptionController::class, 'updateProblem'])->name('problems.update')->whereNumber('problem');
    Route::delete('/problems/{problem}', [PredictiveOptionController::class, 'destroyProblem'])->name('problems.destroy')->whereNumber('problem');
    Route::post('/problems/{problem}/findings', [PredictiveOptionController::class, 'storeFinding'])->name('findings.store')->whereNumber('problem');
    Route::put('/findings/{finding}', [PredictiveOptionController::class, 'updateFinding'])->name('findings.update')->whereNumber('finding');
    Route::delete('/findings/{finding}', [PredictiveOptionController::class, 'destroyFinding'])->name('findings.destroy')->whereNumber('finding');
});

// PM Pending: finished-PM remarks that read like leftover work, tracked
// through the PR flow. SUPERVISOR is view-only through RoleMiddleware (only
// pm-pending.index is a GET page); PIC may view; ADMIN or the KOORDINATOR of
// the PM's area may write, re-checked in PmPendingController.
Route::middleware(['auth', 'role:ADMIN,KOORDINATOR,PIC,SUPERVISOR'])->prefix('pm-pending')->name('pm-pending.')->group(function () {
    Route::get('/', [PmPendingController::class, 'index'])->name('index');
    Route::post('/pm/{pmSchedule}/track', [PmPendingController::class, 'track'])->name('track')->whereNumber('pmSchedule');
    Route::post('/pm/{pmSchedule}/ignore', [PmPendingController::class, 'ignore'])->name('ignore')->whereNumber('pmSchedule');
    Route::put('/items/{pmPendingItem}', [PmPendingController::class, 'update'])->name('update')->whereNumber('pmPendingItem');
    Route::post('/items/{pmPendingItem}/reopen', [PmPendingController::class, 'reopen'])->name('reopen')->whereNumber('pmPendingItem');
    Route::post('/keywords', [PmPendingController::class, 'storeKeyword'])->name('keywords.store');
    Route::delete('/keywords/{pmPendingKeyword}', [PmPendingController::class, 'destroyKeyword'])->name('keywords.destroy')->whereNumber('pmPendingKeyword');
});

require __DIR__.'/settings.php';
// require __DIR__.'/auth.php'; // pastikan ada
