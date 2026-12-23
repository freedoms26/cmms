<?php

namespace App\Services;

use App\Models\Machine;
use App\Models\OilAudit;
use App\Models\OilAuditFollowUp;
use App\Support\AuditWeeks;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Numbers for the Dashboard tab of the Oil Audit Report. Same WWD +
 * oil-change machine-type scope as OilAuditReportController.
 *
 * Period: the selected Year (+ Months), or the last 12 months when no year
 * is picked. Month and week buckets are built in PHP so the queries stay
 * portable between MySQL (production) and SQLite (tests).
 */
class OilAuditDashboard
{
    /**
     * Severity order on the oil-level axis. Oli Keruh and Level Glass Burem
     * describe the oil itself, not its level, so they are never compared.
     */
    public const LEVEL_RANK = ['OKE' => 0, 'PANTAU' => 1, 'HAMPIR_GARIS' => 2, 'PAS_GARIS' => 3, 'KRITIS' => 4];

    public const COMPLIANCE_WEEKS = 12;

    private const LIST_LIMIT = 10;

    private CarbonImmutable $from;

    private CarbonImmutable $to;

    private bool $rolling;

    /**
     * @param  array<int, int>  $months
     * @param  array<int, string>  $weeks  Mondays as 'Y-m-d' (see AuditWeeks)
     */
    public function __construct(
        private ?string $machineType,
        private ?int $year,
        private array $months,
        private array $weeks = [],
    ) {
        $now = CarbonImmutable::now('Asia/Jakarta');

        if ($year) {
            $this->from = CarbonImmutable::create($year, 1, 1, 0, 0, 0, 'Asia/Jakarta');
            $this->to = $this->from->endOfYear();
            $this->rolling = false;
        } else {
            $this->from = $now->subMonthsNoOverflow(11)->startOfMonth();
            $this->to = $now->endOfMonth();
            $this->rolling = true;
        }
    }

    public function periodLabel(): string
    {
        if ($this->rolling) {
            $label = 'Last 12 months ('.$this->from->format('M Y').' - '.$this->to->format('M Y').')';
        } else {
            $label = (string) $this->year;
        }

        if (! empty($this->months)) {
            $names = collect($this->months)->sort()->map(fn ($m) => Carbon::create(null, $m, 1)->format('M'))->implode(', ');
            $label .= ', '.$names;
        }

        if (! empty($this->weeks)) {
            $label .= ', '.collect($this->weeks)->map(fn ($w) => AuditWeeks::label(CarbonImmutable::parse($w, 'Asia/Jakarta')))->implode('; ');
        }

        return $label;
    }

    private function machines(): Builder
    {
        return Machine::query()
            ->where('area', OilAudit::AREA)
            ->whereIn('machine_type', OilAudit::machineTypes())
            ->when($this->machineType, fn (Builder $q) => $q->where('machine_type', $this->machineType));
    }

    /**
     * Audits of in-scope machines inside the period. Joined to machines so a
     * machine moved out of scope drops out everywhere at once.
     */
    private function audits(): Builder
    {
        return OilAudit::query()
            ->join('machines', 'machines.id', '=', 'oil_audits.machine_id')
            ->where('machines.area', OilAudit::AREA)
            ->whereIn('machines.machine_type', OilAudit::machineTypes())
            ->when($this->machineType, fn (Builder $q) => $q->where('machines.machine_type', $this->machineType))
            ->whereBetween('oil_audits.audited_at', [$this->from->toDateTimeString(), $this->to->toDateTimeString()])
            ->when(! empty($this->months), fn (Builder $q) => $q->where(function (Builder $mq) {
                foreach ($this->months as $m) {
                    $mq->orWhereMonth('oil_audits.audited_at', $m);
                }
            }))
            ->tap(fn (Builder $q) => AuditWeeks::apply($q, 'oil_audits.audit_date', $this->weeks));
    }

    /**
     * Months shown on the time axis: every month of the period, narrowed to
     * the Month filter when one is set.
     *
     * @return Collection<int, CarbonImmutable>
     */
    private function monthBuckets(): Collection
    {
        $buckets = collect();
        for ($m = $this->from; $m->lessThanOrEqualTo($this->to); $m = $m->addMonthNoOverflow()) {
            $inMonths = empty($this->months) || in_array($m->month, $this->months, true);
            if ($inMonths && $this->touchesSelectedWeeks($m)) {
                $buckets->push($m);
            }
        }

        return $buckets;
    }

    /**
     * True when no week is selected, or a selected week overlaps $month.
     */
    private function touchesSelectedWeeks(CarbonImmutable $month): bool
    {
        if (empty($this->weeks)) {
            return true;
        }

        foreach ($this->weeks as $monday) {
            $start = CarbonImmutable::parse($monday, 'Asia/Jakarta');
            if ($start->lessThanOrEqualTo($month->endOfMonth()) && $start->addDays(6)->greaterThanOrEqualTo($month->startOfMonth())) {
                return true;
            }
        }

        return false;
    }

    /**
     * Per condition: distinct machines with at least one audit in that
     * condition during the period, and the number of audits behind it.
     *
     * @return array<string, array{label: string, machines: int, audits: int}>
     */
    public function conditionSummary(): array
    {
        $rows = $this->audits()
            ->groupBy('oil_audits.condition')
            ->select('oil_audits.condition', DB::raw('COUNT(DISTINCT oil_audits.machine_id) as machines'), DB::raw('COUNT(*) as audits'))
            ->toBase()
            ->get()
            ->keyBy('condition');

        $summary = [];
        foreach (OilAudit::CONDITION_LABELS as $code => $label) {
            $summary[$code] = [
                'label' => $label,
                'machines' => (int) ($rows[$code]->machines ?? 0),
                'audits' => (int) ($rows[$code]->audits ?? 0),
            ];
        }

        return $summary;
    }

    /**
     * Finding audits per month, split by condition, plus distinct machines
     * with a finding in that month.
     *
     * @return array{months: array<int, array{key: string, label: string, audits: int, total: int, machines: int, by_condition: array<string, int>, closed_by_condition: array<string, int>}>, conditions: array<string, string>}
     */
    public function monthlyFindings(): array
    {
        $conditions = OilAudit::followUpConditions();

        $rows = $this->audits()
            ->whereIn('oil_audits.condition', $conditions)
            ->toBase()
            ->get([
                'oil_audits.machine_id',
                'oil_audits.condition',
                'oil_audits.audited_at',
                // Closed = a follow-up is recorded (same rule as followUpStatus()).
                DB::raw('EXISTS (SELECT 1 FROM oil_audit_follow_ups f WHERE f.oil_audit_id = oil_audits.id) as closed'),
            ]);

        $byMonth = $rows->groupBy(fn ($r) => Carbon::parse($r->audited_at)->format('Y-m'));

        // Every audit, finding or not: tells the trend line which months had
        // audits at all, so months before the first audit are not read as 0.
        $auditsByMonth = $this->audits()
            ->toBase()
            ->pluck('oil_audits.audited_at')
            ->countBy(fn ($at) => Carbon::parse($at)->format('Y-m'));

        $months = $this->monthBuckets()->map(function (CarbonImmutable $m) use ($byMonth, $conditions, $auditsByMonth) {
            $items = $byMonth->get($m->format('Y-m'), collect());

            return [
                'key' => $m->format('Y-m'),
                'label' => $m->format('M Y'),
                'audits' => (int) ($auditsByMonth[$m->format('Y-m')] ?? 0),
                'total' => $items->count(),
                'machines' => $items->pluck('machine_id')->unique()->count(),
                'by_condition' => collect($conditions)->mapWithKeys(fn ($c) => [$c => $items->where('condition', $c)->count()])->all(),
                // Open per condition is by_condition minus this.
                'closed_by_condition' => collect($conditions)->mapWithKeys(fn ($c) => [$c => $items->where('condition', $c)->filter(fn ($r) => (bool) $r->closed)->count()])->all(),
            ];
        })->values()->all();

        return [
            'months' => $months,
            'conditions' => collect($conditions)->mapWithKeys(fn ($c) => [$c => OilAudit::CONDITION_LABELS[$c]])->all(),
        ];
    }

    /**
     * Follow-up progress for finding audits in the period: closed vs open,
     * average days from audit to action per condition, and the oldest open
     * findings.
     *
     * @return array{total: int, closed: int, open: int, closed_percent: float|null, avg_days: array<int, array{label: string, days: float}>, oldest_open: Collection}
     */
    public function followUpStatus(): array
    {
        $findings = $this->audits()->whereIn('oil_audits.condition', OilAudit::followUpConditions());

        $total = (clone $findings)->count();
        $closed = (clone $findings)->whereHas('followUp')->count();

        $durations = (clone $findings)
            ->join('oil_audit_follow_ups', 'oil_audit_follow_ups.oil_audit_id', '=', 'oil_audits.id')
            ->toBase()
            ->get(['oil_audits.condition', 'oil_audits.audited_at', 'oil_audit_follow_ups.actioned_at'])
            ->groupBy('condition');

        $avgDays = collect(OilAudit::followUpConditions())
            ->filter(fn ($c) => $durations->has($c))
            ->map(fn ($c) => [
                'label' => OilAudit::CONDITION_LABELS[$c],
                'days' => round($durations[$c]->map(fn ($r) => abs(Carbon::parse($r->audited_at)->diffInDays(Carbon::parse($r->actioned_at))))->avg(), 1),
            ])
            ->values()
            ->all();

        $now = Carbon::now();
        $oldestOpen = (clone $findings)
            ->whereDoesntHave('followUp')
            ->orderBy('oil_audits.audited_at')
            ->orderBy('oil_audits.id')
            ->limit(self::LIST_LIMIT)
            ->get(['oil_audits.id', 'oil_audits.machine_number', 'oil_audits.condition', 'oil_audits.audited_at'])
            ->map(fn (OilAudit $a) => (object) [
                'machine_number' => $a->machine_number,
                'condition' => $a->conditionLabel(),
                'audited_at' => $a->audited_at,
                'age_days' => (int) floor(abs($a->audited_at->diffInDays($now))),
            ]);

        return [
            'total' => $total,
            'closed' => $closed,
            'open' => $total - $closed,
            'closed_percent' => $total > 0 ? round($closed / $total * 100, 1) : null,
            'avg_days' => $avgDays,
            'oldest_open' => $oldestOpen,
        ];
    }

    /**
     * Machines whose latest level reading is worse than the one before it.
     * Current state, so not limited to the period (only Machine Type applies).
     *
     * @return Collection<int, object{machine_number: string, from: string, to: string, audited_at: Carbon, step: int}>
     */
    public function worseningMachines(): Collection
    {
        $ranked = DB::table('oil_audits')
            ->join('machines', 'machines.id', '=', 'oil_audits.machine_id')
            ->where('machines.area', OilAudit::AREA)
            ->whereIn('machines.machine_type', OilAudit::machineTypes())
            ->when($this->machineType, fn ($q) => $q->where('machines.machine_type', $this->machineType))
            ->whereIn('oil_audits.condition', array_keys(self::LEVEL_RANK))
            ->select([
                'oil_audits.machine_id',
                'oil_audits.machine_number',
                'oil_audits.condition',
                'oil_audits.audited_at',
                DB::raw('ROW_NUMBER() OVER (PARTITION BY oil_audits.machine_id ORDER BY oil_audits.audited_at DESC, oil_audits.id DESC) as rn'),
            ]);

        return DB::query()
            ->fromSub($ranked, 'r')
            ->where('rn', '<=', 2)
            ->orderBy('machine_id')
            ->orderBy('rn')
            ->get()
            ->groupBy('machine_id')
            ->filter(fn ($pair) => $pair->count() === 2
                && self::LEVEL_RANK[$pair[0]->condition] > self::LEVEL_RANK[$pair[1]->condition])
            ->map(fn ($pair) => (object) [
                'machine_number' => $pair[0]->machine_number,
                'from' => OilAudit::CONDITION_LABELS[$pair[1]->condition],
                'to' => OilAudit::CONDITION_LABELS[$pair[0]->condition],
                'to_code' => $pair[0]->condition,
                'audited_at' => Carbon::parse($pair[0]->audited_at),
                'step' => self::LEVEL_RANK[$pair[0]->condition] - self::LEVEL_RANK[$pair[1]->condition],
            ])
            ->sortBy([
                fn ($a, $b) => self::LEVEL_RANK[$b->to_code] <=> self::LEVEL_RANK[$a->to_code],
                fn ($a, $b) => $b->step <=> $a->step,
                fn ($a, $b) => strcmp($a->machine_number, $b->machine_number),
            ])
            ->take(self::LIST_LIMIT)
            ->values();
    }

    /**
     * Machines due an oil refill (PANTAU streak), via the same rule the
     * audit entry page uses.
     */
    public function refillDue(): Collection
    {
        $scope = OilAudit::query()
            ->where('a.area', OilAudit::AREA)
            ->whereIn('a.machine_type', OilAudit::machineTypes())
            ->when($this->machineType, fn (Builder $q) => $q->where('a.machine_type', $this->machineType));

        return OilAudit::refillDueMachines($scope)->take(self::LIST_LIMIT);
    }

    /**
     * Share of in-scope machines audited in each of the last
     * COMPLIANCE_WEEKS weeks (Monday-Sunday). The denominator is today's
     * machine count, so a week before a machine was added reads a bit low.
     *
     * @return array{total: int, weeks: array<int, array{label: string, range: string, audited: int, percent: float|null}>}
     */
    public function weeklyCompliance(): array
    {
        $total = $this->machines()->count();
        $thisWeek = CarbonImmutable::now('Asia/Jakarta')->startOfWeek();
        $first = $thisWeek->subWeeks(self::COMPLIANCE_WEEKS - 1);

        $rows = OilAudit::query()
            ->join('machines', 'machines.id', '=', 'oil_audits.machine_id')
            ->where('machines.area', OilAudit::AREA)
            ->whereIn('machines.machine_type', OilAudit::machineTypes())
            ->when($this->machineType, fn (Builder $q) => $q->where('machines.machine_type', $this->machineType))
            ->whereBetween('oil_audits.audit_date', [$first->toDateString(), $thisWeek->endOfWeek()->toDateString()])
            ->distinct()
            ->toBase()
            ->get(['oil_audits.machine_id', 'oil_audits.audit_date']);

        $byWeek = $rows->groupBy(fn ($r) => CarbonImmutable::parse($r->audit_date, 'Asia/Jakarta')->startOfWeek()->toDateString());

        $weeks = [];
        for ($w = $first; $w->lessThanOrEqualTo($thisWeek); $w = $w->addWeek()) {
            $audited = $byWeek->get($w->toDateString(), collect())->pluck('machine_id')->unique()->count();
            $weeks[] = [
                'label' => $w->format('d M'),
                'range' => $w->format('d M').' - '.$w->endOfWeek()->format('d M Y'),
                'audited' => $audited,
                'percent' => $total > 0 ? round(min($audited / $total, 1) * 100, 1) : null,
            ];
        }

        return ['total' => $total, 'weeks' => $weeks];
    }

    /**
     * Per machine type: machines in scope, machines with a finding in the
     * period (and their share), and finding audits.
     *
     * @return Collection<int, object{machine_type: string, machines: int, with_finding: int, percent: float|null, findings: int}>
     */
    public function byMachineType(): Collection
    {
        $machineCounts = $this->machines()
            ->groupBy('machine_type')
            ->select('machine_type', DB::raw('COUNT(*) as total'))
            ->toBase()
            ->get()
            ->keyBy('machine_type');

        $findings = $this->audits()
            ->whereIn('oil_audits.condition', OilAudit::followUpConditions())
            ->groupBy('machines.machine_type')
            ->select('machines.machine_type', DB::raw('COUNT(DISTINCT oil_audits.machine_id) as with_finding'), DB::raw('COUNT(*) as findings'))
            ->toBase()
            ->get()
            ->keyBy('machine_type');

        return $machineCounts->map(function ($row, $type) use ($findings) {
            $total = (int) $row->total;
            $withFinding = (int) ($findings[$type]->with_finding ?? 0);

            return (object) [
                'machine_type' => $type,
                'machines' => $total,
                'with_finding' => $withFinding,
                'percent' => $total > 0 ? round($withFinding / $total * 100, 1) : null,
                'findings' => (int) ($findings[$type]->findings ?? 0),
            ];
        })
            ->sortByDesc('percent')
            ->values();
    }

    /**
     * Follow-ups of in-scope machines actioned in the period. One action can
     * close several older repeat audits (OilAuditFollowUpService copies the
     * follow-up onto each), so callers count one event per machine per day.
     */
    private function followUpEvents(): Collection
    {
        return OilAuditFollowUp::query()
            ->join('oil_audits', 'oil_audits.id', '=', 'oil_audit_follow_ups.oil_audit_id')
            ->join('machines', 'machines.id', '=', 'oil_audits.machine_id')
            ->where('machines.area', OilAudit::AREA)
            ->whereIn('machines.machine_type', OilAudit::machineTypes())
            ->when($this->machineType, fn (Builder $q) => $q->where('machines.machine_type', $this->machineType))
            ->whereBetween('oil_audit_follow_ups.actioned_at', [$this->from->toDateTimeString(), $this->to->toDateTimeString()])
            ->when(! empty($this->months), fn (Builder $q) => $q->where(function (Builder $mq) {
                foreach ($this->months as $m) {
                    $mq->orWhereMonth('oil_audit_follow_ups.actioned_at', $m);
                }
            }))
            ->tap(fn (Builder $q) => AuditWeeks::apply($q, 'oil_audit_follow_ups.actioned_at', $this->weeks, true))
            ->where(fn (Builder $q) => $q->where('oil_audit_follow_ups.refill_oil', true)->orWhere('oil_audit_follow_ups.gearbox_problem', 'YES'))
            ->toBase()
            ->get(['oil_audits.machine_id', 'oil_audit_follow_ups.actioned_at', 'oil_audit_follow_ups.refill_oil', 'oil_audit_follow_ups.gearbox_problem'])
            ->map(function ($r) {
                $r->day = Carbon::parse($r->actioned_at)->toDateString();

                return $r;
            });
    }

    /**
     * Oil refills per month (one per machine per day) and the number of
     * gearbox findings (Bearing Oblak on a shaft) in the period.
     *
     * @return array{months: array<int, array{label: string, refills: int}>, total_refills: int, gearbox: int}
     */
    public function refillsAndGearbox(): array
    {
        $events = $this->followUpEvents();

        $refills = $events->filter(fn ($r) => (bool) $r->refill_oil)
            ->unique(fn ($r) => $r->machine_id.'|'.$r->day);

        $gearbox = $events->filter(fn ($r) => $r->gearbox_problem === 'YES')
            ->unique(fn ($r) => $r->machine_id.'|'.$r->day)
            ->count();

        $byMonth = $refills->groupBy(fn ($r) => substr($r->day, 0, 7));

        return [
            'months' => $this->monthBuckets()->map(fn (CarbonImmutable $m) => [
                'label' => $m->format('M Y'),
                'refills' => $byMonth->get($m->format('Y-m'), collect())->count(),
            ])->values()->all(),
            'total_refills' => $refills->count(),
            'gearbox' => $gearbox,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'period' => $this->periodLabel(),
            'conditions' => $this->conditionSummary(),
            'monthly' => $this->monthlyFindings(),
            'followUp' => $this->followUpStatus(),
            'worsening' => $this->worseningMachines(),
            'refillDue' => $this->refillDue(),
            'compliance' => $this->weeklyCompliance(),
            'byType' => $this->byMachineType(),
            'refills' => $this->refillsAndGearbox(),
        ];
    }
}
