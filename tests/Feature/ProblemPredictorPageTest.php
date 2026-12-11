<?php

use App\Models\AiProblemPrediction;
use App\Models\AiProblemRun;
use App\Models\Machine;
use App\Models\MachineProblem;
use App\Models\MachineProblemFinding;
use App\Models\PMProblem;
use App\Models\PMSchedule;
use App\Models\User;
use App\Services\ProblemPredictor\PredictorRunner;
use App\Services\ProblemPredictor\SnapshotAccuracy;
use Carbon\Carbon;

afterEach(fn () => Carbon::setTestNow());

function ppMachine(string $number, string $type = 'NDE SW'): Machine
{
    return Machine::create(['machine_number' => $number, 'area' => 'WWD', 'machine_type' => $type]);
}

function ppSchedule(Machine $machine, string $date, string $status = 'FINISHED_ON_TIME', ?string $startTime = '08:00'): PMSchedule
{
    $done = in_array($status, PMSchedule::DONE_STATUSES, true);

    return PMSchedule::create([
        'machine_id' => $machine->id, 'machine_number' => $machine->machine_number,
        'machine_type' => $machine->machine_type, 'area' => $machine->area,
        'plan_date' => $date, 'plan_month' => 'October', 'plan_year' => 2026,
        'actual_date' => $done ? $date : null, 'start_time' => $done ? $startTime : null, 'status' => $status,
    ]);
}

/** Twelve finished PMs that all found the same belt problem. */
function ppHistory(): array
{
    $problem = MachineProblem::create(['machine_type' => 'NDE SW', 'category' => 'Belt', 'problem' => 'Belt Take Up']);
    $finding = MachineProblemFinding::create(['category' => 'Belt', 'finding' => 'Aus']);

    foreach (range(1, 12) as $i) {
        $pm = ppSchedule(ppMachine("H-{$i}"), '2026-10-0'.(($i % 5) + 1));
        PMProblem::create(['pm_schedule_id' => $pm->id, 'machine_problem_id' => $problem->id, 'machine_problem_finding_id' => $finding->id]);
    }

    return [$problem, $finding];
}

it('is for admins only', function (string $state) {
    $user = User::factory()->{$state}()->create();

    $this->actingAs($user)->get(route('maintenance-intelligence.problem-predictor'))->assertForbidden();
    $this->actingAs($user)->post(route('maintenance-intelligence.problem-predictor.run'))->assertForbidden();
    expect(AiProblemRun::count())->toBe(0);
})->with(['pic', 'koordinator', 'supervisor']);

it('explains the empty state before the first run', function () {
    $this->actingAs(User::factory()->admin()->create())
        ->get(route('maintenance-intelligence.problem-predictor'))
        ->assertOk()
        ->assertSee('No prediction yet');
});

it('saves a snapshot and shows it with its basis, nearest open PM first', function () {
    ppHistory();
    ppMachine('Z-LATER');
    ppSchedule(ppMachine('A-NOPLAN'), '2026-09-01', 'OPEN')->delete();
    ppSchedule(ppMachine('Y-NEXT'), '2026-12-05', 'OPEN');
    ppMachine('GRIP-1', 'GRIPER WWD');
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->post(route('maintenance-intelligence.problem-predictor.run'))
        ->assertRedirect(route('maintenance-intelligence.problem-predictor'))
        ->assertSessionHas('success');

    $run = AiProblemRun::sole();
    expect($run->status)->toBe(AiProblemRun::COMPLETED)
        ->and($run->history_pm_count)->toBe(12)
        ->and($run->summary['insufficient'])->toBe(1)
        ->and(AiProblemPrediction::where('run_id', $run->id)->first()->engine_rank)->toBe(1);

    $this->actingAs($admin)->get(route('maintenance-intelligence.problem-predictor'))
        ->assertOk()
        ->assertSeeInOrder(['Accuracy', 'Machines, nearest open PM first', 'Y-NEXT', 'A-NOPLAN'])
        ->assertSee('Belt Take Up: Aus')
        ->assertSee('Recorded on 12 of 12 PMs of this type')
        ->assertDontSee('GRIP-1');

    $this->actingAs($admin)->get(route('maintenance-intelligence.problem-predictor', ['show' => 'insufficient']))
        ->assertSee('GRIP-1')
        ->assertSee('Not enough data');
});

it('shows evidence from an oil follow-up without moving it into the main list', function () {
    ppHistory();
    MachineProblem::create(['machine_type' => 'NDE SW', 'category' => 'Capstan', 'problem' => 'Capstan 3']);
    $machine = ppMachine('E-1');
    $audit = $machine->oilAudits()->create([
        'machine_number' => 'E-1', 'machine_type' => 'NDE SW', 'area' => 'WWD', 'condition' => 'KRITIS',
        'audited_by_name' => 'PIC', 'audited_at' => now()->subDays(3), 'audit_date' => now()->subDays(3)->toDateString(),
    ]);
    $audit->followUp()->create(['full_check' => true, 'pic_name' => 'PIC', 'actioned_at' => now()->subDays(2)])
        ->problems()->create(['problem' => 'Bocor Oli'])->findings()->create(['finding' => 'Kapstan 3']);
    $admin = User::factory()->admin()->create();

    app(PredictorRunner::class)->run($admin);

    $this->actingAs($admin)->get(route('maintenance-intelligence.problem-predictor', ['show' => 'evidence']))
        ->assertOk()
        ->assertSee('This machine has oil evidence')
        ->assertSee('Bocor Oli, Kapstan 3');
});

it('judges a PM only with a run saved before its work started', function () {
    [$problem, $finding] = ppHistory();
    $target = ppMachine('T-1');
    $early = ppMachine('T-2');
    $admin = User::factory()->admin()->create();

    Carbon::setTestNow('2026-11-01 07:00:00');
    app(PredictorRunner::class)->run($admin);

    foreach ([[$target, '2026-11-02', '08:00'], [$early, '2026-11-01', '06:00']] as [$machine, $date, $time]) {
        $pm = ppSchedule($machine, $date, startTime: $time);
        PMProblem::create(['pm_schedule_id' => $pm->id, 'machine_problem_id' => $problem->id, 'machine_problem_finding_id' => $finding->id]);
    }

    $report = app(SnapshotAccuracy::class)->report();

    // T-2 started an hour before the run was saved, so it has no snapshot.
    expect($report['pms'])->toBe(1)
        ->and($report['all']['engine']['problem_hits'])->toBe(1)
        ->and($report['all']['engine']['pair_hits'])->toBe(1);
});

it('says so when the only run failed', function () {
    AiProblemRun::create(['status' => AiProblemRun::FAILED, 'algorithm_version' => 'x', 'parameters' => [], 'error' => 'secret detail']);

    $this->actingAs(User::factory()->admin()->create())
        ->get(route('maintenance-intelligence.problem-predictor'))
        ->assertOk()
        ->assertSee('The last run failed')
        ->assertDontSee('secret detail');
});
