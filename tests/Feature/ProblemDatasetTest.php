<?php

use App\Models\GearboxRecord;
use App\Models\Greasing;
use App\Models\Group;
use App\Models\Machine;
use App\Models\MachineChecklist;
use App\Models\MachineProblem;
use App\Models\MachineProblemFinding;
use App\Models\OilAudit;
use App\Models\PMChecklist;
use App\Models\PMMeasurement;
use App\Models\PMProblem;
use App\Models\PMSchedule;
use App\Models\PredictiveData;
use App\Models\PredictiveWorkOrder;
use App\Models\User;
use App\Services\ProblemPredictor\DatasetTable;
use Illuminate\Support\Facades\DB;

function dsMachine(string $number = 'D-1', string $type = 'NDE SW', string $area = 'WWD', ?int $groupId = null): Machine
{
    return Machine::create(['machine_number' => $number, 'area' => $area, 'machine_type' => $type, 'group_id' => $groupId]);
}

function dsPm(Machine $machine, string $date, string $status = 'FINISHED_ON_TIME', array $extra = []): PMSchedule
{
    $done = in_array($status, PMSchedule::DONE_STATUSES, true);

    return PMSchedule::create([
        'machine_id' => $machine->id, 'machine_number' => $machine->machine_number,
        'machine_type' => $machine->machine_type, 'area' => $machine->area,
        'plan_date' => $date, 'plan_month' => 'October', 'plan_year' => 2026,
        'actual_date' => $done ? $date : null, 'status' => $status,
    ] + $extra);
}

function dsRow(string $number): array
{
    return collect(app(DatasetTable::class)->rows())->firstWhere('machine_number', $number);
}

function dsAudit(Machine $machine, string $date, string $condition = 'OKE'): OilAudit
{
    return OilAudit::create([
        'machine_id' => $machine->id, 'machine_number' => $machine->machine_number, 'machine_type' => $machine->machine_type,
        'area' => $machine->area, 'condition' => $condition, 'audited_by_name' => 'x',
        'audited_at' => "{$date} 08:00:00", 'audit_date' => $date,
    ]);
}

it('is for admins only', function (string $state) {
    $user = User::factory()->{$state}()->create();

    $this->actingAs($user)->get(route('maintenance-intelligence.problem-predictor.dataset'))->assertForbidden();
    $this->actingAs($user)->get(route('maintenance-intelligence.problem-predictor.dataset.download'))->assertForbidden();
})->with(['pic', 'koordinator', 'supervisor']);

it('explains the empty state and links both tabs', function () {
    $this->actingAs(User::factory()->admin()->create())
        ->get(route('maintenance-intelligence.problem-predictor.dataset'))
        ->assertOk()
        ->assertSee('No finished PM yet')
        ->assertSee(route('maintenance-intelligence.problem-predictor'), false);

    $this->actingAs(User::factory()->admin()->create())
        ->get(route('maintenance-intelligence.problem-predictor'))
        ->assertSee(route('maintenance-intelligence.problem-predictor.dataset'), false);
});

it('has one row per finished PM, machine number first and the result last', function () {
    dsPm(dsMachine('A-1'), '2026-10-05');
    dsPm(dsMachine('A-2'), '2026-10-06', 'IN_PROGRESS');
    dsPm(dsMachine('A-3'), '2026-10-07', 'OPEN');

    $columns = DatasetTable::columns();

    expect(array_column(app(DatasetTable::class)->rows(), 'machine_number'))->toBe(['A-1'])
        ->and($columns[0]['key'])->toBe('machine_number')
        ->and(end($columns)['key'])->toBe('problem_count')
        ->and(collect($columns)->pluck('key')->duplicates()->all())->toBe([]);
});

it('leaves out names, order numbers and remarks', function () {
    dsPm(dsMachine('S-1'), '2026-10-05', 'FINISHED', ['pic' => 'SECRETPIC', 'remarks' => 'SECRETREMARK', 'order_number' => 'ORDSECRET', 'wo_zsbp' => 'WOSECRET']);
    $admin = User::factory()->admin()->create();

    $page = $this->actingAs($admin)->get(route('maintenance-intelligence.problem-predictor.dataset'))->assertOk();
    $csv = $this->actingAs($admin)->get(route('maintenance-intelligence.problem-predictor.dataset.download'))->streamedContent();

    foreach (['SECRETPIC', 'SECRETREMARK', 'ORDSECRET', 'WOSECRET'] as $secret) {
        $page->assertDontSee($secret);
        expect($csv)->not->toContain($secret);
    }
});

it('puts the problems the PM recorded in the result columns', function () {
    $pm = dsPm(dsMachine('R-1'), '2026-10-05');
    $problem = MachineProblem::create(['machine_type' => 'NDE SW', 'category' => 'Belt', 'problem' => 'Belt Take Up']);
    $other = MachineProblem::create(['machine_type' => 'NDE SW', 'category' => 'Capstan', 'problem' => 'Capstan 3']);
    $aus = MachineProblemFinding::create(['category' => 'Belt', 'finding' => 'Aus']);
    $bocor = MachineProblemFinding::create(['category' => 'Capstan', 'finding' => 'Bocor']);
    PMProblem::create(['pm_schedule_id' => $pm->id, 'machine_problem_id' => $problem->id, 'machine_problem_finding_id' => $aus->id]);
    PMProblem::create(['pm_schedule_id' => $pm->id, 'machine_problem_id' => $other->id, 'machine_problem_finding_id' => $bocor->id]);

    $row = dsRow('R-1');

    expect($row['pm_result'])->toBe('Belt Take Up: Aus; Capstan 3: Bocor')->and($row['problem_count'])->toBe(2);
});

it('reads measurements as numbers and keeps unreadable ones as typed', function () {
    $pm = dsPm(dsMachine('M-1'), '2026-10-05');
    foreach ([['Belt Take Up', '52'], ['Capstan 1', '0,20/0,25'], ['Capstan 2', '0.15 / 0. 10'], ['Capstan 3', '0,25/030'], ['Spool Holder', 'Ganti baru']] as [$item, $value]) {
        PMMeasurement::create(['pm_schedule_id' => $pm->id, 'measurement_item' => $item, 'measurement_value' => $value]);
    }

    $row = dsRow('M-1');

    expect($row['belt_take_up_hz'])->toBe(52.0)
        ->and([$row['capstan_1_radial'], $row['capstan_1_axial']])->toBe([0.2, 0.25])
        ->and([$row['capstan_2_radial'], $row['capstan_2_axial']])->toBe([0.15, 0.1])
        ->and(collect(DatasetTable::columns())->pluck('label')->all())->toContain('Capstan 1 radial (mm)', 'Capstan 4 axial (mm)', 'Spool holder oblak (mm)', 'Spool holder oleng (mm)')
        ->and($row['capstan_3_radial'])->toBe('0,25/030')->and($row['capstan_3_axial'])->toBeNull()
        ->and($row['spool_holder_oblak'])->toBe('Ganti baru');
});

it('counts the checklist and spareparts', function () {
    $pm = dsPm(dsMachine('C-1'), '2026-10-05');
    foreach ([['A', 'YES', 'NO', 'NO', 'NO', null], ['B', 'YES', 'YES', 'NO', 'YES', 'worn'], ['C', 'NO', 'NO', 'YES', 'NO', '']] as $n => [$item, $check, $clean, $lube, $replace, $remarks]) {
        $template = MachineChecklist::create(['machine_type' => 'NDE SW', 'section' => 'S', 'checklist_item' => $item, 'maintenance_type' => 'check']);
        PMChecklist::create(['pm_schedule_id' => $pm->id, 'machine_checklist_id' => $template->id, 'check' => $check, 'clean' => $clean, 'lubrication' => $lube, 'replace' => $replace, 'remarks' => $remarks]);
    }

    $row = dsRow('C-1');

    expect([$row['items_total'], $row['check_yes'], $row['clean_yes'], $row['lubrication_yes'], $row['replace_yes'], $row['items_with_remarks']])->toBe([3, 2, 1, 1, 1, 1]);
});

it('uses only oil data from before the first working day', function () {
    $machine = dsMachine('O-1');
    dsAudit($machine, '2026-09-20', 'KRITIS');
    dsAudit($machine, '2026-10-02', 'PANTAU');
    dsAudit($machine, '2026-10-10', 'OKE');
    dsAudit($machine, '2026-10-11', 'KRITIS');
    dsPm($machine, '2026-10-10');
    dsPm(dsMachine('O-2'), '2026-10-10');

    $row = dsRow('O-1');

    expect($row['oil_audits_30d'])->toBe(2)
        ->and($row['oil_audits_60d'])->toBe(2)
        ->and($row['oil_last_audit_date'])->toBe('2026-10-02')
        ->and($row['oil_last_condition'])->toBe('Pantau')
        ->and($row['oil_worst_condition_60d'])->toBe('Kritis')
        ->and($row['oil_abnormal_60d'])->toBe(2);

    $none = dsRow('O-2');
    expect($none['oil_audits_60d'])->toBeNull()->and($none['oil_last_condition'])->toBeNull();
});

it('lists follow-ups since the previous PM and ignores older ones', function () {
    $machine = dsMachine('F-1');
    dsPm($machine, '2026-09-01');
    dsPm($machine, '2026-11-01');
    foreach ([['2026-08-15', 'Kapstan 1'], ['2026-10-05', 'Kapstan 3'], ['2026-11-01', 'Kapstan 4']] as [$day, $where]) {
        $audit = dsAudit($machine, $day, 'KRITIS');
        $audit->followUp()->create(['full_check' => true, 'pic_name' => 'x', 'actioned_at' => "{$day} 10:00:00"])
            ->problems()->create(['problem' => 'Bocor Oli'])->findings()->create(['finding' => $where]);
    }

    $second = collect(app(DatasetTable::class)->rows())->firstWhere('start_date', '2026-11-01');

    expect($second['oil_followups_since_prev_pm'])->toBe(1)->and($second['oil_followup_findings'])->toBe('Bocor Oli: Kapstan 3');
});

it('reads predictive data, work orders, greasing and gearbox records dated before the PM', function () {
    $group = Group::create(['name' => 'G1']);
    $machine = dsMachine('P-1', 'NDE SW', 'WWD', $group->id);
    dsPm($machine, '2026-11-10');

    foreach ([['2026-10-20', 'fault', 'VIBRATION'], ['2026-09-01', 'normal', 'VIBRATION'], ['2026-11-10', 'fault', 'VIBRATION'], ['2026-10-25', 'warning', 'AIR_LEAKED']] as $n => [$day, $grade, $category]) {
        PredictiveData::create(['machine_id' => $machine->id, 'machine_number' => 'P-1', 'area' => 'WWD', 'date_measure' => $day, 'category' => $category, 'grade' => $grade, 'order_number' => "PD-{$n}"]);
    }
    foreach ([['2026-10-01', null], ['2026-11-12', null]] as $n => [$day, $closed]) {
        PredictiveWorkOrder::create(['category' => 'VIBRATION', 'order_number' => "WO-{$n}", 'machine_id' => $machine->id, 'machine_number' => 'P-1', 'area' => 'WWD',
            'wo_date' => $day, 'problem_description' => 'x', 'due_date' => '2026-12-31', 'status' => 'OPEN', 'closed_at' => $closed]);
    }
    Greasing::create(['group_id' => $group->id, 'cycle' => '4W', 'plan_date' => '2026-11-01', 'due_date' => '2026-11-15', 'action_date' => '2026-11-03', 'status' => 'FINISH']);
    Greasing::create(['group_id' => $group->id, 'cycle' => '4W', 'plan_date' => '2026-11-10', 'due_date' => '2026-11-24', 'action_date' => '2026-11-10', 'status' => 'FINISH']);
    GearboxRecord::create(['order_number' => 'GB-1', 'machine_id' => $machine->id, 'machine_number' => 'P-1', 'action_date' => '2026-10-30', 'breakdown_type' => 'Finding', 'pic' => 'x', 'problem' => "Innershaft 1: Oblak\nMainshaft: Bocor"]);

    $row = dsRow('P-1');

    expect($row['vibration_records_90d'])->toBe(2)
        ->and($row['vibration_fault_count_90d'])->toBe(1)
        ->and($row['vibration_last_grade'])->toBe('fault')
        ->and($row['vibration_last_measure_date'])->toBe('2026-10-20')
        ->and($row['air_records_90d'])->toBe(1)
        ->and($row['wo_total_before'])->toBe(1)
        ->and($row['wo_open_at_start'])->toBe(1)
        ->and($row['greasing_last_date'])->toBe('2026-11-03')
        ->and($row['gearbox_records_before'])->toBe(1)
        ->and($row['gearbox_last_problem'])->toBe('Innershaft 1: Oblak; Mainshaft: Bocor')
        ->and($row['group'])->toBe('G1');
});

it('filters rows, hides column groups and keeps the CSV complete', function () {
    dsPm(dsMachine('X-1', 'NDE SW', 'WWD'), '2026-10-05');
    dsPm(dsMachine('X-2', 'SHUIXING', 'WWD'), '2026-11-05');
    dsPm(dsMachine('X-3', 'NDE SW', 'BUL'), '2026-12-05');
    $admin = User::factory()->admin()->create();
    $url = route('maintenance-intelligence.problem-predictor.dataset');

    $this->actingAs($admin)->get($url.'?machine_type=SHUIXING')->assertSee('X-2')->assertDontSee('X-1');
    $this->actingAs($admin)->get($url.'?area=BUL')->assertSee('X-3')->assertDontSee('X-2');
    $this->actingAs($admin)->get($url.'?from=2026-11-01&to=2026-11-30')->assertSee('X-2')->assertDontSee('X-3');
    $this->actingAs($admin)->get($url.'?machine=zzz')->assertSee('No row matches these filters');
    $this->actingAs($admin)->get($url.'?groups_set=1&show[]=fill_pm')->assertSee('Plan date')->assertDontSee('Audits, 30 days')->assertSee('PM result');

    $csv = $this->actingAs($admin)->get(route('maintenance-intelligence.problem-predictor.dataset.download', ['machine_type' => 'SHUIXING', 'groups_set' => 1]))->streamedContent();
    $lines = array_values(array_filter(explode("\n", $csv)));

    expect($csv)->toStartWith("\xEF\xBB\xBF".'machine_number,machine_type,area')
        ->and($lines)->toHaveCount(2)
        ->and($lines[0])->toContain('audits_30d')->toContain('pm_result')
        ->and($lines[1])->toStartWith('X-2,SHUIXING,WWD');
});

it('does not run more queries for more rows', function () {
    $count = function () {
        DB::flushQueryLog();
        DB::enableQueryLog();
        app(DatasetTable::class)->rows();

        return count(DB::getQueryLog());
    };

    foreach (range(1, 3) as $i) {
        dsPm(dsMachine("Q-{$i}"), '2026-10-0'.$i);
    }
    $few = $count();

    foreach (range(4, 15) as $i) {
        dsPm(dsMachine("Q-{$i}"), '2026-10-'.str_pad((string) $i, 2, '0', STR_PAD_LEFT));
    }

    expect($count())->toBe($few);
});

it('reports how many rows have data per group', function () {
    $machine = dsMachine('K-1');
    dsPm($machine, '2026-10-10');
    dsPm(dsMachine('K-2'), '2026-10-10');
    dsAudit($machine, '2026-10-01');

    $completeness = DatasetTable::completeness(app(DatasetTable::class)->rows());

    expect($completeness['oil'])->toBe(['rows_with_data' => 1, 'total' => 2])
        ->and($completeness['pred_vibration'])->toBe(['rows_with_data' => 0, 'total' => 2])
        ->and($completeness['machine'])->toBe(['rows_with_data' => 2, 'total' => 2]);
});

it('names the groups that have no records yet and keeps the machine number header', function () {
    $machine = dsMachine('N-1');
    dsPm($machine, '2026-10-10');
    dsAudit($machine, '2026-10-01');

    $html = $this->actingAs(User::factory()->admin()->create())
        ->get(route('maintenance-intelligence.problem-predictor.dataset'))
        ->assertOk()
        ->assertSee('Machine number')
        ->getContent();

    preg_match('/No records yet:[^<]*/', $html, $sentence);

    expect($sentence[0])->toContain('Predictive: Vibration, Predictive: Air Leaked, Predictive work orders')
        ->not->toContain('Oil audit')
        ->not->toContain('Fill PM');
});
