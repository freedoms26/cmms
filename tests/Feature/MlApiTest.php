<?php

use App\Models\AiMlDatasetRow;
use App\Models\AiMlPrediction;
use App\Models\AiMlRun;
use App\Models\Machine;
use App\Models\OilAudit;
use App\Models\PMSchedule;
use App\Models\User;
use App\Services\ProblemPredictor\MlResultStore;

require_once __DIR__.'/../Support/ml_fixtures.php';

beforeEach(fn () => config(['services.ml.token' => ML_TOKEN]));

it('refuses calls without the right token, and every call when the token is not set', function () {
    $this->getJson('/api/ml/problem-predictor/dataset')->assertUnauthorized();
    $this->getJson('/api/ml/problem-predictor/dataset', mlHeaders('wrong'))->assertUnauthorized();
    $this->postJson('/api/ml/problem-predictor/results', [], mlHeaders('wrong'))->assertUnauthorized();

    config(['services.ml.token' => '']);

    $this->getJson('/api/ml/problem-predictor/dataset', mlHeaders(''))->assertUnauthorized();
    $this->getJson('/api/ml/problem-predictor/dataset', mlHeaders(ML_TOKEN))->assertUnauthorized();
    expect(AiMlRun::count())->toBe(0);
});

it('serves the dataset without names, machine numbers or free text', function () {
    $machine = Machine::create(['machine_number' => 'API-SECRET-1', 'area' => 'WWD', 'machine_type' => 'NDE SW']);
    PMSchedule::create([
        'machine_id' => $machine->id, 'machine_number' => 'API-SECRET-1', 'machine_type' => 'NDE SW', 'area' => 'WWD',
        'plan_date' => '2026-10-05', 'plan_month' => 'October', 'plan_year' => 2026, 'actual_date' => '2026-10-05',
        'status' => 'FINISHED', 'pic' => 'SECRETPIC', 'remarks' => 'SECRETREMARK', 'order_number' => 'ORDSECRET',
    ]);
    OilAudit::create([
        'machine_id' => $machine->id, 'machine_number' => 'API-SECRET-1', 'machine_type' => 'NDE SW', 'area' => 'WWD',
        'condition' => 'OKE', 'audited_by_name' => 'SECRETNAME', 'audited_at' => '2026-10-01 08:00:00', 'audit_date' => '2026-10-01',
    ]);

    $response = $this->getJson('/api/ml/problem-predictor/dataset', mlHeaders())->assertOk();
    $json = $response->getContent();

    $response->assertJsonPath('schema_version', 1)->assertJsonCount(1, 'pms')->assertJsonCount(1, 'oil_audits');
    foreach (['SECRETPIC', 'SECRETREMARK', 'ORDSECRET', 'SECRETNAME', 'API-SECRET-1'] as $secret) {
        expect($json)->not->toContain($secret);
    }
});

it('stores a trained result with its rows and predictions', function () {
    $machine = Machine::create(['machine_number' => 'ML-1', 'area' => 'WWD', 'machine_type' => 'NDE SW']);

    $this->postJson('/api/ml/problem-predictor/results', mlPayload($machine), mlHeaders())
        ->assertCreated()
        ->assertJsonPath('status', 'TRAINED')
        ->assertJsonPath('released', true);

    $run = AiMlRun::sole();
    expect($run->released)->toBeTrue()
        ->and($run->champion)->toBe('Logistic Regression')
        ->and($run->metrics['test']['model']['recall_at_5'])->toBe(0.7)
        ->and(AiMlDatasetRow::where('split', 'TRAIN')->count())->toBe(2)
        ->and(AiMlDatasetRow::where('split', 'TEST')->count())->toBe(2)
        ->and(AiMlDatasetRow::first()->machine_number)->toBe('ML-1');

    $prediction = AiMlPrediction::sole();
    expect($prediction->machine_number)->toBe('ML-1')->and($prediction->oil_context)->toBe(['2026-11-20: Bocor Oli, Kapstan 3']);
});

it('stores a run that could not train, with the reason and no rows', function () {
    $payload = [
        'status' => 'INSUFFICIENT_DATA', 'algorithm_version' => 'ml-1.0', 'dataset_generated_on' => '2026-12-09',
        'finished_pm_count' => 5, 'reason' => 'No machine type has 10 finished PMs yet.',
        'readiness' => [['type' => 'NDE SW', 'pm_count' => 5, 'required' => 10, 'eligible' => false, 'machines' => 62]],
    ];

    $this->postJson('/api/ml/problem-predictor/results', $payload, mlHeaders())->assertCreated()->assertJsonPath('released', false);
    $this->postJson('/api/ml/problem-predictor/results', array_diff_key($payload, ['reason' => 1]), mlHeaders())->assertUnprocessable();

    expect(AiMlRun::count())->toBe(1)->and(AiMlRun::sole()->reason)->toContain('10 finished PMs')->and(AiMlDatasetRow::count())->toBe(0);
});

it('saves nothing when the payload is wrong', function () {
    $machine = Machine::create(['machine_number' => 'ML-2', 'area' => 'WWD', 'machine_type' => 'NDE SW']);
    $good = mlPayload($machine);

    $missingMetric = $good;
    unset($missingMetric['metrics']['test']['model']['recall_at_5']);
    $badProbability = $good;
    $badProbability['dataset_rows'][0]['probability'] = 1.7;
    $noGate = array_diff_key($good, ['gate' => 1]);
    $unknownMachine = $good;
    $unknownMachine['predictions'][0]['machine_id'] = 999999;
    $badSplit = $good;
    $badSplit['dataset_rows'][0]['split'] = 'VALID';

    foreach (['missing metric' => $missingMetric, 'probability above 1' => $badProbability, 'no gate' => $noGate, 'unknown machine' => $unknownMachine, 'bad split' => $badSplit] as $label => $payload) {
        $this->postJson('/api/ml/problem-predictor/results', $payload, mlHeaders())->assertUnprocessable();
    }

    expect(AiMlRun::count())->toBe(0)->and(AiMlDatasetRow::count())->toBe(0)->and(AiMlPrediction::count())->toBe(0);
});

it('keeps the row detail of recent runs only', function () {
    $machine = Machine::create(['machine_number' => 'ML-3', 'area' => 'WWD', 'machine_type' => 'NDE SW']);
    $old = [];
    foreach (range(1, MlResultStore::KEEP_DETAIL_RUNS) as $i) {
        $run = AiMlRun::create(['status' => 'TRAINED', 'algorithm_version' => 'x', 'readiness' => []]);
        AiMlPrediction::create(['run_id' => $run->id, 'machine_id' => $machine->id, 'machine_number' => 'ML-3', 'machine_type' => 'NDE SW', 'problem_id' => 1,
            'problem_key' => 'a', 'problem' => 'A', 'probability' => 0.5, 'rank' => 1, 'baseline_rank' => 1, 'type_hits' => 0, 'type_pm_count' => 0]);
        $old[] = $run->id;
    }

    $this->postJson('/api/ml/problem-predictor/results', mlPayload($machine), mlHeaders())->assertCreated();

    expect(AiMlRun::count())->toBe(MlResultStore::KEEP_DETAIL_RUNS + 1)
        ->and(AiMlPrediction::where('run_id', $old[0])->count())->toBe(0)
        ->and(AiMlPrediction::where('run_id', $old[1])->count())->toBe(1);
});

it('accepts a result the size of a real run within a few seconds', function () {
    // The harness holds the payload several times over; the server does not.
    ini_set('memory_limit', '768M');
    $machine = Machine::create(['machine_number' => 'ML-BIG', 'area' => 'WWD', 'machine_type' => 'NDE SW']);
    $payload = mlPayload($machine);
    $row = $payload['dataset_rows'][0];
    $prediction = $payload['predictions'][0];
    $payload['dataset_rows'] = array_fill(0, 8000, $row);
    $payload['predictions'] = array_fill(0, 6000, $prediction);

    $started = microtime(true);
    $this->postJson('/api/ml/problem-predictor/results', $payload, mlHeaders())->assertCreated();

    expect(microtime(true) - $started)->toBeLessThan(6)
        ->and(AiMlDatasetRow::count())->toBe(8000)
        ->and(AiMlPrediction::count())->toBe(6000);
});

it('reports which row is wrong without listing thousands of errors', function () {
    $machine = Machine::create(['machine_number' => 'ML-ERR', 'area' => 'WWD', 'machine_type' => 'NDE SW']);
    $payload = mlPayload($machine);
    $payload['dataset_rows'] = array_fill(0, 200, $payload['dataset_rows'][0]);
    foreach ([3, 150] as $i) {
        $payload['dataset_rows'][$i]['probability'] = 'high';
    }
    $payload['predictions'][0]['oil_context'] = [123];

    $response = $this->postJson('/api/ml/problem-predictor/results', $payload, mlHeaders())->assertUnprocessable();

    expect(array_keys($response->json('errors')))->toContain('dataset_rows.3.probability', 'dataset_rows.150.probability', 'predictions.0.oil_context');
    expect(AiMlRun::count())->toBe(0);
});

it('keeps every figure the pages show when a result arrives through the API', function () {
    $machine = Machine::create(['machine_number' => 'ML-PAGES', 'area' => 'WWD', 'machine_type' => 'NDE SW']);
    $this->postJson('/api/ml/problem-predictor/results', mlPayload($machine), mlHeaders())->assertCreated();
    $admin = User::factory()->admin()->create();

    $run = AiMlRun::sole();
    expect($run->metrics['test']['model'])->toHaveKeys(['pair_hits', 'actual_pairs', 'pms_with_hit', 'pms_with_problem', 'confusion'])
        ->and($run->cv)->toHaveKeys(['folds', 'baseline_average_precision']);

    foreach ([route('maintenance-intelligence.problem-predictor.ml'), route('maintenance-intelligence.problem-predictor.model'),
        route('maintenance-intelligence.problem-predictor.model', ['view' => 'training']),
        route('maintenance-intelligence.problem-predictor.model', ['view' => 'testing'])] as $url) {
        $this->actingAs($admin)->get($url)->assertOk();
    }
});
