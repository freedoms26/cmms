<?php

namespace App\Services\ProblemPredictor;

use App\Models\AiProblemMachine;
use App\Models\AiProblemPrediction;
use App\Models\AiProblemRun;
use App\Models\Machine;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Freezes today's prediction for every active machine into the ai_problem_* tables.
 * Reads PM and Oil Audit history; writes nowhere else.
 */
class PredictorRunner
{
    public const STORED_PER_RANKING = 10;

    public function __construct(
        private PredictorData $data = new PredictorData,
        private PredictorEvaluator $evaluator = new PredictorEvaluator,
    ) {}

    public function run(User $user): AiProblemRun
    {
        $run = AiProblemRun::create([
            'user_id' => $user->id,
            'status' => AiProblemRun::RUNNING,
            'algorithm_version' => PredictorEngine::VERSION,
            'parameters' => [
                'prior' => PredictorEngine::PRIOR,
                'min_sample' => PredictorEngine::MIN_SAMPLE,
                'top' => PredictorEngine::TOP,
                'stored_per_ranking' => self::STORED_PER_RANKING,
            ],
            'started_at' => now(),
        ]);

        try {
            DB::transaction(fn () => $this->execute($run));
        } catch (Throwable $e) {
            report($e);
            $run->update(['status' => AiProblemRun::FAILED, 'error' => mb_substr($e->getMessage(), 0, 1000), 'finished_at' => now()]);
        }

        return $run->fresh();
    }

    private function execute(AiProblemRun $run): void
    {
        $catalog = $this->data->catalog();
        $findings = $this->data->findings();
        $history = $this->data->history();
        $engine = new PredictorEngine($catalog, $findings, $history);
        $naive = new PredictorEngine($catalog, $findings, $history, 0);

        $machines = Machine::query()->where('status', 'ACTIVE')->orderBy('id')->get(['id', 'machine_number', 'machine_type', 'area']);

        $lastCompleted = [];
        $typeCounts = [];
        foreach ($history as $pm) {
            $lastCompleted[$pm['machine_id']] = $pm['date'];
            $typeCounts[$pm['type']] = ($typeCounts[$pm['type']] ?? 0) + 1;
        }

        $today = now()->toDateString();
        $evidence = $this->data->oilEvidence($machines->mapWithKeys(fn (Machine $m) => [
            $m->id => ['machine_id' => $m->id, 'cutoff' => $today, 'after' => $lastCompleted[$m->id] ?? null],
        ])->all());

        $now = now();
        $machineRows = [];
        $predictionRows = [];
        $sufficient = 0;
        $withEvidence = 0;

        foreach ($machines as $machine) {
            $forecast = $engine->forecast($machine->machine_type);
            $ranked = $engine->withEvidence($machine->machine_type, $evidence[$machine->id] ?? []);
            $hasEvidence = array_filter($ranked, fn (array $e) => $e['evidence'] !== []) !== [];
            $isSufficient = $forecast['status'] === PredictorEngine::SUFFICIENT;
            $sufficient += $isSufficient ? 1 : 0;
            $withEvidence += $hasEvidence ? 1 : 0;

            $machineRows[] = [
                'run_id' => $run->id,
                'machine_id' => $machine->id,
                'machine_number' => $machine->machine_number,
                'machine_type' => $machine->machine_type,
                'area' => $machine->area,
                'status' => $forecast['status'],
                'type_pm_count' => $typeCounts[$machine->machine_type] ?? 0,
                'has_evidence' => $hasEvidence,
                'created_at' => $now,
                'updated_at' => $now,
            ];

            $naiveEntries = array_values(array_filter($naive->forecast($machine->machine_type)['entries'], fn (array $e) => $e['type_hits'] > 0));
            array_push($predictionRows, ...$this->predictionRows($run->id, $machine->id, $naiveEntries, $forecast['entries'], $ranked, $now));
        }

        foreach (array_chunk($machineRows, 500) as $chunk) {
            AiProblemMachine::insert($chunk);
        }
        foreach (array_chunk($predictionRows, 500) as $chunk) {
            AiProblemPrediction::insert($chunk);
        }

        $dates = array_column($history, 'date');

        $run->update([
            'status' => AiProblemRun::COMPLETED,
            'history_pm_count' => count($history),
            'history_from' => $dates ? min($dates) : null,
            'history_to' => $dates ? max($dates) : null,
            'summary' => [
                'machines' => $machines->count(),
                'sufficient' => $sufficient,
                'insufficient' => $machines->count() - $sufficient,
                'with_evidence' => $withEvidence,
            ],
            'backtest' => $this->evaluator->backtest($catalog, $findings, $history, $this->data->oilEvidenceForHistory($history)),
            'finished_at' => now(),
        ]);
    }

    /** @return list<array<string, mixed>> one row per problem that is in at least one stored top list */
    private function predictionRows(int $runId, int $machineId, array $naive, array $engine, array $withEvidence, mixed $now): array
    {
        $rows = [];

        // Engine first, so a row's score is the engine's whenever the engine ranked it.
        foreach (['engine' => $engine, 'naive' => $naive, 'evidence' => $withEvidence] as $ranking => $entries) {
            foreach (array_slice($entries, 0, self::STORED_PER_RANKING) as $index => $entry) {
                $rows[$entry['key']] ??= [
                    'run_id' => $runId,
                    'machine_id' => $machineId,
                    'machine_problem_id' => $entry['problem_id'],
                    'problem_key' => $entry['key'],
                    'problem' => $entry['problem'],
                    'naive_rank' => null,
                    'naive_finding_id' => null,
                    'engine_rank' => null,
                    'finding_id' => null,
                    'finding' => null,
                    'evidence_rank' => null,
                    'evidence_finding_id' => null,
                    'evidence_finding' => null,
                    'evidence' => null,
                    'score' => round($entry['score'], 4),
                    'type_hits' => $entry['type_hits'],
                    'type_total' => $entry['type_total'],
                    'pool_hits' => $entry['pool_hits'],
                    'pool_total' => $entry['pool_total'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ];

                $row = &$rows[$entry['key']];
                $row[$ranking.'_rank'] = $index + 1;

                if ($ranking === 'naive') {
                    $row['naive_finding_id'] = $entry['finding_id'];
                } elseif ($ranking === 'engine') {
                    $row['finding_id'] = $entry['finding_id'];
                    $row['finding'] = $entry['finding'];
                } else {
                    $row['evidence_finding_id'] = $entry['finding_id'];
                    $row['evidence_finding'] = $entry['finding'];
                    $row['evidence'] = $entry['evidence'] === [] ? null : json_encode($entry['evidence']);
                }

                unset($row);
            }
        }

        return array_values($rows);
    }
}
