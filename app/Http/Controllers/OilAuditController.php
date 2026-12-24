<?php

namespace App\Http\Controllers;

use App\Exceptions\DuplicateOilAuditException;
use App\Http\Controllers\Concerns\HandlesActivityConflict;
use App\Models\ActivityMonitorClosure;
use App\Models\Machine;
use App\Models\MachineOilPriority;
use App\Models\OilAudit;
use App\Models\OilAuditFollowUp;
use App\Models\User;
use App\Services\ActiveActivityResolver;
use App\Services\MachineOilPriorityService;
use App\Services\OilAuditCreateService;
use App\Services\OilAuditFollowUpService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class OilAuditController extends Controller
{
    use HandlesActivityConflict;

    // Single source of truth moved to OilAudit::AREA / OilAudit::machineTypes()
    // (Task 2 — reused by the offline sync handler); kept as local aliases
    // so the rest of this controller's code is untouched.
    private const AUDIT_AREA = OilAudit::AREA;

    private const ACTION_CARD_CONDITIONS = ['HAMPIR_GARIS', 'PAS_GARIS', 'KRITIS'];

    /**
     * Machine-type whitelist is DB-backed (machine_maintenance_requirements),
     * so it can't be a class constant — use this method wherever the old
     * self::AUDIT_MACHINE_TYPES constant used to be referenced.
     *
     * @return array<int, string>
     */
    private static function auditMachineTypes(): array
    {
        return OilAudit::machineTypes();
    }

    /**
     * The activity source ("OIL_AUDIT", "PM", ...) this PIC currently has
     * active, or null. Single place both the daily-start prompt and its
     * START endpoint check, so the two always agree with each other and
     * with ActiveActivityResolver (the "one active activity per PIC" source
     * of truth used everywhere else in the app).
     */
    private function currentActivitySource(User $user): ?string
    {
        return app(ActiveActivityResolver::class)->currentFor($user)?->source;
    }

    /**
     * Oil Audit / Oil Audit Action have no per-instance row — their closure
     * (see ActivityMonitorClosure) is keyed only by the PIC, unlike PM /
     * Greasing / Manual which each get their own record id. So a closure
     * from an EARLIER instance (finished, then the PIC restarted the same
     * source later the same day) must be cleared the moment a fresh start
     * is recorded — otherwise it would (a) keep the brand new instance
     * looking permanently "finished" and (b) collide with the unique
     * (source, source_key, business_date) index the next time it is
     * finished again.
     */
    private function clearStaleClosure(string $source, User $user): void
    {
        ActivityMonitorClosure::where('source', $source)
            ->where('source_key', (string) $user->id)
            ->whereDate('business_date', today())
            ->delete();
    }

    public function scan(Request $request): View
    {
        $user = $request->user();

        // The daily Start prompt is PIC-only and reflects whether Oil Audit
        // is this PIC's CURRENT activity right now (not merely "started at
        // some point today") — so it reappears if the PIC started Oil Audit,
        // then moved to a different activity, and comes back here. It does
        // not gate access to the page — NO simply dismisses it and the
        // existing scan workflow is untouched.
        return view('oil-audits.scan', [
            'promptStart' => $user->isPic() && $this->currentActivitySource($user) !== 'OIL_AUDIT',
            // FreeDOMS offline-first (Task 7): the in-scope machine list and
            // condition options are embedded on the page so
            // resources/js/oil-audits/scan.js can populate the offline
            // machine cache (Task 3's MasterDataCache) without a separate
            // request. Purely additive — nothing here changes scan()'s
            // existing behavior/response for anyone online. Kept minimal
            // (only the fields OIL_AUDIT_CREATE actually needs), never the
            // whole machines table.
            'offlineMachines' => Machine::where('area', self::AUDIT_AREA)
                ->whereIn('machine_type', self::auditMachineTypes())
                ->orderBy('machine_number')
                ->get(['id', 'machine_number', 'machine_type', 'area']),
            'offlineConditions' => OilAudit::CONDITION_LABELS,
            // Machines already audited today (business date), so the offline
            // duplicate guard also knows about audits made on other devices.
            'offlineAuditedToday' => [
                'date' => today()->toDateString(),
                'machine_ids' => OilAudit::where('audit_date', today()->toDateString())->pluck('machine_id')->all(),
            ],
        ]);
    }

    /**
     * Records this PIC's Oil Audit activity start for the current day.
     * Writes only users.oil_audit_started_at — no oil_audits row, no
     * follow-up, no status is touched. A no-op while Oil Audit is already
     * this PIC's current activity (so a double submit cannot overwrite the
     * current start time), but re-activates Oil Audit — going through the
     * usual one-active-activity conflict check — once the PIC has moved on
     * to something else and comes back to start it again.
     */
    public function startDaily(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'started_at' => ['required', 'date'],
        ]);

        $user = $request->user();

        if ($this->currentActivitySource($user) !== 'OIL_AUDIT') {
            $startedAt = Carbon::parse($validated['started_at']);

            // One active activity per PIC — checked across every activity
            // source. Unless END & START is already confirmed, bounce back
            // with the confirmation payload.
            if (! $request->boolean('confirm_end_start')) {
                $current = $this->activityConflictFor($user);

                if ($current) {
                    return redirect()
                        ->route('oil-audits.scan')
                        ->with('activity_conflict', $this->activityConflictPayload(
                            $current,
                            route('oil-audits.start-daily'),
                            $startedAt,
                        ));
                }
            } else {
                $startedAt = $this->confirmedStartTime($user, $startedAt);
            }

            $user->update(['oil_audit_started_at' => $startedAt]);
            $this->clearStaleClosure('OIL_AUDIT', $user);
        }

        return redirect()
            ->route('oil-audits.scan')
            ->with('success', 'Oil Audit activity started. You can begin scanning machines.');
    }

    /**
     * Records this PIC's Oil Audit Action activity start for the current
     * day. Same shape and guarantees as startDaily(): writes only
     * users.oil_audit_action_started_at, touches no audit / problem /
     * action-taken / follow-up / status / history data, and is a no-op
     * while Oil Audit Action is already this PIC's current activity — but
     * re-activates it once the PIC has moved on and comes back.
     */
    public function startDailyAction(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'started_at' => ['required', 'date'],
        ]);

        $user = $request->user();

        if ($this->currentActivitySource($user) !== 'OIL_AUDIT_ACTION') {
            $startedAt = Carbon::parse($validated['started_at']);

            // One active activity per PIC — checked across every activity
            // source. Unless END & START is already confirmed, bounce back
            // with the confirmation payload.
            if (! $request->boolean('confirm_end_start')) {
                $current = $this->activityConflictFor($user);

                if ($current) {
                    return redirect()
                        ->route('oil-audits.report')
                        ->with('activity_conflict', $this->activityConflictPayload(
                            $current,
                            route('oil-audits.report.start-daily'),
                            $startedAt,
                        ));
                }
            } else {
                $startedAt = $this->confirmedStartTime($user, $startedAt);
            }

            $user->update(['oil_audit_action_started_at' => $startedAt]);
            $this->clearStaleClosure('OIL_AUDIT_ACTION', $user);
        }

        return redirect()
            ->route('oil-audits.report')
            ->with('success', 'Oil Audit Action activity dimulai.');
    }

    public function entry(string $machineNumber): View|RedirectResponse
    {
        $machine = Machine::with(['latestOilAudit.followUp', 'activeOilPriorities'])
            ->where('machine_number', trim($machineNumber))
            ->where('area', self::AUDIT_AREA)
            ->whereIn('machine_type', self::auditMachineTypes())
            ->firstOrFail();

        // Same "one audit per machine per business date" rule as
        // OilAuditCreateService::create(), checked here too so the warning
        // shows the moment a machine is scanned/typed — before the PIC
        // even reaches the condition-selection step — instead of only
        // after they pick a condition and submit. latestOilAudit is
        // already eager-loaded above, so this costs no extra query.
        if ($machine->latestOilAudit && $machine->latestOilAudit->audit_date === now()->toDateString()) {
            return redirect()
                ->route('oil-audits.scan')
                ->with('error', DuplicateOilAuditException::forMachine($machine->machine_number)->getMessage());
        }

        $pantauStreak = OilAudit::pantauStreak($machine->id);
        $needsOilRefillReminder = $pantauStreak >= OilAudit::PANTAU_REFILL_REMINDER_AT;

        return view('oil-audits.entry', compact('machine', 'pantauStreak', 'needsOilRefillReminder'));
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate(OilAuditCreateService::rules());

        $machine = Machine::whereKey($validated['machine_id'])
            ->where('area', self::AUDIT_AREA)
            ->whereIn('machine_type', self::auditMachineTypes())
            ->firstOrFail();
        $user = $request->user();

        try {
            app(OilAuditCreateService::class)->create($machine, $user, $validated['condition']);
        } catch (DuplicateOilAuditException $e) {
            return redirect()
                ->route('oil-audits.scan')
                ->with('error', $e->getMessage());
        }

        return redirect()
            ->route('oil-audits.scan')
            ->with('success', "Audit oli {$machine->machine_number} berhasil disimpan. Siap scan mesin berikutnya.");
    }

    /**
     * Oil Audit Action — follow-up monitoring page. AUDIT-CENTRIC: 1 row =
     * 1 audit record. A machine audited 5 times legitimately produces 5
     * rows here — this is the whole point of the page (every audit event
     * needs its own follow-up decision), unlike OilAuditReportController
     * (machine-centric, 1 row = 1 machine, latest audit only).
     *
     * The query starts FROM OilAudit, not Machine: a machine with zero
     * audits has no OilAudit row to join back from, so it is naturally
     * absent — no whereHas/whereDoesntHave needed for that exclusion.
     *
     * Sort: audited_at DESC (newest first) with `id` DESC as a
     * deterministic tie-breaker for same-timestamp audits.
     */
    public function action(Request $request): View
    {
        $query = $this->filteredAuditQuery($request);

        // --- Summary — audit-centric, same filtered scope as the table.
        // Never counts machines as if they were audits. ---
        $totalAudit = (clone $query)->count();
        $findingsQuery = (clone $query)->whereIn('condition', OilAudit::followUpConditions());
        $totalFinding = (clone $findingsQuery)->count();
        $findingsWithAction = (clone $findingsQuery)->whereHas('followUp')->count();

        // Avg. Action Duration per condition. Its own query, not $findingsQuery:
        // the breakdown includes PANTAU (oil-refill-only action), while
        // followUpConditions()/$findingsQuery above stay scoped to conditions
        // that require follow-up, for Total Finding / Findings With Action Date.
        $breakdownConditions = array_diff(array_keys(OilAudit::CONDITION_LABELS), ['OKE']);

        $durationsByCondition = (clone $query)
            ->whereIn('condition', $breakdownConditions)
            ->whereHas('followUp')
            ->with('followUp')
            ->get()
            ->groupBy('condition');

        $actionDurationByCondition = collect($breakdownConditions)
            ->filter(fn ($code) => $durationsByCondition->has($code))
            ->map(fn ($code) => [
                'code' => $code,
                'label' => OilAudit::CONDITION_LABELS[$code],
                'value' => round(
                    $durationsByCondition[$code]
                        ->map(fn (OilAudit $audit) => abs(Carbon::parse($audit->audited_at)
                            ->diffInDays(Carbon::parse($audit->followUp->actioned_at))))
                        ->avg(),
                    1
                ),
            ])
            ->values();

        $pending = (clone $query)->whereIn('condition', self::ACTION_CARD_CONDITIONS)->whereDoesntHave('followUp')->count();
        $critical = (clone $query)->where('condition', 'KRITIS')->whereDoesntHave('followUp')->count();
        $today = (clone $query)->whereDate('audited_at', today())->count();

        $summary = [
            'total_audit' => $totalAudit,
            'total_finding' => $totalFinding,
            'findings_with_action' => $findingsWithAction,
            'action_duration_by_condition' => $actionDurationByCondition,
            'pending' => $pending,
            'critical' => $critical,
            'today' => $today,
        ];

        $audits = (clone $query)
            ->with(['followUp.problems.findings'])
            ->orderByDesc('audited_at')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        $pics = OilAudit::where('area', self::AUDIT_AREA)
            ->whereIn('machine_type', self::auditMachineTypes())
            ->whereNotNull('audited_by_name')
            ->select('audited_by_name')
            ->distinct()
            ->orderBy('audited_by_name')
            ->pluck('audited_by_name');

        $actionPics = OilAuditFollowUp::query()
            ->whereHas('oilAudit', fn (Builder $q) => $q
                ->where('area', self::AUDIT_AREA)
                ->whereIn('machine_type', self::auditMachineTypes()))
            ->whereNotNull('pic_name')
            ->distinct()
            ->orderBy('pic_name')
            ->pluck('pic_name');

        $pendingAudits = OilAudit::query()
            ->where('area', self::AUDIT_AREA)
            ->whereIn('machine_type', self::auditMachineTypes())
            ->whereIn('condition', self::ACTION_CARD_CONDITIONS)
            ->whereDoesntHave('followUp')
            ->with('machine.activeOilPriorities')
            ->latest('audited_at')
            ->limit(8)
            ->get();

        // Same scope as the Open follow-ups card: not narrowed by the filter form.
        $refillDue = OilAudit::refillDueMachines(OilAudit::query()
            ->where('area', self::AUDIT_AREA)
            ->whereIn('machine_type', self::auditMachineTypes()));

        // Every machine with an active priority, whatever its latest audit
        // says: the Open follow-ups card only shows a priority when the
        // machine also has a pending level finding. Oldest mark first.
        $priorityMachines = Machine::query()
            ->where('area', self::AUDIT_AREA)
            ->whereIn('machine_type', self::auditMachineTypes())
            ->whereHas('activeOilPriorities')
            ->with(['activeOilPriorities', 'latestOilAudit'])
            ->get()
            ->sortBy(fn (Machine $machine) => $machine->activeOilPriorities->min('marked_at'))
            ->values();

        // Daily Start prompt — PIC-only, mirrors the Oil Audit scan menu:
        // reflects whether Oil Audit Action is CURRENT right now, not just
        // "started at some point today" (see scan() above). Purely
        // additive: it does not gate the page.
        $user = $request->user();
        $promptStart = $user->isPic() && $this->currentActivitySource($user) !== 'OIL_AUDIT_ACTION';

        return view('oil-audits.action', compact(
            'audits',
            'pics',
            'actionPics',
            'summary',
            'pendingAudits',
            'refillDue',
            'priorityMachines',
            'promptStart'
        ));
    }

    /**
     * Infinite-scroll continuation for the mobile Action list — called by
     * resources/js/oil-audits/action.js once the user scrolls near the
     * bottom. Reuses the exact same filtered, sorted, scoped query as
     * action() (so results can never diverge from what the first page
     * already showed), but deliberately skips the summary / pendingAudits /
     * pics work above: none of that changes page to page, so there is no
     * reason to redo it on every scroll.
     *
     * Desktop is unaffected — it still renders entirely through action()
     * and $audits->links().
     */
    public function actionMore(Request $request): JsonResponse
    {
        $page = max(1, $request->integer('page', 1));

        $audits = $this->filteredAuditQuery($request)
            ->with(['followUp.problems.findings'])
            ->orderByDesc('audited_at')
            ->orderByDesc('id')
            ->paginate(20, ['*'], 'page', $page);

        $canDeleteAudit = $request->user()->isAdmin() || $request->user()->isKoordinator();

        $html = $audits->getCollection()
            ->map(fn (OilAudit $audit) => view('oil-audits.partials.action-mobile-card', [
                'audit' => $audit,
                'canDeleteAudit' => $canDeleteAudit,
            ])->render())
            ->implode('');

        return response()->json([
            'html' => $html,
            'has_more' => $audits->hasMorePages(),
            'next_page' => $audits->hasMorePages() ? $page + 1 : null,
        ]);
    }

    /**
     * Base + filters for the audit-centric Action query. Every filter here
     * operates directly on oil_audits columns (or its own followUp/
     * followUp.problems relations) — never on Machine — since the base
     * model is OilAudit itself.
     */
    /**
     * Months (1-12) picked in the multi-select Month filter. A single
     * legacy `?month=5` still works through the array cast.
     *
     * @return list<int>
     */
    private function selectedMonths(Request $request, string $key = 'month'): array
    {
        return collect((array) $request->input($key))
            ->filter(fn ($m) => is_scalar($m) && ctype_digit((string) $m) && (int) $m >= 1 && (int) $m <= 12)
            ->map(fn ($m) => (int) $m)
            ->unique()
            ->sort()
            ->values()
            ->all();
    }

    /**
     * Conditions picked in the multi-select Condition filter, restricted to
     * known condition keys. A single legacy `?condition=KRITIS` still works
     * through the array cast.
     *
     * @return list<string>
     */
    private function selectedConditions(Request $request): array
    {
        return collect((array) $request->input('condition'))
            ->filter(fn ($c) => is_string($c) && array_key_exists($c, OilAudit::CONDITION_LABELS))
            ->unique()
            ->values()
            ->all();
    }

    /**
     * The given Y-m-d date string, or null when missing/malformed (so a bad
     * query param is ignored instead of erroring).
     */
    private function validDate(mixed $value): ?string
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }

        try {
            return Carbon::createFromFormat('Y-m-d', $value)->format('Y-m-d') === $value ? $value : null;
        } catch (\Throwable) {
            return null;
        }
    }

    private function filteredAuditQuery(Request $request): Builder
    {
        return OilAudit::query()
            ->where('area', self::AUDIT_AREA)
            ->whereIn('machine_type', self::auditMachineTypes())
            ->when($request->filled('search'), function (Builder $query) use ($request) {
                $search = $request->string('search')->trim()->toString();

                $query->where(function (Builder $q) use ($search) {
                    $q->where('machine_number', 'like', "%{$search}%")
                        ->orWhere('machine_type', 'like', "%{$search}%")
                        ->orWhereHas('followUp', function (Builder $followUpQuery) use ($search) {
                            $followUpQuery->where('problem', 'like', "%{$search}%")
                                ->orWhereHas(
                                    'problems',
                                    fn (Builder $problemQuery) => $problemQuery->where('problem', 'like', "%{$search}%")
                                )
                                ->orWhereHas(
                                    'problems.findings',
                                    fn (Builder $findingQuery) => $findingQuery->where('finding', 'like', "%{$search}%")
                                );
                        });
                });
            })
            ->when(
                $this->validDate($request->input('date_from')),
                fn (Builder $query, string $date) => $query->whereDate('audited_at', '>=', $date)
            )
            ->when(
                $this->validDate($request->input('date_to')),
                fn (Builder $query, string $date) => $query->whereDate('audited_at', '<=', $date)
            )
            ->when(
                $this->validDate($request->input('action_date_from')),
                fn (Builder $query, string $date) => $query->whereHas('followUp', fn (Builder $q) => $q->whereDate('actioned_at', '>=', $date))
            )
            ->when(
                $this->validDate($request->input('action_date_to')),
                fn (Builder $query, string $date) => $query->whereHas('followUp', fn (Builder $q) => $q->whereDate('actioned_at', '<=', $date))
            )
            ->when(
                $request->filled('year'),
                fn (Builder $query) => $query->whereYear('audited_at', (int) $request->input('year'))
            )
            ->when(
                $this->selectedMonths($request) !== [],
                fn (Builder $query) => $query->where(function (Builder $q) use ($request) {
                    foreach ($this->selectedMonths($request) as $month) {
                        $q->orWhereMonth('audited_at', $month);
                    }
                })
            )
            ->when(
                $this->selectedConditions($request) !== [],
                fn (Builder $query) => $query->whereIn('condition', $this->selectedConditions($request))
            )
            ->when(
                $request->filled('pic'),
                fn (Builder $query) => $query->where('audited_by_name', $request->input('pic'))
            )
            ->when(
                $request->filled('action_pic'),
                fn (Builder $query) => $query->whereHas('followUp', fn (Builder $q) => $q->where('pic_name', $request->input('action_pic')))
            )
            ->when(
                $request->filled('action_year'),
                fn (Builder $query) => $query->whereHas('followUp', fn (Builder $q) => $q->whereYear('actioned_at', (int) $request->input('action_year')))
            )
            ->when(
                $this->selectedMonths($request, 'action_month') !== [],
                fn (Builder $query) => $query->whereHas('followUp', function (Builder $q) use ($request) {
                    $q->where(function (Builder $months) use ($request) {
                        foreach ($this->selectedMonths($request, 'action_month') as $month) {
                            $months->orWhereMonth('actioned_at', $month);
                        }
                    });
                })
            )
            ->when($request->filled('finding_status'), function (Builder $query) use ($request) {
                $status = $request->input('finding_status');

                if ($status === 'NO_FINDING') {
                    $query->whereNotIn('condition', OilAudit::followUpConditions());
                } elseif ($status === 'OPEN') {
                    $query->whereIn('condition', OilAudit::followUpConditions())->whereDoesntHave('followUp');
                } elseif ($status === 'COMPLETED') {
                    $query->whereIn('condition', OilAudit::followUpConditions())->whereHas('followUp');
                }
            })
            // "See all" of the Open follow-ups card: the same three conditions
            // the card counts (Hampir Garis, Pas Garis, Kritis), not Oli Keruh
            // or Level Glass Burem.
            ->when($request->boolean('follow_up'), function (Builder $query) {
                $query->whereIn('condition', self::ACTION_CARD_CONDITIONS)->whereDoesntHave('followUp');
            });
    }

    /**
     * History can be opened from two places: Oil Audit Report
     * (reports.oil-audit) or Oil Audit Action (oil-audits.report — the
     * route name was kept during the earlier rename). The Back button
     * needs to return to whichever one the user actually came from, with
     * its filters intact.
     *
     * Only an explicit, whitelisted `from` value (report|action) is ever
     * trusted — never an arbitrary redirect target — and the back URL is
     * always built via route() against a known route name, never from a
     * raw user-supplied URL. `return` only supplies the query string to
     * re-attach to that known route, and only whitelisted filter keys are
     * read out of it.
     */
    public function history(Request $request, string $machineNumber): View
    {
        $machine = Machine::where('machine_number', trim($machineNumber))
            ->where('area', self::AUDIT_AREA)
            ->whereIn('machine_type', self::auditMachineTypes())
            ->firstOrFail();
        $audits = $machine->oilAudits()
            ->with('followUp.problems.findings')
            ->latest('audited_at')
            ->paginate(20);

        $latestAudit = $machine->latestOilAudit()->with('followUp.problems.findings')->first();
        $recentAudits = $machine->oilAudits()
            ->latest('audited_at')
            ->limit(8)
            ->get()
            ->reverse()
            ->values();

        $from = in_array($request->query('from'), ['report', 'action'], true)
            ? $request->query('from')
            : 'report';

        return view('oil-audits.history', [
            'machine' => $machine,
            'audits' => $audits,
            'latestAudit' => $latestAudit,
            'recentAudits' => $recentAudits,
            'problemOptions' => OilAudit::PROBLEM_OPTIONS,
            'findingOptions' => OilAudit::FINDING_OPTIONS,
            'from' => $from,
            'backUrl' => $this->backUrl($from, $request),
            'backLabel' => $from === 'action' ? '← Back to Oil Audit Action' : '← Back to Oil Audit Report',
        ]);
    }

    /**
     * Builds the Back destination from a fixed, known route (never a raw
     * user-supplied URL) plus whatever whitelisted filter keys were active
     * on the originating page, so returning from history doesn't drop the
     * user's filters.
     */
    private function backUrl(string $from, Request $request): string
    {
        parse_str((string) $request->query('return', ''), $returnParams);

        if ($from === 'action') {
            $allowed = ['date_from', 'date_to', 'action_date_from', 'action_date_to', 'action_pic', 'action_year', 'action_month', 'year', 'month', 'condition', 'finding_status', 'pic', 'search', 'page'];

            return route('oil-audits.report', Arr::only($returnParams, $allowed));
        }

        $allowed = ['area', 'machine_type', 'condition', 'year', 'month', 'search', 'page'];

        return route('reports.oil-audit', Arr::only($returnParams, $allowed));
    }

    public function storeFollowUp(Request $request, OilAudit $oilAudit): RedirectResponse
    {
        $this->assertFollowUpAllowed($oilAudit);

        if ($oilAudit->followUp()->exists()) {
            return back()->with('warning', 'The follow-up for this audit is already saved.');
        }

        $validated = $this->validateFollowUp($request, $oilAudit);
        $user = $request->user();

        $alsoClosed = $oilAudit->olderOpenRepeats()->count();

        app(OilAuditFollowUpService::class)->store($oilAudit, $validated, $user);

        return back()->with('success', 'Follow-up saved and recorded in the machine history.'
            .($alsoClosed > 0 ? " {$alsoClosed} temuan lama yang sama pada mesin ini ikut ditutup." : ''));
    }

    public function updateFollowUp(Request $request, OilAudit $oilAudit): RedirectResponse
    {
        $this->assertFollowUpAllowed($oilAudit);

        $followUp = $oilAudit->followUp;
        abort_unless($followUp !== null, 404);

        $validated = $this->validateFollowUp($request, $oilAudit);

        app(OilAuditFollowUpService::class)->update($followUp, $validated);

        return back()->with('success', 'Follow-up updated.');
    }

    /**
     * Deletes one Oil Audit finding (audit record) from the Action list.
     * ADMIN / KOORDINATOR only; area (WWD) is guaranteed by the route's
     * 'area:WWD' middleware. Its follow-up (problems + findings) is removed
     * by the FK cascade chain.
     */
    public function markPriority(Request $request, Machine $machine): RedirectResponse
    {
        $this->authorizePriority($request, $machine);

        $validated = $request->validate([
            'type' => ['required', Rule::in(array_keys(MachineOilPriority::TYPES))],
        ]);

        app(MachineOilPriorityService::class)->mark($machine, $validated['type'], $request->user());

        return back()->with('success', MachineOilPriority::TYPES[$validated['type']]." marked as priority for {$machine->machine_number}.");
    }

    public function clearPriority(Request $request, MachineOilPriority $priority): RedirectResponse
    {
        $this->authorizePriority($request, $priority->machine);
        abort_unless($priority->cleared_at === null, 404);

        app(MachineOilPriorityService::class)->clear($priority, $request->user());

        return back()->with('success', "{$priority->typeLabel()} priority removed for {$priority->machine->machine_number}.");
    }

    private function authorizePriority(Request $request, Machine $machine): void
    {
        abort_unless(
            $request->user()->isAdmin() || $request->user()->isKoordinator() || $request->user()->isPic(),
            403,
            'Only an Admin, Koordinator, or PIC can change a machine priority.'
        );
        abort_unless(
            $machine->area === self::AUDIT_AREA && in_array($machine->machine_type, self::auditMachineTypes(), true),
            404
        );
    }

    public function destroy(Request $request, OilAudit $oilAudit): RedirectResponse
    {
        abort_unless(
            $request->user()->isAdmin() || $request->user()->isKoordinator(),
            403,
            'Only an Admin or a WWD Koordinator can delete an oil audit record.'
        );
        abort_unless($oilAudit->isInAuditScope(), 404);

        $oilAudit->delete();

        return back()->with('success', 'Oil audit record deleted.');
    }

    /**
     * Corrects the condition of one audit. Admin, or the PIC who made it.
     * The follow-up is kept unless the new condition cannot carry it (see
     * OilAudit::conditionChangeRemovesFollowUp()), in which case it is deleted
     * together with its problems and findings.
     */
    public function updateCondition(Request $request, OilAudit $oilAudit): RedirectResponse
    {
        abort_unless($oilAudit->isInAuditScope(), 404);
        abort_unless(
            $oilAudit->canEditConditionBy($request->user()),
            403,
            'Only an Admin or the PIC who made this audit can edit its condition.'
        );

        $validated = $request->validate([
            'condition' => ['required', Rule::in(array_keys(OilAudit::CONDITION_LABELS))],
        ]);

        $newCondition = $validated['condition'];

        if ($newCondition === $oilAudit->condition) {
            return back()->with('warning', 'The condition is already '.$oilAudit->conditionLabel().'.');
        }

        $removesFollowUp = $oilAudit->conditionChangeRemovesFollowUp($newCondition);

        DB::transaction(function () use ($oilAudit, $newCondition, $removesFollowUp) {
            if ($removesFollowUp) {
                $oilAudit->followUp->delete();
            }

            $oilAudit->update(['condition' => $newCondition]);
        });

        return back()->with('success', 'Condition changed to '.$oilAudit->conditionLabel().'.'
            .($removesFollowUp ? ' The follow-up no longer applies and was removed.' : ''));
    }

    public function destroyFollowUp(Request $request, OilAudit $oilAudit): RedirectResponse
    {
        // Area (WWD) is already guaranteed by this route's 'area:WWD'
        // middleware — only the role needs checking here.
        abort_unless(
            $request->user()->isAdmin() || $request->user()->isKoordinator(),
            403,
            'Only an Admin or a WWD Koordinator can delete a follow-up.'
        );

        // Problems + findings are removed by the FK cascade chain.
        $oilAudit->followUp?->delete();

        return back()->with('success', 'Follow-up deleted.');
    }

    /**
     * WWD + NDE/NDB scope guard shared by every follow-up write endpoint,
     * plus the "condition actually needs a follow-up" business rule.
     */
    private function assertFollowUpAllowed(OilAudit $oilAudit): void
    {
        abort_unless($oilAudit->isInAuditScope(), 404);
        abort_unless(
            $oilAudit->canReceiveAction(),
            422,
            'A follow-up is only needed when the oil condition is not OK.'
        );
    }

    /**
     * Delegates to OilAuditFollowUpService::validate() (rules + uniqueness
     * checks extracted there in Task 2) so the online request and the
     * offline sync handler never validate this payload differently.
     * Throws ValidationException on failure, so the caller gets the same
     * redirect-back-with-errors behaviour as $request->validate().
     */
    private function validateFollowUp(Request $request, OilAudit $oilAudit): array
    {
        return app(OilAuditFollowUpService::class)->validate($request->all(), $oilAudit);
    }
}
