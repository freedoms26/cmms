<?php

namespace App\Services\ProblemPredictor;

use App\Models\AiProblemMachine;
use App\Models\AiProblemPrediction;
use App\Models\AiProblemRun;

/**
 * Compares frozen predictions with PMs finished afterwards. Each PM is judged by
 * the newest run completed before its work started, so no run can see its answer.
 */
class SnapshotAccuracy
{
    public function __construct(
        private PredictorData $data = new PredictorData,
        private PredictorEvaluator $evaluator = new PredictorEvaluator,
    ) {}

    /** @return array{pms:int, without_snapshot:int, all:array, with_evidence:array} */
    public function report(): array
    {
        $runs = AiProblemRun::query()
            ->where('status', AiProblemRun::COMPLETED)
            ->orderByDesc('finished_at')->orderByDesc('id')
            ->get(['id', 'finished_at']);

        $history = $this->data->history();
        $firstRun = $runs->last()?->finished_at->format('Y-m-d H:i:s');

        // PMs that started before the first run could never have a snapshot.
        $candidates = $firstRun === null ? [] : array_filter($history, fn (array $pm) => $pm['started_at'] > $firstRun);

        $machineIds = array_values(array_unique(array_column($candidates, 'machine_id')));
        $covered = [];
        foreach (AiProblemMachine::query()->whereIn('machine_id', $machineIds)->where('status', PredictorEngine::SUFFICIENT)->get(['run_id', 'machine_id']) as $row) {
            $covered[$row->run_id][$row->machine_id] = true;
        }

        $matched = [];
        $without = 0;
        foreach ($candidates as $pm) {
            $run = $runs->first(fn (AiProblemRun $r) => $r->finished_at->format('Y-m-d H:i:s') < $pm['started_at']
                && isset($covered[$r->id][$pm['machine_id']]));

            if ($run === null) {
                $without++;

                continue;
            }

            $matched[] = [$run->id, $pm];
        }

        $predictions = $matched === [] ? collect() : AiProblemPrediction::query()
            ->whereIn('run_id', array_unique(array_column($matched, 0)))
            ->whereIn('machine_id', $machineIds)
            ->get()
            ->groupBy(fn (AiProblemPrediction $p) => $p->run_id.'|'.$p->machine_id);

        $samples = [];
        foreach ($matched as [$runId, $pm]) {
            $rows = $predictions[$runId.'|'.$pm['machine_id']] ?? collect();
            $ranking = fn (string $rank, string $finding) => $rows->whereNotNull($rank)->sortBy($rank)
                ->map(fn (AiProblemPrediction $p) => ['key' => $p->problem_key, 'finding_id' => $p->{$finding}])
                ->values()->all();

            $samples[] = [
                'actual' => $pm['problems'],
                'has_evidence' => $rows->whereNotNull('evidence')->isNotEmpty(),
                'rankings' => [
                    'naive' => $ranking('naive_rank', 'naive_finding_id'),
                    'engine' => $ranking('engine_rank', 'finding_id'),
                    'evidence' => $ranking('evidence_rank', 'evidence_finding_id'),
                ],
            ];
        }

        return ['pms' => count($samples), 'without_snapshot' => $without] + $this->evaluator->tally($samples);
    }
}
