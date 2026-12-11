<?php

namespace App\Http\Controllers\MaintenanceIntelligence;

use App\Http\Controllers\Controller;
use App\Models\AiMlDatasetRow;
use App\Models\AiMlPrediction;
use App\Models\AiMlRun;
use App\Models\PMSchedule;
use App\Services\ProblemPredictor\PredictorData;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Machine learning version of the Machine Problem Predictor (ADMIN only, via the route
 * group). Reads what the Python training job posted; nothing here trains or writes.
 */
class ProblemMlController extends Controller
{
    private const PER_PAGE = 20;

    private const TEST_PER_PAGE = 25;

    private const TRAIN_PER_PAGE = 50;

    private const VIEWS = ['overview', 'training', 'testing'];

    public function prediction(Request $request, PredictorData $data)
    {
        $run = AiMlRun::query()->where('status', AiMlRun::TRAINED)->latest('id')->first();
        $latest = AiMlRun::query()->latest('id')->first();
        $filters = [
            'machine_type' => $request->string('machine_type')->toString(),
            'machine' => $request->string('machine')->trim()->toString(),
        ];
        $view = ['run' => $run, 'latest' => $latest, 'filters' => $filters];

        if ($run === null) {
            return view('maintenance-intelligence.problem-predictor-ml', $view);
        }

        $nextPlan = PMSchedule::query()
            ->selectRaw('MIN(plan_date)')
            ->whereColumn('pm_schedules.machine_id', 'ai_ml_predictions.machine_id')
            ->whereIn('status', PMSchedule::PLANNABLE_STATUSES);

        // Rank 1 exists exactly once per machine, so it lists each machine once.
        $machines = AiMlPrediction::query()
            ->where('run_id', $run->id)
            ->where('rank', 1)
            ->select('machine_id', 'machine_number', 'machine_type', 'type_pm_count')
            ->selectSub($nextPlan, 'next_plan_date')
            ->when($filters['machine_type'] !== '', fn ($q) => $q->where('machine_type', $filters['machine_type']))
            ->when($filters['machine'] !== '', fn ($q) => $q->where('machine_number', 'like', '%'.$filters['machine'].'%'))
            ->orderByRaw('next_plan_date IS NULL')
            ->orderBy('next_plan_date')
            ->orderBy('machine_number')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        $ids = $machines->pluck('machine_id')->all();

        return view('maintenance-intelligence.problem-predictor-ml', $view + [
            'machines' => $machines,
            'top' => AiMlPrediction::query()->where('run_id', $run->id)->whereIn('machine_id', $ids)->where('rank', '<=', 5)->orderBy('rank')->get()->groupBy('machine_id'),
            'notes' => $data->openNotes($ids),
            'machineTypes' => AiMlPrediction::query()->where('run_id', $run->id)->where('rank', 1)->distinct()->orderBy('machine_type')->pluck('machine_type'),
        ]);
    }

    public function model(Request $request)
    {
        $run = AiMlRun::query()->latest('id')->first();
        $view = in_array($request->query('view'), self::VIEWS, true) ? $request->query('view') : 'overview';

        // Only a trained run has training and testing rows to show.
        if (! $run?->isTrained()) {
            $view = 'overview';
        }

        $extra = match ($view) {
            'training' => $this->training($request, $run),
            'testing' => $this->testing($run),
            default => [],
        };

        return view('maintenance-intelligence.problem-predictor-model', array_merge(
            ['view' => $view, 'run' => $run, 'runs' => AiMlRun::query()->latest('id')->limit(10)->get()],
            $extra,
        ));
    }

    public function download(Request $request)
    {
        $run = AiMlRun::query()->where('status', AiMlRun::TRAINED)->latest('id')->firstOrFail();
        $split = strtoupper($request->string('split')->toString());

        return response()->streamDownload(function () use ($run, $split) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['split', 'pm_date', 'machine_number', 'machine_type', 'problem', 'recorded', 'probability', 'rank', 'plain_frequency_rank', 'statistical_rank']);

            AiMlDatasetRow::query()->where('run_id', $run->id)
                ->when(in_array($split, ['TRAIN', 'TEST'], true), fn ($q) => $q->where('split', $split))
                ->orderBy('split', 'desc')->orderBy('pm_date')->orderBy('pm_id')->orderBy('rank')
                ->cursor()
                ->each(fn (AiMlDatasetRow $r) => fputcsv($out, [
                    $r->split, $r->pm_date->toDateString(), $r->machine_number, $r->machine_type, $r->problem,
                    $r->actual ? 'YES' : 'NO', rtrim(rtrim(number_format($r->probability, 4, '.', ''), '0'), '.'), $r->rank, $r->baseline_rank, $r->statistical_rank,
                ]));

            fclose($out);
        }, 'problem-predictor-model-rows-'.now()->toDateString().'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** @return array<string, mixed> */
    private function training(Request $request, AiMlRun $run): array
    {
        $filters = [
            'machine_type' => $request->string('machine_type')->toString(),
            'show' => $request->string('show')->toString() === 'recorded' ? 'recorded' : 'all',
        ];

        $rows = AiMlDatasetRow::query()->where('run_id', $run->id)->where('split', 'TRAIN')
            ->when($filters['machine_type'] !== '', fn ($q) => $q->where('machine_type', $filters['machine_type']))
            ->when($filters['show'] === 'recorded', fn ($q) => $q->where('actual', true))
            ->orderByDesc('pm_date')->orderBy('pm_id')->orderBy('rank')
            ->paginate(self::TRAIN_PER_PAGE)
            ->withQueryString();

        return [
            'filters' => $filters,
            'rows' => $rows,
            'machineTypes' => AiMlDatasetRow::query()->where('run_id', $run->id)->where('split', 'TRAIN')->distinct()->orderBy('machine_type')->pluck('machine_type'),
        ];
    }

    /** @return array<string, mixed> one entry per tested PM, newest first */
    private function testing(AiMlRun $run): array
    {
        $pms = [];

        foreach (AiMlDatasetRow::query()->where('run_id', $run->id)->where('split', 'TEST')->orderBy('rank')->cursor() as $row) {
            $pm = &$pms[$row->pm_id];
            $pm ??= ['pm_id' => $row->pm_id, 'date' => $row->pm_date->toDateString(), 'machine' => $row->machine_number, 'type' => $row->machine_type, 'top' => [], 'plain_top' => [], 'recorded' => []];

            if ($row->rank <= 5) {
                $pm['top'][] = ['name' => $row->problem, 'hit' => $row->actual];
            }
            if ($row->baseline_rank <= 5 && $row->actual) {
                $pm['plain_top'][] = $row->problem;
            }
            if ($row->actual) {
                $pm['recorded'][] = $row->problem;
            }
            unset($pm);
        }

        $pms = array_values($pms);
        usort($pms, fn (array $a, array $b) => [$b['date'], $a['machine']] <=> [$a['date'], $b['machine']]);

        $page = LengthAwarePaginator::resolveCurrentPage();

        return [
            'tested' => (new LengthAwarePaginator(array_slice($pms, ($page - 1) * self::TEST_PER_PAGE, self::TEST_PER_PAGE), count($pms), self::TEST_PER_PAGE, $page, ['path' => url()->current()]))->withQueryString(),
        ];
    }
}
