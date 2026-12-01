<?php

namespace App\Services;

use App\Models\GearboxRecord;
use App\Models\OilAuditFollowUp;
use App\Models\OilAuditFollowUpProblem;
use App\Models\PMProblem;
use App\Models\PMSchedule;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Gearbox Report Data rows: flagged WWD PM schedules, flagged oil audit follow-ups
 * and manual entries. Nothing is copied, so edits at the source show up on the next load.
 * PM remarks are the exception: they come from gearbox_pm_remarks.
 */
class GearboxReportQuery
{
    public const SOURCE_PM = 'PM';

    public const SOURCE_MANUAL = 'MANUAL';

    public const SOURCE_AUDIT = 'AUDIT';

    private const AUDIT_BREAKDOWN_TYPE = 'Action Audit Oli';

    // A multi-day PM still in progress has only work session dates, not actual_date yet.
    private const PM_ACTION_DATE = 'COALESCE(pm_schedules.actual_date, (SELECT MAX(pm_work_sessions.actual_date) FROM pm_work_sessions WHERE pm_work_sessions.pm_schedule_id = pm_schedules.id))';

    /**
     * @param  array{search?: string, year?: ?int, months?: list<int>, machine_type?: ?string}  $filters
     */
    public function rows(array $filters = []): Builder
    {
        $search = $filters['search'] ?? '';

        $query = DB::query()->fromSub(
            $this->pmRows($search)->unionAll($this->manualRows($search))->unionAll($this->auditRows($search)),
            'gearbox_rows'
        );

        if ($year = $filters['year'] ?? null) {
            $query->whereYear('action_date', $year);
        }

        if ($months = $filters['months'] ?? []) {
            $query->where(function (Builder $q) use ($months) {
                foreach ($months as $month) {
                    $q->orWhereMonth('action_date', $month);
                }
            });
        }

        if ($machineType = $filters['machine_type'] ?? null) {
            $query->where('machine_type', $machineType);
        }

        return $query;
    }

    public function pmRow(int $pmScheduleId): ?object
    {
        return $this->pmRows('')->where('pm_schedules.id', $pmScheduleId)->first();
    }

    public function pmHasOrderNumber(string $orderNumber): bool
    {
        return $this->pmRows('')->where('pm_schedules.order_number', $orderNumber)->exists();
    }

    /**
     * Gearbox problem lines per PM schedule, loaded in one query for the visible page.
     *
     * @param  list<int>  $pmScheduleIds
     * @return Collection<int, string>
     */
    public function pmProblemText(array $pmScheduleIds): Collection
    {
        return PMProblem::with(['machineProblem', 'machineProblemFinding'])
            ->whereIn('pm_schedule_id', $pmScheduleIds)
            ->orderBy('id')
            ->get()
            ->filter(fn (PMProblem $p) => PMSchedule::matchesGearboxKeyword($p->machineProblem?->problem))
            ->groupBy('pm_schedule_id')
            ->map(fn (Collection $problems) => $problems
                ->map(fn (PMProblem $p) => implode(': ', array_filter([
                    $p->machineProblem->problem,
                    $p->machineProblemFinding?->finding,
                ])))
                ->implode("\n"));
    }

    /**
     * Qualifying "Finding: Problem" lines per oil audit follow-up, in one query for the visible page.
     *
     * @param  list<int>  $followUpIds
     * @return Collection<int, string>
     */
    public function auditProblemText(array $followUpIds): Collection
    {
        return OilAuditFollowUpProblem::with('findings')
            ->whereIn('oil_audit_follow_up_id', $followUpIds)
            ->orderBy('id')
            ->get()
            ->groupBy('oil_audit_follow_up_id')
            ->map(fn (Collection $problems) => $problems
                ->flatMap(fn (OilAuditFollowUpProblem $p) => $p->findings
                    ->filter(fn ($f) => OilAuditFollowUp::isGearboxFinding($p->problem, $f->finding))
                    ->map(fn ($f) => $f->finding.': '.$p->problem))
                ->implode("\n"));
    }

    private function auditRows(string $search): Builder
    {
        $query = DB::table('oil_audit_follow_ups')
            ->join('oil_audits', 'oil_audits.id', '=', 'oil_audit_follow_ups.oil_audit_id')
            ->selectRaw("'".self::SOURCE_AUDIT."' as source, oil_audit_follow_ups.id as id, NULL as order_number, oil_audits.machine_number, oil_audits.machine_type, DATE(oil_audit_follow_ups.actioned_at) as action_date, '".self::AUDIT_BREAKDOWN_TYPE."' as breakdown_type, oil_audit_follow_ups.pic_name as pic, NULL as problem, oil_audit_follow_ups.action_taken as remarks, NULL as created_by")
            ->where('oil_audits.area', GearboxRecord::AREA)
            ->where('oil_audit_follow_ups.gearbox_problem', 'YES')
            ->whereNotExists(fn (Builder $newer) => $this->newerCopyOfSameAction($newer));

        if ($search !== '') {
            $like = "%{$search}%";

            $query->where(function (Builder $q) use ($like) {
                $q->where('oil_audits.machine_number', 'like', $like)
                    ->orWhere('oil_audit_follow_ups.pic_name', 'like', $like)
                    ->orWhere('oil_audit_follow_ups.action_taken', 'like', $like)
                    ->orWhereExists(fn (Builder $problems) => $this->matchingAuditFinding($problems, $like));
            });
        }

        return $query;
    }

    /**
     * One action can close older audits of the machine too, saved as copies with the same
     * actioned_at and PIC. Only the follow-up on the newest of those audits is one report row.
     */
    private function newerCopyOfSameAction(Builder $query): void
    {
        $query->selectRaw('1')
            ->from('oil_audit_follow_ups as newer')
            ->join('oil_audits as newer_audit', 'newer_audit.id', '=', 'newer.oil_audit_id')
            ->whereColumn('newer_audit.machine_id', 'oil_audits.machine_id')
            ->whereColumn('newer.actioned_at', 'oil_audit_follow_ups.actioned_at')
            ->whereColumn('newer.pic_name', 'oil_audit_follow_ups.pic_name')
            ->where(fn (Builder $later) => $later
                ->whereColumn('newer_audit.audited_at', '>', 'oil_audits.audited_at')
                ->orWhere(fn (Builder $tie) => $tie
                    ->whereColumn('newer_audit.audited_at', 'oil_audits.audited_at')
                    ->whereColumn('newer_audit.id', '>', 'oil_audits.id')));
    }

    /** Searches only the lines the row displays. */
    private function matchingAuditFinding(Builder $query, string $like): void
    {
        $query->selectRaw('1')
            ->from('oil_audit_follow_up_problems as p')
            ->join('oil_audit_follow_up_findings as f', 'f.oil_audit_follow_up_problem_id', '=', 'p.id')
            ->whereColumn('p.oil_audit_follow_up_id', 'oil_audit_follow_ups.id')
            ->where('p.problem', OilAuditFollowUp::GEARBOX_PROBLEM)
            ->where(function (Builder $q) {
                foreach (PMSchedule::GEARBOX_KEYWORDS as $keyword) {
                    $q->orWhere('f.finding', 'like', "%{$keyword}%");
                }
            })
            ->where(fn (Builder $q) => $q->where('p.problem', 'like', $like)->orWhere('f.finding', 'like', $like));
    }

    private function pmRows(string $search): Builder
    {
        $query = DB::table('pm_schedules')
            ->leftJoin('gearbox_pm_remarks', 'gearbox_pm_remarks.pm_schedule_id', '=', 'pm_schedules.id')
            ->selectRaw("'".self::SOURCE_PM."' as source, pm_schedules.id as id, pm_schedules.order_number, pm_schedules.machine_number, pm_schedules.machine_type, ".self::PM_ACTION_DATE." as action_date, '".GearboxRecord::BREAKDOWN_TYPE_PM."' as breakdown_type, pm_schedules.pic, NULL as problem, gearbox_pm_remarks.remarks as remarks, NULL as created_by")
            ->where('pm_schedules.area', GearboxRecord::AREA)
            ->where('pm_schedules.gearbox_problem', 'YES')
            ->whereRaw(self::PM_ACTION_DATE.' IS NOT NULL');

        if ($search !== '') {
            $like = "%{$search}%";

            $query->where(function (Builder $q) use ($like) {
                $q->where('pm_schedules.order_number', 'like', $like)
                    ->orWhere('pm_schedules.machine_number', 'like', $like)
                    ->orWhere('pm_schedules.pic', 'like', $like)
                    ->orWhere('gearbox_pm_remarks.remarks', 'like', $like)
                    ->orWhereExists(fn (Builder $problems) => $this->matchingGearboxProblem($problems, $like));
            });
        }

        return $query;
    }

    /** Only gearbox problems count, since those are the only ones the row displays. */
    private function matchingGearboxProblem(Builder $query, string $like): void
    {
        $query->selectRaw('1')
            ->from('pm_problems')
            ->join('machine_problems', 'machine_problems.id', '=', 'pm_problems.machine_problem_id')
            ->leftJoin('machine_problem_findings', 'machine_problem_findings.id', '=', 'pm_problems.machine_problem_finding_id')
            ->whereColumn('pm_problems.pm_schedule_id', 'pm_schedules.id')
            ->where(function (Builder $q) {
                foreach (PMSchedule::GEARBOX_KEYWORDS as $keyword) {
                    $q->orWhere('machine_problems.problem', 'like', "%{$keyword}%");
                }
            })
            ->where(function (Builder $q) use ($like) {
                $q->where('machine_problems.problem', 'like', $like)
                    ->orWhere('machine_problem_findings.finding', 'like', $like);
            });
    }

    private function manualRows(string $search): Builder
    {
        $query = DB::table('gearbox_records')
            ->selectRaw("'".self::SOURCE_MANUAL."' as source, id, order_number, machine_number, machine_type, action_date, breakdown_type, pic, problem, remarks, created_by");

        if ($search !== '') {
            $like = "%{$search}%";

            $query->where(function (Builder $q) use ($like) {
                foreach (['order_number', 'machine_number', 'pic', 'problem', 'remarks'] as $column) {
                    $q->orWhere($column, 'like', $like);
                }
            });
        }

        return $query;
    }
}
