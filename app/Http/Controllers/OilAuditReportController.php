<?php

namespace App\Http\Controllers;

use App\Models\Machine;
use App\Models\OilAudit;
use App\Models\OilAuditFollowUp;
use App\Models\OilAuditFollowUpProblem;
use App\Services\OilAuditDashboard;
use App\Support\AuditWeeks;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class OilAuditReportController extends Controller
{
    /**
     * Minimum follow-up events for a machine to count as having a *recurring*
     * finding at all — i.e. to appear in the "Mesin dengan Temuan Berulang"
     * panel, and the minimum occurrence for a Machine + Problem + Finding
     * combination to appear in the "Problem Berulang per Mesin" panel. A
     * single occurrence is not "berulang".
     */
    private const REPEAT_FINDING_MIN = 2;

    /**
     * A machine with this many follow-up events (or more) inside the current
     * report scope is additionally flagged with the "Berulang" badge.
     */
    private const REPEAT_FINDING_THRESHOLD = 3;

    /**
     * Only these conditions count towards "Machines with Repeat Findings".
     * Oli Keruh and Level Glass Burem are left out on purpose: they recur
     * on the same machine routinely and are not a level problem.
     */
    private const REPEAT_FINDING_CONDITIONS = ['HAMPIR_GARIS', 'PAS_GARIS', 'KRITIS'];

    /**
     * Placeholder shown for legacy follow-up problems recorded before the
     * Problem → Finding structure existed (they have no finding rows). They
     * still count towards the analysis; the finding is just unknown.
     */
    private const MISSING_FINDING_LABEL = '(tanpa detail)';

    /**
     * Oil Audit is a WWD-only module — this is an unconditional business
     * rule, not a user-selectable filter. Area stays hardcoded (see
     * OilAudit::AREA); the machine-type whitelist is DB-backed
     * (machine_maintenance_requirements) via OilAudit::machineTypes(), so it
     * can't be a class constant — use self::auditMachineTypes() wherever the
     * old AUDIT_MACHINE_TYPES constant was referenced. Sourcing both from
     * OilAudit ensures this report's scope can never drift out of sync with
     * OilAuditController's scope again (it previously hardcoded a stale,
     * truncated machine-type list).
     */
    private const AUDIT_AREA = OilAudit::AREA;

    /**
     * @return array<int, string>
     */
    private static function auditMachineTypes(): array
    {
        return OilAudit::machineTypes();
    }

    /**
     * MACHINE-CENTRIC: 1 row = 1 machine, always — regardless of whether
     * that machine has 0, 1, or 100 audit records. Only the LATEST audit
     * (via Machine::latestOilAudit(), a real hasOne()->latestOfMany()
     * relation) is ever shown here. Full audit history belongs to
     * oil-audits.history (existing "View" link target), never to this
     * table. See OilAuditController::action() for the audit-centric
     * (1 row = 1 audit record) counterpart.
     */
    public function index(Request $request)
    {
        $area = in_array($request->input('area'), ['WWD'], true) ? $request->input('area') : null;
        $machineType = $request->input('machine_type') ?: null;
        // Condition and Month are multi-select (checkbox-dropdown): arrive
        // as arrays, but a plain single value (old bookmarked link) still
        // works via the (array) cast.
        $conditions = array_values(array_intersect((array) $request->input('condition', []), array_keys(OilAudit::CONDITION_LABELS)));
        $year = $request->filled('year') ? (int) $request->input('year') : null;
        $months = collect((array) $request->input('month', []))
            ->map(fn ($m) => (int) $m)
            ->filter(fn ($m) => $m >= 1 && $m <= 12)
            ->values()
            ->all();
        $weeks = AuditWeeks::parse($request->input('week', []));
        $search = trim((string) $request->input('search', ''));
        $notAuditedWeek = $request->boolean('not_audited_week');
        $tab = $request->input('tab') === 'dashboard' ? 'dashboard' : 'machines';

        if ($tab === 'dashboard') {
            return view('reports.oil-audit.index', [
                'tab' => $tab,
                'dashboard' => (new OilAuditDashboard($machineType, $year, $months, $weeks))->toArray(),
                'machineTypes' => $this->baseScope()->distinct()->orderBy('machine_type')->pluck('machine_type'),
                'years' => $this->auditYears($year),
                'conditions' => OilAudit::CONDITION_LABELS,
                'selectedArea' => $area,
                'selectedMachineType' => $machineType,
                'selectedConditions' => $conditions,
                'selectedYear' => $year,
                'selectedMonths' => $months,
                'weekOptions' => $this->weekOptions($year, true),
                'selectedWeeks' => $weeks,
                'search' => $search,
            ]);
        }

        // Monday-Sunday, Asia/Jakarta — same week-boundary convention as
        // WeeklyPlanController/SmallPmScheduler. audit_date (not audited_at)
        // is the plain 'Y-m-d' business date, so string range comparison is
        // correct and matches how OilAuditCreateService writes it.
        $weekStart = Carbon::now('Asia/Jakarta')->startOfWeek();
        $weekEnd = Carbon::now('Asia/Jakarta')->endOfWeek();
        $weekRange = [$weekStart->toDateString(), $weekEnd->toDateString()];

        $query = $this->filteredQuery($area, $machineType, $conditions, $year, $months, $weeks, $search);

        // Drill-down from the "Audited This Week" card below: on top of
        // whatever table filters are active, narrow to machines with no
        // oil_audits row in the current week.
        if ($notAuditedWeek) {
            $query->whereDoesntHave('oilAudits', fn (Builder $q) => $q->whereBetween('audit_date', $weekRange));
        }

        // --- Week summary — ALWAYS full oil-audit scope, deliberately
        // ignoring every table filter above (area/type/condition/year/
        // month/search): this is a standing sanity check ("did everyone
        // get audited this week"), not another filtered view. ---
        $weekScope = $this->baseScope();
        $weekTotal = (clone $weekScope)->count();
        $weekAudited = (clone $weekScope)
            ->whereHas('oilAudits', fn (Builder $q) => $q->whereBetween('audit_date', $weekRange))
            ->count();
        $weekAudit = [
            'start' => $weekStart,
            'end' => $weekEnd,
            'audited' => $weekAudited,
            'total' => $weekTotal,
            'missing' => $weekTotal - $weekAudited,
        ];

        // --- Summary — machine-centric, same filtered scope as the table.
        // Never counts audits as if they were machines. ---
        $totalMachines = (clone $query)->count();
        $neverAudited = (clone $query)->whereDoesntHave('oilAudits')->count();
        $withLatestFinding = (clone $query)
            ->whereHas('latestOilAudit', fn (Builder $q) => $q->whereIn('condition', OilAudit::followUpConditions()))
            ->count();

        $summary = [
            'total_machines' => $totalMachines,
            'never_audited' => $neverAudited,
            'with_latest_finding' => $withLatestFinding,
        ];

        // Sorting: Machine Number ASC only — there is no audit-history
        // ordering here at all, since exactly one row exists per machine.
        // Pagination is therefore machine-centric by construction (COUNT/
        // LIMIT/OFFSET all operate over the Machine query, never over
        // audits), and eager-loading the latest audit via with() is a
        // single extra query for the whole page — never N+1, never a
        // "fetch all audits then group in PHP" approach.
        $machines = (clone $query)
            ->with(['latestOilAudit.followUp.problems.findings'])
            ->orderBy('machine_number')
            ->paginate(20)
            ->withQueryString();

        // --- Filter options ---
        $optionsScope = $this->baseScope()->when($area, fn (Builder $q) => $q->where('area', $area));
        $machineTypes = (clone $optionsScope)->distinct()->orderBy('machine_type')->pluck('machine_type');

        $years = $this->auditYears($year);

        // The analysis panels share ONE scope: the report filters
        // Area / Machine Type / Year / Month (anchored to the finding's
        // parent audit). `search` and `condition` intentionally do NOT
        // touch the analysis — it stays a stable view of the whole
        // filtered period, not the current text query.
        $analysisFilters = [$area, $machineType, $year, $months, $weeks];

        return view('reports.oil-audit.index', [
            'tab' => $tab,
            'summary' => $summary,
            'weekAudit' => $weekAudit,
            'notAuditedWeek' => $notAuditedWeek,
            'machines' => $machines,
            'machineTypes' => $machineTypes,
            'conditions' => OilAudit::CONDITION_LABELS,
            'years' => $years,
            'selectedArea' => $area,
            'selectedMachineType' => $machineType,
            'selectedConditions' => $conditions,
            'selectedYear' => $year,
            'selectedMonths' => $months,
            'weekOptions' => $this->weekOptions($year, false),
            'selectedWeeks' => $weeks,
            'search' => $search,
            'repeatFindingMin' => self::REPEAT_FINDING_MIN,
            'repeatFindingThreshold' => self::REPEAT_FINDING_THRESHOLD,
            'problemFrequency' => $this->problemFrequency(...$analysisFilters),
            'repeatFindingMachines' => $this->repeatFindingMachines(...$analysisFilters),
            'findingFrequency' => $this->findingFrequency(...$analysisFilters),
        ]);
    }

    /**
     * Years that have audits, newest first, plus the selected one.
     *
     * @return array<int, int>
     */
    private function auditYears(?int $year): array
    {
        $minDate = OilAudit::where('area', self::AUDIT_AREA)->whereIn('machine_type', self::auditMachineTypes())->min('audited_at');
        $maxDate = OilAudit::where('area', self::AUDIT_AREA)->whereIn('machine_type', self::auditMachineTypes())->max('audited_at');
        $years = $minDate
            ? range((int) Carbon::parse($maxDate)->format('Y'), (int) Carbon::parse($minDate)->format('Y'))
            : [];
        if ($year && ! in_array($year, $years, true)) {
            $years[] = $year;
        }
        rsort($years);

        return $years;
    }

    /**
     * Week filter options: weeks with an audit inside the selected year, or
     * the dashboard's rolling 12 months / every year when no year is picked.
     *
     * @return array<string, string>
     */
    private function weekOptions(?int $year, bool $dashboard): array
    {
        if ($year) {
            $from = CarbonImmutable::create($year, 1, 1, 0, 0, 0, 'Asia/Jakarta');

            return AuditWeeks::options($from->startOfWeek(), $from->endOfYear()->endOfWeek());
        }

        if ($dashboard) {
            $now = CarbonImmutable::now('Asia/Jakarta');

            return AuditWeeks::options($now->subMonthsNoOverflow(11)->startOfMonth()->startOfWeek(), $now->endOfMonth()->endOfWeek());
        }

        return AuditWeeks::options();
    }

    private function baseScope(): Builder
    {
        return Machine::query()
            ->where('area', self::AUDIT_AREA)
            ->whereIn('machine_type', self::auditMachineTypes());
    }

    /**
     * Condition/Year/Month all target the machine's LATEST audit only
     * (whereHas('latestOilAudit', ...)) — a machine whose latest audit
     * doesn't match is excluded, which is expected: these filters only
     * make sense against an actual (latest) audit. A never-audited machine
     * has no latestOilAudit at all, so it is naturally excluded once any
     * of these three is used — documented behavior, not a regression.
     * Area/Machine Type/Search always target plain machines.* columns, so
     * they never exclude a never-audited machine.
     */
    private function applyFilters(
        Builder $query,
        ?string $area,
        ?string $machineType,
        array $conditions,
        ?int $year,
        array $months,
        array $weeks,
        string $search
    ): Builder {
        if ($area) {
            $query->where('area', $area);
        }

        if ($machineType) {
            $query->where('machine_type', $machineType);
        }

        if (! empty($conditions) || $year || ! empty($months) || ! empty($weeks)) {
            $query->whereHas('latestOilAudit', function (Builder $q) use ($conditions, $year, $months, $weeks) {
                AuditWeeks::apply($q, 'audit_date', $weeks);
                if (! empty($conditions)) {
                    $q->whereIn('condition', $conditions);
                }
                if ($year) {
                    $q->whereYear('audited_at', $year);
                }
                if (! empty($months)) {
                    $q->where(function (Builder $mq) use ($months) {
                        foreach ($months as $m) {
                            $mq->orWhereMonth('audited_at', $m);
                        }
                    });
                }
            });
        }

        if ($search !== '') {
            $query->where(function (Builder $q) use ($search) {
                $q->where('machine_number', 'like', "%{$search}%")
                    ->orWhere('machine_type', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
            });
        }

        return $query;
    }

    private function filteredQuery(
        ?string $area,
        ?string $machineType,
        array $conditions,
        ?int $year,
        array $months,
        array $weeks,
        string $search
    ): Builder {
        return $this->applyFilters($this->baseScope(), $area, $machineType, $conditions, $year, $months, $weeks, $search);
    }

    /**
     * Base query for the three analysis panels: every confirmed follow-up
     * problem, LEFT JOINed to its findings so legacy problems with no
     * finding rows still contribute (as MISSING_FINDING_LABEL). Locked to
     * the WWD + NDE/NDB scope, then narrowed by the shared report filters
     * (Area / Machine Type / Year / Month on the parent audit).
     */
    private function analysisBase(?string $area, ?string $machineType, ?int $year, array $months, array $weeks): Builder
    {
        return OilAuditFollowUpProblem::query()
            ->join('oil_audit_follow_ups', 'oil_audit_follow_ups.id', '=', 'oil_audit_follow_up_problems.oil_audit_follow_up_id')
            ->join('oil_audits', 'oil_audits.id', '=', 'oil_audit_follow_ups.oil_audit_id')
            ->leftJoin(
                'oil_audit_follow_up_findings',
                'oil_audit_follow_up_findings.oil_audit_follow_up_problem_id',
                '=',
                'oil_audit_follow_up_problems.id'
            )
            ->where('oil_audits.area', self::AUDIT_AREA)
            ->whereIn('oil_audits.machine_type', self::auditMachineTypes())
            ->when($area, fn (Builder $q) => $q->where('oil_audits.area', $area))
            ->when($machineType, fn (Builder $q) => $q->where('oil_audits.machine_type', $machineType))
            ->when($year, fn (Builder $q) => $q->whereYear('oil_audits.audited_at', $year))
            ->when(! empty($months), fn (Builder $q) => $q->where(function (Builder $mq) use ($months) {
                foreach ($months as $m) {
                    $mq->orWhereMonth('oil_audits.audited_at', $m);
                }
            }))
            ->tap(fn (Builder $q) => AuditWeeks::apply($q, 'oil_audits.audit_date', $weeks));
    }

    /**
     * Raw SQL for "the finding text, or the legacy placeholder when the
     * problem predates the Problem → Finding structure". No user input goes
     * in — MISSING_FINDING_LABEL is a fixed class constant — so a plain
     * string is safe to reuse in select / group by / order by.
     */
    private function findingSql(): string
    {
        return "COALESCE(oil_audit_follow_up_findings.finding, '".self::MISSING_FINDING_LABEL."')";
    }

    /**
     * "Problem & Finding Paling Sering Muncul" — top 10 Problem + Finding
     * pairs by raw occurrence. One finding row counts once, so the same
     * Problem + Finding recorded on two different audits totals 2. Legacy
     * problems without findings are grouped under MISSING_FINDING_LABEL.
     *
     * @return Collection<int, object{problem: string, finding: string, total: int}>
     */
    private function problemFrequency(?string $area, ?string $machineType, ?int $year, array $months, array $weeks): Collection
    {
        return $this->analysisBase($area, $machineType, $year, $months, $weeks)
            ->groupBy('oil_audit_follow_up_problems.problem', DB::raw($this->findingSql()))
            ->select(
                'oil_audit_follow_up_problems.problem',
                DB::raw($this->findingSql().' as finding'),
                DB::raw('COUNT(*) as total')
            )
            ->orderByDesc('total')
            ->orderBy('oil_audit_follow_up_problems.problem')
            ->orderByRaw($this->findingSql())
            ->limit(10)
            ->get();
    }

    /**
     * Finding distribution for the pie chart — every distinct finding
     * (Kapstan 1/2/3/4, Mainshaft, Innershaft, Lainnya, or the legacy
     * MISSING_FINDING_LABEL placeholder) with its raw count and share of
     * the total, so it's obvious which finding dominates. Same scope as
     * problemFrequency() (analysisBase()), just grouped by finding alone
     * instead of the problem+finding pair — unlimited, since the finding
     * set is a small fixed enum, never a long tail worth truncating.
     *
     * @return Collection<int, object{finding: string, total: int, percent: float}>
     */
    private function findingFrequency(?string $area, ?string $machineType, ?int $year, array $months, array $weeks): Collection
    {
        $rows = $this->analysisBase($area, $machineType, $year, $months, $weeks)
            ->groupBy(DB::raw($this->findingSql()))
            ->select(
                DB::raw($this->findingSql().' as finding'),
                DB::raw('COUNT(*) as total')
            )
            ->orderByDesc('total')
            ->orderByRaw($this->findingSql())
            ->get();

        $grandTotal = (int) $rows->sum('total');

        return $rows->map(function ($row) use ($grandTotal) {
            $row->total = (int) $row->total;
            $row->percent = $grandTotal > 0 ? round($row->total / $grandTotal * 100, 1) : 0.0;

            return $row;
        });
    }

    /**
     * "Mesin dengan Temuan Berulang" — top 10 machines whose findings
     * actually recurred: at least REPEAT_FINDING_MIN follow-up events
     * (audits that produced a follow-up) inside the current report scope.
     * Only Hampir Garis, Pas Garis and Kritis audits count; Oli Keruh and
     * Level Glass Burem are excluded. Problem/Finding content is irrelevant
     * here — this answers "which machine keeps coming back".
     * oil_audit_follow_ups.oil_audit_id is unique, so one row here == one
     * audit-with-follow-up.
     *
     * @return Collection<int, object{machine_number: string, events: int}>
     */
    private function repeatFindingMachines(?string $area, ?string $machineType, ?int $year, array $months, array $weeks): Collection
    {
        return OilAuditFollowUp::query()
            ->join('oil_audits', 'oil_audits.id', '=', 'oil_audit_follow_ups.oil_audit_id')
            ->where('oil_audits.area', self::AUDIT_AREA)
            ->whereIn('oil_audits.machine_type', self::auditMachineTypes())
            ->whereIn('oil_audits.condition', self::REPEAT_FINDING_CONDITIONS)
            ->when($area, fn (Builder $q) => $q->where('oil_audits.area', $area))
            ->when($machineType, fn (Builder $q) => $q->where('oil_audits.machine_type', $machineType))
            ->when($year, fn (Builder $q) => $q->whereYear('oil_audits.audited_at', $year))
            ->when(! empty($months), fn (Builder $q) => $q->where(function (Builder $mq) use ($months) {
                foreach ($months as $m) {
                    $mq->orWhereMonth('oil_audits.audited_at', $m);
                }
            }))
            ->tap(fn (Builder $q) => AuditWeeks::apply($q, 'oil_audits.audit_date', $weeks))
            ->groupBy('oil_audits.machine_number')
            ->havingRaw('COUNT(*) >= ?', [self::REPEAT_FINDING_MIN])
            ->select('oil_audits.machine_number', DB::raw('COUNT(*) as events'))
            ->orderByDesc('events')
            ->orderBy('oil_audits.machine_number')
            ->limit(10)
            ->get();
    }
}
