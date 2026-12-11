<?php

use App\Models\AiMlRun;
use App\Models\Machine;
use App\Models\PMSchedule;
use App\Models\User;
use App\Services\ProblemPredictor\MlResultStore;

require_once __DIR__.'/../Support/ml_fixtures.php';

function mlStore(array $payload): AiMlRun
{
    return app(MlResultStore::class)->store($payload);
}

function mlMachine(string $number = 'ML-1'): Machine
{
    return Machine::create(['machine_number' => $number, 'area' => 'WWD', 'machine_type' => 'NDE SW']);
}

function mlAdmin(): User
{
    return User::factory()->admin()->create();
}

it('is for admins only', function (string $state) {
    $user = User::factory()->{$state}()->create();

    $this->actingAs($user)->get(route('maintenance-intelligence.problem-predictor.ml'))->assertForbidden();
    $this->actingAs($user)->get(route('maintenance-intelligence.problem-predictor.model'))->assertForbidden();
    $this->actingAs($user)->get(route('maintenance-intelligence.problem-predictor.model.download'))->assertForbidden();
})->with(['pic', 'koordinator', 'supervisor']);

it('explains the empty states before any training', function () {
    $this->actingAs(mlAdmin())->get(route('maintenance-intelligence.problem-predictor.ml'))
        ->assertOk()->assertSee('No model has been trained yet');
    $this->actingAs(mlAdmin())->get(route('maintenance-intelligence.problem-predictor.model'))
        ->assertOk()->assertSee('No training has reported yet');
});

it('links the three tabs and both versions', function () {
    $admin = mlAdmin();

    foreach ([route('maintenance-intelligence.problem-predictor'), route('maintenance-intelligence.problem-predictor.ml')] as $url) {
        $this->actingAs($admin)->get($url)->assertOk()
            ->assertSee(route('maintenance-intelligence.problem-predictor.dataset'), false)
            ->assertSee(route('maintenance-intelligence.problem-predictor.model'), false)
            ->assertSee(route('maintenance-intelligence.problem-predictor'), false)
            ->assertSee(route('maintenance-intelligence.problem-predictor.ml'), false);
    }
});

it('shows the machine learning list with its estimate, basis and oil follow-ups', function () {
    $machine = mlMachine();
    PMSchedule::create(['machine_id' => $machine->id, 'machine_number' => 'ML-1', 'machine_type' => 'NDE SW', 'area' => 'WWD',
        'plan_date' => '2026-12-20', 'plan_month' => 'December', 'plan_year' => 2026, 'status' => 'OPEN']);
    mlStore(mlPayload($machine));

    $this->actingAs(mlAdmin())->get(route('maintenance-intelligence.problem-predictor.ml'))
        ->assertOk()
        ->assertSee('Passed the release check')
        ->assertSee('ML-1')
        ->assertSee('Open PM planned 20-12-2026')
        ->assertSee('Belt Take Up: Aus')
        ->assertSee('71%')
        ->assertSee('Recorded on 8 of 12 PMs of this type')
        ->assertSee('Bocor Oli, Kapstan 3')
        ->assertSeeInOrder(['How it did on PMs it had not seen', 'Machines, nearest open PM first']);

    $this->actingAs(mlAdmin())->get(route('maintenance-intelligence.problem-predictor.ml', ['machine' => 'nope']))->assertSee('No machine matches these filters');
});

it('shows the list as a draft when the release check is not passed', function () {
    $payload = mlPayload(mlMachine());
    $payload['gate']['released'] = false;
    $payload['gate']['checks'][1]['passed'] = false;
    mlStore($payload);

    $this->actingAs(mlAdmin())->get(route('maintenance-intelligence.problem-predictor.ml'))
        ->assertOk()
        ->assertSee('Not yet proven: treat this list as a draft')
        ->assertSee('passed 1 of 2 release checks')
        ->assertSee('Belt Take Up: Aus')
        ->assertDontSee('Passed the release check');
});

it('keeps the last trained list when the newest training could not run', function () {
    mlStore(mlPayload(mlMachine()));
    mlStore(['status' => 'INSUFFICIENT_DATA', 'algorithm_version' => 'ml-1.0', 'dataset_generated_on' => '2026-12-16', 'finished_pm_count' => 3,
        'reason' => 'The training PMs span too few days.', 'readiness' => []]);

    $this->actingAs(mlAdmin())->get(route('maintenance-intelligence.problem-predictor.ml'))
        ->assertOk()->assertSee('The newest training could not run')->assertSee('Belt Take Up: Aus');

    AiMlRun::query()->where('status', 'TRAINED')->delete();

    $this->actingAs(mlAdmin())->get(route('maintenance-intelligence.problem-predictor.ml'))
        ->assertSee('The last training could not run')->assertSee('The training PMs span too few days.');
});

it('shows readiness, release checks, the algorithm comparison and history on the Model tab', function () {
    mlStore(mlPayload(mlMachine()));

    $this->actingAs(mlAdmin())->get(route('maintenance-intelligence.problem-predictor.model'))
        ->assertOk()
        ->assertSee('Data readiness')
        ->assertSee('NDE SW')
        ->assertSee('12 of 10 PMs')
        ->assertSee('Ready: tested and predicted')
        ->assertSee('Enough tested PMs')
        ->assertSee('Finds more of the recorded problems than plain frequency')
        ->assertSee('All checks passed.')
        ->assertSee('Logistic Regression')
        ->assertSee('type_hits')
        ->assertSee('Training history');
});

it('lists the training rows and filters them', function () {
    mlStore(mlPayload(mlMachine()));
    $url = route('maintenance-intelligence.problem-predictor.model', ['view' => 'training']);

    $this->actingAs(mlAdmin())->get($url)->assertOk()
        ->assertSee('The model has seen these answers')
        ->assertSee('Belt Take Up')->assertSee('Capstan 3')->assertSee('80.0%');

    $this->actingAs(mlAdmin())->get($url.'&show=recorded')->assertSee('Belt Take Up')->assertDontSee('Capstan 3');
    $this->actingAs(mlAdmin())->get($url.'&machine_type=OTHER')->assertSee('No row matches these filters');
});

it('lists every tested PM with the model top 5 against what was recorded', function () {
    mlStore(mlPayload(mlMachine()));

    $this->actingAs(mlAdmin())->get(route('maintenance-intelligence.problem-predictor.model', ['view' => 'testing']))
        ->assertOk()
        ->assertSee('never used to train the model')
        ->assertSee('Every tested PM')
        ->assertSee('Belt Take Up')->assertSee('Capstan 3')
        ->assertSee('2 of 2')
        ->assertSee('Recorded');
});

it('falls back to the overview for training and testing when nothing is trained', function () {
    mlStore(['status' => 'INSUFFICIENT_DATA', 'algorithm_version' => 'ml-1.0', 'dataset_generated_on' => '2026-12-09', 'finished_pm_count' => 3,
        'reason' => 'No machine type has 10 finished PMs yet.', 'readiness' => [['type' => 'NDE SW', 'pm_count' => 3, 'required' => 10, 'eligible' => false, 'machines' => 62]]]);

    foreach (['training', 'testing'] as $view) {
        $this->actingAs(mlAdmin())->get(route('maintenance-intelligence.problem-predictor.model', ['view' => $view]))
            ->assertOk()->assertSee('This training could not run')->assertSee('Collecting data')->assertSee('3 of 10 PMs');
    }
});

it('downloads every row as CSV, or one split', function () {
    mlStore(mlPayload(mlMachine()));
    $admin = mlAdmin();
    $all = $this->actingAs($admin)->get(route('maintenance-intelligence.problem-predictor.model.download'))->streamedContent();
    $test = $this->actingAs($admin)->get(route('maintenance-intelligence.problem-predictor.model.download', ['split' => 'test']))->streamedContent();

    expect($all)->toStartWith("\xEF\xBB\xBFsplit,pm_date,machine_number")
        ->and(array_filter(explode("\n", $all)))->toHaveCount(5)
        ->and(array_filter(explode("\n", $test)))->toHaveCount(3)
        ->and($test)->not->toContain('TRAIN');
});
