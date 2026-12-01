<?php

use App\Models\Machine;
use App\Models\MachineProblem;
use App\Models\MachineProblemFinding;
use App\Models\OilAudit;
use App\Models\PMProblem;
use App\Models\PMSchedule;
use App\Services\ProblemPredictor\PredictorData;

function predictorMachine(): Machine
{
    return Machine::create(['machine_number' => 'M-1', 'area' => 'WWD', 'machine_type' => 'NDE SW']);
}

function predictorSchedule(Machine $machine, string $status, string $date): PMSchedule
{
    return PMSchedule::create([
        'machine_id' => $machine->id, 'machine_number' => $machine->machine_number,
        'machine_type' => $machine->machine_type, 'area' => $machine->area,
        'plan_date' => $date, 'plan_month' => 'October', 'plan_year' => 2026,
        'actual_date' => $date, 'status' => $status,
    ]);
}

function predictorFollowUp(Machine $machine, string $date, string $location): void
{
    $audit = OilAudit::create([
        'machine_id' => $machine->id, 'machine_number' => $machine->machine_number,
        'machine_type' => $machine->machine_type, 'area' => $machine->area,
        'condition' => 'KRITIS', 'audited_by_name' => 'PIC', 'audited_at' => "{$date} 08:00:00", 'audit_date' => $date,
    ]);

    $followUp = $audit->followUp()->create(['full_check' => true, 'pic_name' => 'PIC', 'actioned_at' => "{$date} 09:00:00"]);
    $followUp->problems()->create(['problem' => 'Bocor Oli'])->findings()->create(['finding' => $location]);
}

it('loads only finished PMs and dates them by their work sessions', function () {
    $machine = predictorMachine();
    $problem = MachineProblem::create(['machine_type' => 'NDE SW', 'category' => 'Capstan', 'problem' => 'Capstan  3']);
    $finding = MachineProblemFinding::create(['category' => 'Capstan', 'finding' => 'Bocor']);

    $finished = predictorSchedule($machine, 'FINISHED_ON_TIME', '2026-10-05');
    $finished->workSessions()->create(['actual_date' => '2026-10-05', 'start_time' => '08:00']);
    $finished->workSessions()->create(['actual_date' => '2026-10-07', 'start_time' => '08:00']);
    PMProblem::create(['pm_schedule_id' => $finished->id, 'machine_problem_id' => $problem->id, 'machine_problem_finding_id' => $finding->id]);
    predictorSchedule($machine, 'IN_PROGRESS', '2026-10-20');

    $history = app(PredictorData::class)->history();

    expect($history)->toHaveCount(1)
        ->and($history[0]['start'])->toBe('2026-10-05')
        ->and($history[0]['date'])->toBe('2026-10-07')
        ->and($history[0]['problems'])->toBe([['key' => 'capstan 3', 'finding_id' => $finding->id]]);
});

it('uses oil follow-ups only from before the cutoff and after the previous PM', function () {
    $machine = predictorMachine();
    predictorFollowUp($machine, '2026-10-01', 'Kapstan 1'); // before the previous PM
    predictorFollowUp($machine, '2026-10-15', 'Kapstan 2'); // in the window
    predictorFollowUp($machine, '2026-11-01', 'Kapstan 3'); // on the cutoff day

    $evidence = app(PredictorData::class)->oilEvidence([
        'x' => ['machine_id' => $machine->id, 'cutoff' => '2026-11-01', 'after' => '2026-10-10'],
    ]);

    expect(array_column($evidence['x'], 'key'))->toBe(['capstan 2']);
});
