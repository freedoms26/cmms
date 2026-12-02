<?php

namespace App\Http\Controllers\MaintenanceIntelligence;

use App\Http\Controllers\Controller;
use App\Models\AiProblemPrediction;
use App\Models\AiProblemRun;
use App\Models\PMSchedule;
use App\Services\ProblemPredictor\PredictorData;
use App\Services\ProblemPredictor\PredictorEngine;
use App\Services\ProblemPredictor\PredictorRunner;
use App\Services\ProblemPredictor\SnapshotAccuracy;
use Illuminate\Http\Request;

/**
 * AI Machine Problem Predictor (ADMIN only, via the route group). Deliberately not
 * surfaced in Fill PM: a PIC who sees the prediction would be steered by it.
 */
class ProblemPredictorController extends Controller
{
    private const PER_PAGE = 20;

    public function index(Request $request, PredictorData $data, SnapshotAccuracy $accuracy)
    {
        $run = AiProblemRun::query()->with('user:id,name')->where('status', AiProblemRun::COMPLETED)->latest('id')->first();
        $latestAttempt = AiProblemRun::query()->latest('id')->first();

        $filters = [
            'area' => $request->string('area')->toString(),
            'machine_type' => $request->string('machine_type')->toString(),
            'machine' => $request->string('machine')->trim()->toString(),
            'show' => $request->string('show')->toString() ?: 'predicted',
        ];

        $view = [
            'run' => $run,
            'failedRun' => $latestAttempt?->status === AiProblemRun::FAILED ? $latestAttempt : null,
            'filters' => $filters,
        ];

        if ($run === null) {
            return view('maintenance-intelligence.problem-predictor', $view);
        }

        $nextPlan = PMSchedule::query()
            ->selectRaw('MIN(plan_date)')
            ->whereColumn('pm_schedules.machine_id', 'ai_problem_machines.machine_id')
            ->whereIn('status', PMSchedule::PLANNABLE_STATUSES);

        $machines = $run->machines()
            ->select('ai_problem_machines.*')
            ->selectSub($nextPlan, 'next_plan_date')
            ->when($filters['area'] !== '', fn ($q) => $q->where('area', $filters['area']))
            ->when($filters['machine_type'] !== '', fn ($q) => $q->where('machine_type', $filters['machine_type']))
            ->when($filters['machine'] !== '', fn ($q) => $q->where('machine_number', 'like', '%'.$filters['machine'].'%'))
            ->when($filters['show'] === 'predicted', fn ($q) => $q->where('status', PredictorEngine::SUFFICIENT))
            ->when($filters['show'] === 'insufficient', fn ($q) => $q->where('status', PredictorEngine::INSUFFICIENT))
            ->when($filters['show'] === 'evidence', fn ($q) => $q->where('has_evidence', true))
            ->orderByRaw('next_plan_date IS NULL')
            ->orderBy('next_plan_date')
            ->orderBy('machine_number')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        $machineIds = $machines->pluck('machine_id')->all();

        return view('maintenance-intelligence.problem-predictor', $view + [
            'machines' => $machines,
            'predictions' => AiProblemPrediction::query()->where('run_id', $run->id)->whereIn('machine_id', $machineIds)->get()->groupBy('machine_id'),
            'notes' => $data->openNotes($machineIds),
            'areas' => $run->machines()->distinct()->orderBy('area')->pluck('area'),
            'machineTypes' => $run->machines()->distinct()->orderBy('machine_type')->pluck('machine_type'),
            'live' => $accuracy->report(),
        ]);
    }

    public function run(Request $request, PredictorRunner $runner)
    {
        $run = $runner->run($request->user());
        $ok = $run->status === AiProblemRun::COMPLETED;

        return redirect()
            ->route('maintenance-intelligence.problem-predictor')
            ->with($ok ? 'success' : 'error', $ok
                ? "Prediction saved for {$run->summary['sufficient']} of {$run->summary['machines']} machines."
                : 'The prediction could not be saved. Nothing was changed. The error is recorded in the application log.');
    }
}
