<?php

namespace App\Services\ProblemPredictor;

use App\Models\AiMlDatasetRow;
use App\Models\AiMlPrediction;
use App\Models\AiMlRun;
use App\Models\Machine;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Saves one validated Python result as a run with its dataset rows and predictions,
 * all or nothing, and drops the row detail of runs that are no longer recent.
 */
class MlResultStore
{
    /** Runs whose rows are kept; older runs keep their summary only. */
    public const KEEP_DETAIL_RUNS = 26;

    private const CHUNK = 500;

    /** @param  array<string, mixed>  $data  validated payload */
    public function store(array $data): AiMlRun
    {
        $trained = $data['status'] === AiMlRun::TRAINED;
        $numbers = $trained ? $this->machineNumbers($data) : [];

        return DB::transaction(function () use ($data, $trained, $numbers) {
            $run = AiMlRun::create([
                'status' => $data['status'],
                'algorithm_version' => $data['algorithm_version'],
                'champion' => $data['champion'] ?? null,
                'dataset_generated_on' => $data['dataset_generated_on'],
                'finished_pm_count' => $data['finished_pm_count'],
                'reason' => $data['reason'] ?? null,
                'released' => $trained && $data['gate']['released'],
                'readiness' => $data['readiness'],
                'split' => $data['split'] ?? null,
                'candidates' => $data['candidates'] ?? null,
                'cv' => $data['cv'] ?? null,
                'metrics' => $data['metrics'] ?? null,
                'gate' => $data['gate'] ?? null,
                'vs_statistical' => $data['vs_statistical'] ?? null,
                'importance' => $data['importance'] ?? null,
            ]);

            if ($trained) {
                $this->insert(AiMlDatasetRow::class, array_map(fn (array $row) => [
                    'run_id' => $run->id,
                    'split' => $row['split'],
                    'pm_id' => $row['pm_id'],
                    'machine_id' => $row['machine_id'],
                    'machine_number' => $numbers[$row['machine_id']]['number'],
                    'machine_type' => $row['machine_type'],
                    'pm_date' => substr($row['pm_date'], 0, 10),
                    'problem_key' => $row['problem_key'],
                    'problem' => $row['problem'],
                    'finding' => $row['finding'] ?? null,
                    'actual' => $row['actual'],
                    'probability' => $row['probability'],
                    'rank' => $row['rank'],
                    'baseline_rank' => $row['baseline_rank'],
                    'statistical_rank' => $row['statistical_rank'],
                ], $data['dataset_rows']));

                $this->insert(AiMlPrediction::class, array_map(fn (array $row) => [
                    'run_id' => $run->id,
                    'machine_id' => $row['machine_id'],
                    'machine_number' => $numbers[$row['machine_id']]['number'],
                    'machine_type' => $numbers[$row['machine_id']]['type'],
                    'problem_id' => $row['problem_id'],
                    'problem_key' => $row['problem_key'],
                    'problem' => $row['problem'],
                    'finding_id' => $row['finding_id'] ?? null,
                    'finding' => $row['finding'] ?? null,
                    'probability' => $row['probability'],
                    'rank' => $row['rank'],
                    'baseline_rank' => $row['baseline_rank'],
                    'type_hits' => $row['type_hits'],
                    'type_pm_count' => $row['type_pm_count'],
                    'oil_context' => $row['oil_context'] === [] ? null : json_encode($row['oil_context']),
                ], $data['predictions']));
            }

            $this->pruneDetail();

            return $run;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<int, array{number: string, type: string}>
     *
     * @throws ValidationException
     */
    private function machineNumbers(array $data): array
    {
        $ids = array_unique(array_merge(
            array_column($data['dataset_rows'], 'machine_id'),
            array_column($data['predictions'], 'machine_id'),
        ));

        $known = [];
        foreach (array_chunk($ids, 500) as $chunk) {
            foreach (Machine::query()->whereIn('id', $chunk)->get(['id', 'machine_number', 'machine_type']) as $machine) {
                $known[$machine->id] = ['number' => $machine->machine_number, 'type' => $machine->machine_type];
            }
        }

        $missing = array_diff($ids, array_keys($known));
        if ($missing !== []) {
            throw ValidationException::withMessages(['machine_id' => 'Unknown machine ids: '.implode(', ', array_slice($missing, 0, 10)).'.']);
        }

        return $known;
    }

    /** @param  class-string<Model>  $model */
    private function insert(string $model, array $rows): void
    {
        foreach (array_chunk($rows, self::CHUNK) as $chunk) {
            $model::query()->insert($chunk);
        }
    }

    private function pruneDetail(): void
    {
        $keep = AiMlRun::query()->orderByDesc('id')->limit(self::KEEP_DETAIL_RUNS)->pluck('id');

        AiMlDatasetRow::query()->whereNotIn('run_id', $keep)->delete();
        AiMlPrediction::query()->whereNotIn('run_id', $keep)->delete();
    }
}
