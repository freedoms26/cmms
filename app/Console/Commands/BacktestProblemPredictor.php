<?php

namespace App\Console\Commands;

use App\Services\ProblemPredictor\PredictorData;
use App\Services\ProblemPredictor\PredictorEngine;
use App\Services\ProblemPredictor\PredictorEvaluator;
use Illuminate\Console\Command;

class BacktestProblemPredictor extends Command
{
    protected $signature = 'predictor:backtest {--from= : Only test PMs started on or after this date (Y-m-d)}';

    protected $description = 'Backtest the Machine Problem Predictor on finished PMs (reads only)';

    public function handle(PredictorData $data, PredictorEvaluator $evaluator): int
    {
        $history = $data->history();
        $report = $evaluator->backtest(
            $data->catalog(),
            $data->findings(),
            $history,
            $data->oilEvidenceForHistory($history),
            $this->option('from'),
        );

        $this->info('Engine '.PredictorEngine::VERSION.', top '.PredictorEngine::TOP);
        $this->line('Finished PMs: '.count($history).". Tested: {$report['tested']} ({$report['test_from']} to {$report['test_to']}). Skipped, not enough earlier data: {$report['skipped']}.");
        $this->line('Picking '.PredictorEngine::TOP.' catalog problems at random would recall '.$this->percent($report['random_recall']).'.');

        $this->section('All tested PMs', $report['all']);
        $this->section('Only PMs that had oil evidence', $report['with_evidence']);

        return self::SUCCESS;
    }

    private function section(string $title, array $variants): void
    {
        $this->newLine();
        $this->info($title.' (n = '.$variants['engine']['pms'].')');

        $rows = [];
        foreach ($variants as $name => $m) {
            $rows[] = [
                $name,
                $this->percent($m['problem_recall'])." ({$m['problem_hits']}/{$m['actual_problems']})",
                $this->percent($m['problem_precision']),
                $this->percent($m['problem_hit_rate']),
                $this->percent($m['pair_recall'])." ({$m['pair_hits']}/{$m['actual_pairs']})",
                $this->percent($m['pair_precision']),
                $this->percent($m['pair_hit_rate']),
            ];
        }

        $this->table(['Variant', 'Problem recall', 'Precision', 'PM with a hit', 'Pair recall', 'Precision', 'PM with a hit'], $rows);
    }

    private function percent(?float $value): string
    {
        return $value === null ? '-' : number_format($value * 100, 1).'%';
    }
}
