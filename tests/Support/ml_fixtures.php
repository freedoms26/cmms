<?php

use App\Models\Machine;

const ML_TOKEN = 'test-token-123';

function mlHeaders(string $token = ML_TOKEN): array
{
    return ['Authorization' => "Bearer {$token}", 'Accept' => 'application/json'];
}

function mlMetric(float $recall = 0.7, float $ap = 0.5): array
{
    return [
        'pms' => 20, 'hits' => 35, 'actual' => 50, 'predicted' => 100, 'pair_hits' => 20, 'actual_pairs' => 50,
        'pms_with_hit' => 18, 'pms_with_problem' => 20,
        'recall_at_5' => $recall, 'precision_at_5' => 0.35, 'pm_hit_rate' => 0.9, 'pair_recall_at_5' => 0.4,
        'average_precision' => $ap, 'roc_auc' => 0.8,
    ];
}

function mlSplitMetrics(): array
{
    return [
        'model' => mlMetric() + [
            'rows' => 300, 'positives' => 50, 'accuracy' => 0.86, 'always_no_accuracy' => 0.85, 'brier' => 0.1,
            'confusion' => ['true_negative' => 240, 'false_positive' => 10, 'false_negative' => 30, 'true_positive' => 20],
        ],
        'baseline' => mlMetric(0.6, 0.4),
        'statistical' => mlMetric(0.65, 0.45),
    ];
}

/** A payload shaped like ml/problem_predictor's output, small enough to read. */
function mlPayload(Machine $machine, array $override = []): array
{
    $row = fn (string $split, int $pm, string $key, bool $actual, float $p, int $rank) => [
        'split' => $split, 'pm_id' => $pm, 'machine_id' => $machine->id, 'machine_type' => $machine->machine_type,
        'pm_date' => '2026-11-20', 'problem_key' => $key, 'problem' => ucwords($key), 'finding' => 'Aus',
        'actual' => $actual, 'probability' => $p, 'rank' => $rank, 'baseline_rank' => $rank, 'statistical_rank' => $rank,
    ];

    return array_replace([
        'status' => 'TRAINED',
        'algorithm_version' => 'ml-1.0',
        'dataset_generated_on' => '2026-12-09',
        'finished_pm_count' => 124,
        'readiness' => [['type' => 'NDE SW', 'pm_count' => 12, 'required' => 10, 'eligible' => true, 'machines' => 62]],
        'champion' => 'Logistic Regression',
        'split' => [
            'cutoff' => '2026-11-12',
            'train' => ['pms' => 88, 'rows' => 1500, 'from' => '2026-09-29', 'to' => '2026-11-11'],
            'test' => ['pms' => 20, 'rows' => 350, 'from' => '2026-11-12', 'to' => '2026-11-30'],
        ],
        'candidates' => [['name' => 'Logistic Regression', 'params' => ['C' => 0.3], 'cv_average_precision' => 0.46, 'cv' => mlMetric(), 'chosen' => true]],
        'cv' => ['folds' => 4, 'baseline_average_precision' => 0.39],
        'metrics' => ['train' => mlSplitMetrics(), 'test' => mlSplitMetrics()],
        'gate' => ['released' => true, 'checks' => [
            ['key' => 'test_size', 'passed' => true, 'value' => 20, 'required' => 20],
            ['key' => 'recall', 'passed' => true, 'value' => 0.7, 'required' => 0.6],
        ]],
        'vs_statistical' => ['recall_model' => 0.7, 'recall_other' => 0.65, 'average_precision_model' => 0.5, 'average_precision_other' => 0.45, 'win_share' => 0.8, 'model_ahead' => true],
        'importance' => [['feature' => 'type_hits', 'drop' => 0.15]],
        'dataset_rows' => [
            $row('TRAIN', 1, 'belt take up', true, 0.8, 1),
            $row('TRAIN', 1, 'capstan 3', false, 0.1, 2),
            $row('TEST', 2, 'belt take up', true, 0.7, 1),
            $row('TEST', 2, 'capstan 3', true, 0.4, 2),
        ],
        'predictions' => [[
            'machine_id' => $machine->id, 'problem_id' => 5, 'problem_key' => 'belt take up', 'problem' => 'Belt Take Up',
            'finding_id' => 3, 'finding' => 'Aus', 'probability' => 0.71, 'rank' => 1, 'baseline_rank' => 1,
            'type_hits' => 8, 'type_pm_count' => 12, 'oil_context' => ['2026-11-20: Bocor Oli, Kapstan 3'],
        ]],
    ], $override);
}
