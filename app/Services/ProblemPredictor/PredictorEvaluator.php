<?php

namespace App\Services\ProblemPredictor;

/**
 * Rolling backtest: every finished PM is predicted only from PMs completed before
 * the day it started, then compared with the problems it really recorded.
 */
class PredictorEvaluator
{
    public const VARIANTS = ['naive', 'engine', 'evidence'];

    /**
     * @param  list<array{pm_id:int,type:string,date:string,start:string,problems:list<array{key:string,finding_id:?int}>}>  $history
     * @param  array<int, list<array{key:string,finding:?string,reason:string}>>  $evidenceByPm
     * @return array{tested:int, skipped:int, test_from:?string, test_to:?string, random_recall:?float, all:array, with_evidence:array}
     */
    public function backtest(array $catalog, array $findings, array $history, array $evidenceByPm, ?string $from = null): array
    {
        $samples = [];
        $dates = [];
        $skipped = 0;
        $randomHits = 0.0;
        $randomActual = 0;

        foreach ($history as $test) {
            if ($from !== null && $test['start'] < $from) {
                continue;
            }

            $train = array_values(array_filter($history, fn (array $pm) => $pm['date'] < $test['start']));
            $engine = new PredictorEngine($catalog, $findings, $train);
            $forecast = $engine->forecast($test['type']);

            if ($forecast['status'] !== PredictorEngine::SUFFICIENT) {
                $skipped++;

                continue;
            }

            $evidence = $evidenceByPm[$test['pm_id']] ?? [];
            $naive = new PredictorEngine($catalog, $findings, $train, 0);

            $ranked = [
                'naive' => array_values(array_filter($naive->forecast($test['type'])['entries'], fn (array $e) => $e['type_hits'] > 0)),
                'engine' => $forecast['entries'],
                'evidence' => $engine->withEvidence($test['type'], $evidence),
            ];

            $samples[] = ['actual' => $test['problems'], 'has_evidence' => $evidence !== [], 'rankings' => $ranked];

            $catalogSize = count($catalog[$test['type']] ?? []);
            $actual = count(array_unique(array_column($test['problems'], 'key')));
            if ($catalogSize > 0) {
                $randomHits += $actual * min(PredictorEngine::TOP, $catalogSize) / $catalogSize;
                $randomActual += $actual;
            }

            $dates[] = $test['start'];
        }

        return [
            'tested' => count($dates),
            'skipped' => $skipped,
            'test_from' => $dates ? min($dates) : null,
            'test_to' => $dates ? max($dates) : null,
            'random_recall' => $randomActual > 0 ? $randomHits / $randomActual : null,
        ] + $this->tally($samples);
    }

    /**
     * @param  list<array{actual:list<array>, has_evidence:bool, rankings:array<string, list<array>>}>  $samples
     * @return array{all:array, with_evidence:array}
     */
    public function tally(array $samples): array
    {
        $all = $this->emptyTallies();
        $withEvidence = $this->emptyTallies();

        foreach ($samples as $sample) {
            foreach (self::VARIANTS as $variant) {
                $result = $this->score($sample['rankings'][$variant], $sample['actual']);
                $this->add($all[$variant], $result);

                if ($sample['has_evidence']) {
                    $this->add($withEvidence[$variant], $result);
                }
            }
        }

        return [
            'all' => array_map(fn (array $t) => $this->rates($t), $all),
            'with_evidence' => array_map(fn (array $t) => $this->rates($t), $withEvidence),
        ];
    }

    /**
     * Compares the top of a ranking with what one PM recorded. "pair" also requires
     * the predicted finding to be one of the findings recorded for that problem.
     *
     * @param  list<array<string, mixed>>  $ranking
     * @param  list<array{key:string,finding_id:?int}>  $actual
     * @return array{predicted:int, actual_problems:int, actual_pairs:int, problem_hits:int, pair_hits:int}
     */
    public function score(array $ranking, array $actual): array
    {
        $problems = [];
        $pairs = [];
        foreach ($actual as $row) {
            $problems[$row['key']] = true;
            if ($row['finding_id'] !== null) {
                $pairs[$row['key'].'|'.$row['finding_id']] = true;
            }
        }

        $top = array_slice($ranking, 0, PredictorEngine::TOP);
        $problemHits = 0;
        $pairHits = 0;

        foreach ($top as $entry) {
            $problemHits += isset($problems[$entry['key']]) ? 1 : 0;
            $pairHits += isset($pairs[$entry['key'].'|'.$entry['finding_id']]) ? 1 : 0;
        }

        return [
            'predicted' => count($top),
            'actual_problems' => count($problems),
            'actual_pairs' => count($pairs),
            'problem_hits' => $problemHits,
            'pair_hits' => $pairHits,
        ];
    }

    private function emptyTallies(): array
    {
        return array_fill_keys(self::VARIANTS, [
            'pms' => 0, 'pms_with_problem_hit' => 0, 'pms_with_pair_hit' => 0, 'pms_with_actual' => 0,
            'predicted' => 0, 'actual_problems' => 0, 'actual_pairs' => 0, 'problem_hits' => 0, 'pair_hits' => 0,
        ]);
    }

    private function add(array &$tally, array $result): void
    {
        foreach (['predicted', 'actual_problems', 'actual_pairs', 'problem_hits', 'pair_hits'] as $field) {
            $tally[$field] += $result[$field];
        }

        $tally['pms']++;
        $tally['pms_with_actual'] += $result['actual_problems'] > 0 ? 1 : 0;
        $tally['pms_with_problem_hit'] += $result['problem_hits'] > 0 ? 1 : 0;
        $tally['pms_with_pair_hit'] += $result['pair_hits'] > 0 ? 1 : 0;
    }

    private function rates(array $t): array
    {
        $rate = fn (int $part, int $whole) => $whole > 0 ? $part / $whole : null;

        return $t + [
            'problem_recall' => $rate($t['problem_hits'], $t['actual_problems']),
            'problem_precision' => $rate($t['problem_hits'], $t['predicted']),
            'problem_hit_rate' => $rate($t['pms_with_problem_hit'], $t['pms_with_actual']),
            'pair_recall' => $rate($t['pair_hits'], $t['actual_pairs']),
            'pair_precision' => $rate($t['pair_hits'], $t['predicted']),
            'pair_hit_rate' => $rate($t['pms_with_pair_hit'], $t['pms_with_actual']),
        ];
    }
}
