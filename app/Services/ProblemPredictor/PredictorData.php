<?php

namespace App\Services\ProblemPredictor;

use App\Models\GreasingFinding;
use App\Models\Machine;
use App\Models\MachineProblem;
use App\Models\MachineProblemFinding;
use App\Models\OilAudit;
use App\Models\OilAuditFollowUp;
use App\Models\PMSchedule;
use App\Models\PredictiveWorkOrder;
use App\Models\SmallPmFinding;
use App\Services\SparepartPlanningService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Read-only loader that turns CMMS tables into the PredictorEngine input shapes.
 * Measurements, spareparts and checklists are not read: they are filled during
 * the PM being predicted, so using them would leak the answer.
 */
class PredictorData
{
    public const DATASET_SCHEMA = 1;

    /** @return array<string, array<string, array{problem_id:int,name:string,category:string}>> */
    public function catalog(): array
    {
        $catalog = [];

        foreach (MachineProblem::query()->orderBy('id')->get(['id', 'machine_type', 'category', 'problem']) as $row) {
            $catalog[$row->machine_type][PredictorEngine::normalize($row->problem)] ??= [
                'problem_id' => $row->id,
                'name' => trim((string) preg_replace('/\s+/u', ' ', $row->problem)),
                'category' => PredictorEngine::normalize($row->category),
            ];
        }

        return $catalog;
    }

    /** @return array<string, array<int, string>> */
    public function findings(): array
    {
        $findings = [];

        foreach (MachineProblemFinding::query()->orderBy('id')->get(['id', 'category', 'finding']) as $row) {
            $findings[PredictorEngine::normalize($row->category)][$row->id] = trim($row->finding);
        }

        return $findings;
    }

    /**
     * Finished PMs, oldest completion first. "date" is the completion day and "start"
     * the first working day, which is the cutoff for anything used to predict it.
     *
     * @return list<array{pm_id:int,machine_id:int,type:string,date:string,start:string,started_at:string,problems:list<array{key:string,finding_id:?int}>}>
     */
    public function history(): array
    {
        $pms = PMSchedule::query()
            ->whereIn('status', PMSchedule::DONE_STATUSES)
            ->select(['pm_schedules.id', 'pm_schedules.machine_id', 'pm_schedules.machine_type', 'pm_schedules.actual_date'])
            ->selectRaw(SparepartPlanningService::COMPLETION_DATE_SQL.' as completed_on')
            ->addSelect('pm_schedules.start_time')
            ->with(['problems.machineProblem:id,problem', 'workSessions:id,pm_schedule_id,actual_date,start_time'])
            ->get();

        $history = [];

        foreach ($pms as $pm) {
            if (! $pm->completed_on) {
                continue;
            }

            $session = $pm->workSessions->sortBy(fn ($s) => $s->actual_date.' '.$s->start_time)->first();
            $start = substr((string) ($session?->actual_date ?: $pm->actual_date ?: $pm->completed_on), 0, 10);
            $time = (string) ($session?->start_time ?: $pm->start_time ?: '00:00:00');

            $history[] = [
                'pm_id' => $pm->id,
                'machine_id' => (int) $pm->machine_id,
                'type' => $pm->machine_type,
                'date' => substr((string) $pm->completed_on, 0, 10),
                'start' => $start,
                'started_at' => $start.' '.substr(strlen($time) === 5 ? $time.':00' : $time, 0, 8),
                'problems' => $pm->problems
                    ->filter(fn ($row) => $row->machineProblem !== null)
                    ->map(fn ($row) => [
                        'key' => PredictorEngine::normalize($row->machineProblem->problem),
                        'finding_id' => $row->machine_problem_finding_id === null ? null : (int) $row->machine_problem_finding_id,
                    ])
                    ->values()
                    ->all(),
            ];
        }

        usort($history, fn (array $a, array $b) => [$a['date'], $a['pm_id']] <=> [$b['date'], $b['pm_id']]);

        return $history;
    }

    /**
     * Oil Audit follow-ups that point at a part of the machine. Only those recorded
     * before the cutoff day and after the machine's previous finished PM count.
     *
     * @param  array<int|string, array{machine_id:int, cutoff:string, after:?string}>  $targets
     * @return array<int|string, list<array{key:string,finding:?string,reason:string}>> same keys as $targets
     */
    public function oilEvidence(array $targets): array
    {
        $byMachine = [];

        foreach (array_chunk(array_unique(array_column($targets, 'machine_id')), 500) as $machineIds) {
            $followUps = OilAuditFollowUp::query()
                ->whereHas('oilAudit', fn ($q) => $q->whereIn('machine_id', $machineIds))
                ->with(['oilAudit:id,machine_id', 'problems.findings'])
                ->orderBy('actioned_at')
                ->get();

            foreach ($followUps as $followUp) {
                $byMachine[$followUp->oilAudit->machine_id][] = $followUp;
            }
        }

        $evidence = [];

        foreach ($targets as $id => $target) {
            $evidence[$id] = [];

            foreach ($byMachine[$target['machine_id']] ?? [] as $followUp) {
                $day = Carbon::parse($followUp->actioned_at)->toDateString();

                if ($day >= $target['cutoff'] || ($target['after'] !== null && $day <= $target['after'])) {
                    continue;
                }

                foreach ($followUp->problems as $problem) {
                    foreach ($problem->findings as $location) {
                        foreach (PredictorEngine::oilFollowUpTargets($problem->problem, $location->finding) as $hit) {
                            $evidence[$id][] = $hit + [
                                'reason' => 'Oil audit follow-up '.Carbon::parse($day)->format('d-m-Y').": {$problem->problem}, {$location->finding}",
                            ];
                        }
                    }
                }
            }
        }

        return $evidence;
    }

    /**
     * Evidence for each PM of a history list, cut off at that PM's first working day.
     *
     * @return array<int, list<array{key:string,finding:?string,reason:string}>> keyed by pm_id, empty ones omitted
     */
    public function oilEvidenceForHistory(array $history): array
    {
        $completions = [];
        foreach ($history as $pm) {
            $completions[$pm['machine_id']][] = $pm['date'];
        }

        $targets = [];
        foreach ($history as $pm) {
            $earlier = array_filter($completions[$pm['machine_id']], fn (string $date) => $date < $pm['start']);

            $targets[$pm['pm_id']] = [
                'machine_id' => $pm['machine_id'],
                'cutoff' => $pm['start'],
                'after' => $earlier ? max($earlier) : null,
            ];
        }

        return array_filter($this->oilEvidence($targets));
    }

    /**
     * Everything the Python pipeline learns from. It leaves the server, so it carries
     * ids, dates and catalog values only: no people, machine numbers or free text.
     *
     * @return array<string, mixed>
     */
    public function dataset(): array
    {
        $catalog = [];
        foreach ($this->catalog() as $type => $problems) {
            foreach ($problems as $key => $item) {
                $catalog[] = ['machine_type' => (string) $type, 'key' => $key] + $item;
            }
        }

        $findings = [];
        foreach ($this->findings() as $category => $options) {
            foreach ($options as $id => $name) {
                $findings[] = ['id' => $id, 'category' => (string) $category, 'name' => $name];
            }
        }

        $day = fn ($value) => substr((string) $value, 0, 10);
        $dated = fn ($query, string $column) => $query
            ->whereNotNull('machine_id')->whereNotNull($column)->orderBy('id')->toBase()
            ->get(['machine_id', $column])
            ->map(fn ($row) => ['machine_id' => (int) $row->machine_id, 'date' => $day($row->{$column})])
            ->all();

        $followUps = DB::table('oil_audit_follow_up_findings as location')
            ->join('oil_audit_follow_up_problems as problem', 'problem.id', '=', 'location.oil_audit_follow_up_problem_id')
            ->join('oil_audit_follow_ups as follow_up', 'follow_up.id', '=', 'problem.oil_audit_follow_up_id')
            ->join('oil_audits as audit', 'audit.id', '=', 'follow_up.oil_audit_id')
            ->orderBy('location.id')
            ->get(['audit.machine_id', 'follow_up.actioned_at', 'problem.problem', 'location.finding']);

        return [
            'schema_version' => self::DATASET_SCHEMA,
            'generated_at' => now()->format('Y-m-d H:i:s'),
            'catalog' => $catalog,
            'findings' => $findings,
            'pms' => array_map(fn (array $pm) => [
                'pm_id' => $pm['pm_id'],
                'machine_id' => $pm['machine_id'],
                'type' => (string) $pm['type'],
                'completed_on' => $pm['date'],
                'started_on' => $pm['start'],
                'problems' => $pm['problems'],
            ], $this->history()),
            'machines' => Machine::query()->where('status', 'ACTIVE')->orderBy('id')->toBase()
                ->get(['id', 'machine_type', 'area'])
                ->map(fn ($m) => ['id' => (int) $m->id, 'type' => (string) $m->machine_type, 'area' => (string) $m->area])
                ->all(),
            'oil_audits' => OilAudit::query()->orderBy('id')->toBase()
                ->get(['machine_id', 'audited_at', 'condition'])
                ->map(fn ($a) => ['machine_id' => (int) $a->machine_id, 'date' => $day($a->audited_at), 'condition' => $a->condition])
                ->all(),
            'oil_followups' => $followUps->map(fn ($f) => [
                'machine_id' => (int) $f->machine_id,
                'date' => $day($f->actioned_at),
                'problem' => $f->problem,
                'location' => $f->finding,
            ])->all(),
            'greasing_findings' => $dated(GreasingFinding::query(), 'created_at'),
            'predictive_orders' => $dated(PredictiveWorkOrder::query(), 'wo_date'),
        ];
    }

    /**
     * What is currently open on each machine. Shown next to a prediction as context;
     * it never changes the ranking.
     *
     * @param  list<int>  $machineIds
     * @return array<int, list<string>>
     */
    public function openNotes(array $machineIds): array
    {
        $notes = [];

        $audits = OilAudit::query()
            ->whereIn('machine_id', $machineIds)
            ->requiringFollowUp()
            ->whereDoesntHave('followUp')
            ->orderBy('audited_at')
            ->get(['id', 'machine_id', 'condition', 'audited_at']);

        foreach ($audits->keyBy('machine_id') as $machineId => $audit) {
            $notes[$machineId][] = 'Oil audit without follow-up: '.$audit->conditionLabel().' ('.$audit->audited_at->format('d-m-Y').')';
        }

        $counts = [
            'open greasing findings' => GreasingFinding::query()->where('status', 'OPEN'),
            'open predictive work orders' => PredictiveWorkOrder::query()->where('status', PredictiveWorkOrder::STATUS_OPEN),
            'dead blower filter findings' => SmallPmFinding::query()->where('status', 'OPEN'),
        ];

        foreach ($counts as $label => $query) {
            $rows = $query->whereIn('machine_id', $machineIds)->selectRaw('machine_id, COUNT(*) as total')->groupBy('machine_id')->toBase()->get();

            foreach ($rows as $row) {
                $notes[$row->machine_id][] = ucfirst($label).': '.$row->total;
            }
        }

        return $notes;
    }
}
