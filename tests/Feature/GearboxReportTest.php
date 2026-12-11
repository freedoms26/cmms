<?php

use App\Models\GearboxPmRemark;
use App\Models\GearboxRecord;
use App\Models\Machine;
use App\Models\MachineProblem;
use App\Models\MachineProblemFinding;
use App\Models\OilAudit;
use App\Models\OilAuditFollowUp;
use App\Models\PMProblem;
use App\Models\PMSchedule;
use App\Models\User;
use App\Services\GearboxAnalysis;
use App\Services\GearboxReportQuery;
use App\Services\OilAuditFollowUpService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

function gbrUser(string $role, array $overrides = []): User
{
    return User::factory()->create([...roleAttributes($role), ...$overrides]);
}

function gbrMachine(array $overrides = []): Machine
{
    return Machine::create(array_merge([
        'machine_number' => 'GBR-'.uniqid(),
        'area' => 'WWD',
        'machine_type' => 'NDE SW',
        'status' => 'ACTIVE',
    ], $overrides));
}

function gbrPm(array $overrides = [], ?Machine $machine = null): PMSchedule
{
    $machine ??= gbrMachine();

    return PMSchedule::create(array_merge([
        'machine_id' => $machine->id,
        'machine_number' => $machine->machine_number,
        'machine_type' => $machine->machine_type,
        'area' => $machine->area,
        'order_number' => 'ORD-'.uniqid(),
        'plan_date' => '2026-09-01',
        'plan_month' => 'SEPTEMBER',
        'plan_year' => 2026,
        'due_date' => '2026-09-15',
        'actual_date' => '2026-10-06',
        'pic' => 'BUDI SANTOSO',
        'status' => 'FINISHED_ON_TIME',
        'gearbox_problem' => 'YES',
    ], $overrides));
}

function gbrPmProblem(PMSchedule $pm, string $problem, ?string $finding = null): void
{
    PMProblem::create([
        'pm_schedule_id' => $pm->id,
        'machine_problem_id' => MachineProblem::create([
            'machine_type' => $pm->machine_type,
            'category' => 'GBR',
            'problem' => $problem,
        ])->id,
        'machine_problem_finding_id' => $finding
            ? MachineProblemFinding::create(['category' => 'GBR', 'finding' => $finding])->id
            : null,
        'severity' => 'Medium',
    ]);
}

function gbrPayload(Machine $machine, array $overrides = []): array
{
    return array_merge([
        'machine_number' => $machine->machine_number,
        'order_number' => null,
        'action_date' => now()->subDay()->toDateString(),
        'breakdown_type' => 'Finding',
        'pic' => null,
        'problems' => [['problem' => 'Mainshaft', 'finding' => 'Oblak']],
        // The saved text, for tests that create a GearboxRecord directly.
        'problem' => 'Mainshaft: Oblak',
        'remarks' => 'Replaced seal',
    ], $overrides);
}

function gbrFindings(): void
{
    foreach (['Innershaft' => ['Oblak', 'Retak'], 'Mainshaft WWD' => ['Oblak', 'Bocor']] as $category => $findings) {
        foreach ($findings as $finding) {
            MachineProblemFinding::firstOrCreate(['category' => $category, 'finding' => $finding]);
        }
    }
}

function gbrRows(array $filters = [])
{
    return app(GearboxReportQuery::class)->rows($filters)->get();
}

test('only flagged wwd pm schedules with a date are listed', function () {
    $flagged = gbrPm();
    gbrPm(['gearbox_problem' => 'NO', 'remarks' => 'gearbox level wind']);
    gbrPm(['actual_date' => null, 'status' => 'OPEN']);
    gbrPm([], gbrMachine(['area' => 'BUL']));

    expect(gbrRows()->pluck('id')->all())->toBe([$flagged->id]);
});

test('a running multi day pm uses its latest work session date', function () {
    $pm = gbrPm(['actual_date' => null, 'status' => 'IN_PROGRESS']);
    $pm->workSessions()->create(['actual_date' => '2026-10-08', 'start_time' => '08:00']);
    $pm->workSessions()->create(['actual_date' => '2026-11-02', 'start_time' => '08:00']);

    expect(substr(gbrRows()->sole()->action_date, 0, 10))->toBe('2026-11-02');
    expect(gbrRows(['months' => [11], 'year' => 2026]))->toHaveCount(1);
    expect(gbrRows(['months' => [10]]))->toHaveCount(0);
});

test('the problem column shows only gearbox problems with their finding', function () {
    $pm = gbrPm(['remarks' => 'belt and gearbox parts']);
    gbrPmProblem($pm, 'Innershaft 2', 'Oblak');
    gbrPmProblem($pm, 'Timing Belt', 'Putus');
    gbrPmProblem($pm, 'Mainshaft');

    $this->actingAs(gbrUser('ADMIN'))->get(route('reports.gearbox'))
        ->assertOk()
        ->assertViewHas('records', fn ($records) => $records->first()->problem === "Innershaft 2: Oblak\nMainshaft")
        ->assertSee($pm->order_number)
        ->assertSee('October 2026')
        ->assertSee('Budi Santoso')
        ->assertDontSee('Timing Belt');

    // Search must not match a problem the row does not display.
    expect(gbrRows(['search' => 'Timing']))->toHaveCount(0);
    expect(gbrRows(['search' => 'oblak']))->toHaveCount(1);
});

test('saving fill pm adds and removes the row without any copy step', function () {
    $admin = gbrUser('ADMIN');
    $pm = gbrPm(['gearbox_problem' => 'NO', 'actual_date' => null, 'status' => 'OPEN']);
    $problem = MachineProblem::create(['machine_type' => $pm->machine_type, 'category' => 'GBR', 'problem' => 'Mainshaft']);

    $save = fn (array $problems) => $this->actingAs($admin)->put(route('pm-schedules.update', $pm), [
        'order_number' => $pm->order_number,
        'pic' => 'Tester',
        'actual_date' => '2026-11-20',
        'start_time' => '08:00',
        'end_time' => '10:00',
        'problems' => $problems,
    ])->assertSessionHasNoErrors();

    $save([['problem' => $problem->id, 'finding' => pmTestFindingId(), 'severity' => 'Low']]);
    expect(gbrRows()->pluck('id')->all())->toBe([$pm->id]);

    $save([]);
    expect(gbrRows())->toHaveCount(0);
});

test('manual records merge with pm rows and respect filters', function () {
    gbrPm(['actual_date' => '2026-10-06']);
    $machine = gbrMachine(['machine_type' => 'NDB MOT']);
    GearboxRecord::create(gbrPayload($machine, [
        'machine_type' => 'NDB MOT', 'pic' => 'SITI', 'action_date' => '2026-11-10',
    ]));

    expect(gbrRows()->pluck('source')->sort()->values()->all())->toBe(['MANUAL', 'PM']);
    expect(gbrRows(['months' => [11]])->sole()->source)->toBe('MANUAL');
    expect(gbrRows(['machine_type' => 'NDE SW'])->sole()->source)->toBe('PM');
    expect(gbrRows(['search' => 'replaced seal'])->sole()->source)->toBe('MANUAL');
});

test('pagination keeps pm and manual rows in one date ordered list', function () {
    $machine = gbrMachine();
    foreach (range(1, 21) as $day) {
        GearboxRecord::create(gbrPayload($machine, ['pic' => 'SITI', 'action_date' => sprintf('2026-10-%02d', $day)]));
    }
    gbrPm(['actual_date' => '2026-11-01']);

    $admin = gbrUser('ADMIN');
    $this->actingAs($admin)->get(route('reports.gearbox'))
        ->assertViewHas('records', fn ($r) => $r->total() === 22 && $r->count() === 20 && $r->first()->source === 'PM');
    $this->actingAs($admin)->get(route('reports.gearbox', ['page' => 2]))
        ->assertViewHas('records', fn ($r) => $r->count() === 2);
});

test('empty report explains how rows appear', function () {
    $this->actingAs(gbrUser('ADMIN'))->get(route('reports.gearbox'))->assertOk()->assertSee('No gearbox records yet');
    $this->actingAs(gbrUser('ADMIN'))->get(route('reports.gearbox', ['search' => 'zzz']))->assertSee('No records match these filters');
});

test('users outside wwd cannot open or write the report', function () {
    $user = gbrUser('PIC BUL');

    $this->actingAs($user)->get(route('reports.gearbox'))->assertForbidden();
    $this->actingAs($user)->get(route('gearbox-records.create'))->assertForbidden();
    $this->actingAs($user)->post(route('gearbox-records.store'), gbrPayload(gbrMachine()))->assertForbidden();
});

test('supervisor can view but not add or change records', function () {
    $supervisor = User::factory()->supervisor()->create();
    $record = GearboxRecord::create(gbrPayload(gbrMachine(), ['pic' => 'SITI']));

    $this->actingAs($supervisor)->get(route('reports.gearbox'))
        ->assertOk()
        ->assertDontSee(route('gearbox-records.create'), false)
        ->assertDontSee(route('gearbox-records.edit', $record), false);
    $this->actingAs($supervisor)->get(route('gearbox-records.create'))->assertForbidden();
    $this->actingAs($supervisor)->get(route('gearbox-records.edit', $record))->assertForbidden();
    $this->actingAs($supervisor)->delete(route('gearbox-records.destroy', $record))->assertForbidden();
});

test('a pic adds records under their own name and manages only their own', function () {
    gbrFindings();
    $pic = gbrUser('PIC WWD', ['name' => 'ANDI']);
    $other = gbrUser('PIC WWD', ['name' => 'RUDI']);
    $machine = gbrMachine(['machine_type' => 'NDB ONO']);

    $this->actingAs($pic)->post(route('gearbox-records.store'), gbrPayload($machine, ['pic' => 'RUDI']))
        ->assertRedirect(route('reports.gearbox'));

    $record = GearboxRecord::sole();
    expect($record->pic)->toBe('ANDI')
        ->and($record->machine_type)->toBe('NDB ONO')
        ->and($record->created_by)->toBe($pic->id);

    $this->actingAs($pic)->get(route('gearbox-records.edit', $record))->assertOk();
    $this->actingAs($other)->get(route('reports.gearbox'))
        ->assertSee('Mainshaft: Oblak')
        ->assertDontSee(route('gearbox-records.edit', $record), false);
    $this->actingAs($other)->get(route('gearbox-records.edit', $record))->assertForbidden();
    $this->actingAs($other)->put(route('gearbox-records.update', $record), gbrPayload($machine))->assertForbidden();
    $this->actingAs($other)->delete(route('gearbox-records.destroy', $record))->assertForbidden();

    $this->actingAs($pic)->delete(route('gearbox-records.destroy', $record))->assertRedirect(route('reports.gearbox'));
    expect(GearboxRecord::count())->toBe(0);
});

test('a koordinator can add and edit records for wwd pics only', function () {
    gbrFindings();
    $koordinator = gbrUser('KOORDINATOR WWD');
    gbrUser('PIC WWD', ['name' => 'ANDI']);
    gbrUser('PIC BUL', ['name' => 'BONO']);
    $machine = gbrMachine();

    $this->actingAs($koordinator)->get(route('gearbox-records.create'))->assertOk()->assertSee($machine->machine_number);
    $this->actingAs($koordinator)->post(route('gearbox-records.store'), gbrPayload($machine, ['pic' => 'BONO']))
        ->assertSessionHasErrors('pic');
    $this->actingAs($koordinator)->post(route('gearbox-records.store'), gbrPayload($machine, ['pic' => 'ANDI']))
        ->assertSessionHasNoErrors();

    $record = GearboxRecord::sole();
    $this->actingAs($koordinator)->put(route('gearbox-records.update', $record), gbrPayload($machine, ['pic' => 'ANDI', 'problems' => [['problem' => 'Mainshaft', 'finding' => 'Bocor']]]))
        ->assertSessionHasNoErrors();
    expect($record->fresh()->problem)->toBe('Mainshaft: Bocor');
});

test('manual input rejects non wwd machines future dates and duplicate order numbers', function () {
    gbrFindings();
    $admin = gbrUser('ADMIN');
    gbrUser('PIC WWD', ['name' => 'ANDI']);
    $machine = gbrMachine();
    $post = fn (array $overrides) => $this->actingAs($admin)
        ->post(route('gearbox-records.store'), gbrPayload($machine, ['pic' => 'ANDI', ...$overrides]));

    $post(['machine_number' => gbrMachine(['area' => 'GRIPPER'])->machine_number])->assertSessionHasErrors('machine_number');
    $post(['action_date' => now()->addDay()->toDateString()])->assertSessionHasErrors('action_date');

    gbrPm(['order_number' => '82405714']);
    $post(['order_number' => '82405714'])->assertSessionHasErrors('order_number');

    // An unflagged PM is not in the report, so its case may be typed in by hand.
    gbrPm(['order_number' => '82425618', 'gearbox_problem' => 'NO']);
    $post(['order_number' => '82425618'])->assertSessionHasNoErrors();
    $post(['order_number' => '82425618'])->assertSessionHasErrors('order_number');
});

test('a manual record keeps several problems and shows them all', function () {
    gbrFindings();
    $pic = gbrUser('PIC WWD', ['name' => 'ANDI']);
    $items = [
        ['problem' => 'Innershaft 1', 'finding' => 'Retak'],
        ['problem' => 'Innershaft 2', 'finding' => 'Oblak'],
        ['problem' => 'Mainshaft', 'finding' => 'Bocor'],
    ];

    $this->actingAs($pic)->post(route('gearbox-records.store'), gbrPayload(gbrMachine(), ['problems' => $items]))
        ->assertSessionHasNoErrors();

    $record = GearboxRecord::sole();
    expect($record->problem)->toBe("Innershaft 1: Retak\nInnershaft 2: Oblak\nMainshaft: Bocor")
        ->and($record->problemItems())->toBe($items);

    $this->actingAs($pic)->get(route('reports.gearbox'))->assertSee($record->problem);
    $this->actingAs($pic)->get(route('gearbox-records.edit', $record))->assertOk()->assertSee('Innershaft 1');
});

test('manual problems must come from the dropdown lists', function () {
    gbrFindings();
    $pic = gbrUser('PIC WWD');
    $machine = gbrMachine();
    $post = fn ($problems) => $this->actingAs($pic)
        ->post(route('gearbox-records.store'), gbrPayload($machine, ['problems' => $problems]));
    $row = fn (string $problem, string $finding) => ['problem' => $problem, 'finding' => $finding];

    $post([])->assertSessionHasErrors('problems');
    $post([$row('Level wind', 'Oblak')])->assertSessionHasErrors('problems.0.problem');
    $post([$row('Mainshaft', '')])->assertSessionHasErrors('problems.0.finding');
    // Retak is an Innershaft finding only.
    $post([$row('Mainshaft', 'Retak')])->assertSessionHasErrors('problems.0.finding');
    $post([$row('Mainshaft', 'Oblak'), $row('Mainshaft', 'Oblak')])->assertSessionHasErrors('problems');

    expect(GearboxRecord::count())->toBe(0);
});

test('finding options follow the master problem finding list', function () {
    gbrFindings();

    expect(GearboxRecord::findingOptions())->toBe([
        'Innershaft 1' => ['Oblak', 'Retak'],
        'Innershaft 2' => ['Oblak', 'Retak'],
        'Mainshaft' => ['Bocor', 'Oblak'],
    ]);
});

test('pm rows never show the fill pm remarks and keep their own', function () {
    $admin = gbrUser('ADMIN');
    $pm = gbrPm(['remarks' => 'Fill PM text about belts']);

    expect(gbrRows()->sole()->remarks)->toBeNull();
    expect(gbrRows(['search' => 'belts']))->toHaveCount(0);
    $this->actingAs($admin)->get(route('reports.gearbox'))->assertDontSee('Fill PM text about belts');

    $this->actingAs($admin)->get(route('gearbox-pm-remarks.edit', $pm))->assertOk()->assertDontSee('Fill PM text about belts');
    $this->actingAs($admin)->put(route('gearbox-pm-remarks.update', $pm), ['remarks' => 'Bearing replaced'])
        ->assertRedirect(route('reports.gearbox'));

    expect(gbrRows(['search' => 'bearing'])->sole()->remarks)->toBe('Bearing replaced')
        ->and($pm->fresh()->remarks)->toBe('Fill PM text about belts');

    // A later change on the PM side leaves the report remarks alone.
    $pm->update(['remarks' => 'Rewritten in Fill PM']);
    expect(gbrRows()->sole()->remarks)->toBe('Bearing replaced');

    $this->actingAs($admin)->put(route('gearbox-pm-remarks.update', $pm), ['remarks' => ''])->assertSessionHasNoErrors();
    expect(GearboxPmRemark::count())->toBe(0)->and(gbrRows()->sole()->remarks)->toBeNull();
});

test('pm row remarks follow the same access rules as manual records', function () {
    $pm = gbrPm(['pic' => 'ANDI']);
    $edit = route('gearbox-pm-remarks.edit', $pm);
    $update = route('gearbox-pm-remarks.update', $pm);

    $owner = gbrUser('PIC WWD', ['name' => 'ANDI']);
    $this->actingAs($owner)->get(route('reports.gearbox'))->assertSee($edit, false);
    $this->actingAs($owner)->put($update, ['remarks' => 'mine'])->assertSessionHasNoErrors();

    $this->actingAs(gbrUser('KOORDINATOR WWD'))->get($edit)->assertOk();

    foreach ([gbrUser('PIC WWD', ['name' => 'RUDI']), User::factory()->supervisor()->create(), gbrUser('PIC BUL', ['name' => 'ANDI'])] as $user) {
        $this->actingAs($user)->get($edit)->assertForbidden();
        $this->actingAs($user)->put($update, ['remarks' => 'no'])->assertForbidden();
    }

    expect(GearboxPmRemark::sole()->remarks)->toBe('mine');
});

test('remarks cannot be edited for a pm that is not in the report', function () {
    $pm = gbrPm(['gearbox_problem' => 'NO']);

    $this->actingAs(gbrUser('ADMIN'))->put(route('gearbox-pm-remarks.update', $pm), ['remarks' => 'x'])->assertNotFound();
    expect(GearboxPmRemark::count())->toBe(0);
});

test('breakdown type is pm for pm rows and a dropdown choice for manual ones', function () {
    gbrFindings();
    gbrPm();
    $pic = gbrUser('PIC WWD');
    $machine = gbrMachine();
    $post = fn (?string $type) => $this->actingAs($pic)
        ->post(route('gearbox-records.store'), gbrPayload($machine, ['breakdown_type' => $type]));

    $post(null)->assertSessionHasErrors('breakdown_type');
    $post('PM')->assertSessionHasErrors('breakdown_type');

    foreach (GearboxRecord::BREAKDOWN_TYPES as $type) {
        $post($type)->assertSessionHasNoErrors();
    }

    expect(gbrRows()->pluck('breakdown_type')->sort()->values()->all())
        ->toBe(['Accidental Maintenance', 'Action Audit Oli', 'Action PdM', 'Finding', 'PM']);

    $this->actingAs($pic)->get(route('reports.gearbox'))->assertSee('Breakdown Type')->assertSee('Accidental Maintenance');
});

// ---------------------------------------------------------------------------
// Oil audit source
// ---------------------------------------------------------------------------

function gbrAudit(Machine $machine, string $condition, string $auditedAt): OilAudit
{
    return OilAudit::create([
        'machine_id' => $machine->id,
        'machine_number' => $machine->machine_number,
        'machine_type' => $machine->machine_type,
        'area' => $machine->area,
        'condition' => $condition,
        'audited_by_name' => 'Tester',
        'audited_at' => $auditedAt,
        'audit_date' => substr($auditedAt, 0, 10),
    ]);
}

function gbrFollowUpData(array $problems, string $action = 'Ganti bearing'): array
{
    return [
        'full_check' => true,
        'action_taken' => $action,
        'problems' => array_map(fn (array $p) => [
            'problem' => $p[0],
            'findings' => array_map(fn (string $f) => ['finding' => $f], $p[1]),
        ], $problems),
    ];
}

function gbrAuditRows(array $filters = []): Collection
{
    return app(GearboxReportQuery::class)->rows($filters)->where('source', GearboxReportQuery::SOURCE_AUDIT)->get();
}

test('a flagged oil audit follow-up shows as a read-only report row', function () {
    $admin = gbrUser(User::ROLE_ADMIN);
    $machine = gbrMachine();
    app(OilAuditFollowUpService::class)->store(
        gbrAudit($machine, 'KRITIS', '2026-10-01 08:00:00'),
        gbrFollowUpData([['Bocor Oli', ['Kapstan 1']], ['Bearing Oblak', ['Kapstan 2', 'Innershaft 1']]]),
        $admin
    );

    $this->actingAs($admin)->get(route('reports.gearbox'))
        ->assertOk()
        ->assertViewHas('records', function ($records) use ($machine, $admin) {
            $row = $records->first();

            return $records->total() === 1
                && $row->machine_number === $machine->machine_number
                && $row->problem === 'Innershaft 1: Bearing Oblak'
                && $row->breakdown_type === 'Action Audit Oli'
                && $row->pic === $admin->name
                && $row->remarks === 'Ganti bearing'
                && $row->action_date->isToday()
                && ! $row->can_manage
                && ! $row->can_edit_remarks;
        });
});

test('search matches only the qualifying lines of an oil audit row, and filters apply', function () {
    $admin = gbrUser(User::ROLE_ADMIN);
    app(OilAuditFollowUpService::class)->store(
        gbrAudit(gbrMachine(), 'KRITIS', '2026-10-01 08:00:00'),
        gbrFollowUpData([['Bocor Oli', ['Kapstan 4']], ['Bearing Oblak', ['Mainshaft']]]),
        $admin
    );

    expect(gbrAuditRows(['search' => 'Mainshaft']))->toHaveCount(1)
        ->and(gbrAuditRows(['search' => 'Ganti bearing']))->toHaveCount(1)
        ->and(gbrAuditRows(['search' => 'Kapstan 4']))->toHaveCount(0)
        ->and(gbrAuditRows(['year' => now()->year, 'months' => [now()->month]]))->toHaveCount(1)
        ->and(gbrAuditRows(['year' => now()->year - 1]))->toHaveCount(0);
});

test('copies that close older audits count as one row, even after the original is edited', function () {
    $admin = gbrUser(User::ROLE_ADMIN);
    $machine = gbrMachine();
    gbrAudit($machine, 'PANTAU', '2026-10-01 08:00:00');
    gbrAudit($machine, 'PANTAU', '2026-10-08 08:00:00');
    $newest = gbrAudit($machine, 'PANTAU', '2026-10-15 08:00:00');

    $service = app(OilAuditFollowUpService::class);
    $original = $service->store($newest, gbrFollowUpData([['Bearing Oblak', ['Mainshaft']]]), $admin);

    expect(OilAuditFollowUp::where('gearbox_problem', 'YES')->count())->toBe(3)
        ->and(gbrAuditRows()->pluck('id')->all())->toBe([$original->id]);

    $service->update($original, gbrFollowUpData([['Bocor Oli', ['Mainshaft']]]));

    expect(gbrAuditRows())->toHaveCount(0);
});

// ---------------------------------------------------------------------------

function gbrAnalysis(array $filters = [], ?string $today = null): array
{
    return app(GearboxAnalysis::class)
        ->build($filters, $today ? CarbonImmutable::parse($today) : null);
}

test('the analysis counts cases and problem lines from every source', function () {
    $admin = gbrUser(User::ROLE_ADMIN);
    $repeat = gbrMachine(['machine_number' => 'GBR-R1', 'machine_type' => 'NDE SW']);

    $pm = gbrPm(['actual_date' => now()->subDays(3)->toDateString()], $repeat);
    gbrPmProblem($pm, 'Innershaft 2', 'Oblak');
    gbrPmProblem($pm, 'Mainshaft', 'Oblak');

    GearboxRecord::create(gbrPayload($repeat, [
        'machine_type' => 'NDE SW', 'pic' => 'SITI', 'breakdown_type' => 'Accidental Maintenance',
        'action_date' => now()->subDays(1)->toDateString(), 'problem' => 'Mainshaft: Oblak',
    ]));

    $other = gbrMachine(['machine_number' => 'GBR-O1', 'machine_type' => 'NDB MOT']);
    app(OilAuditFollowUpService::class)->store(
        gbrAudit($other, 'KRITIS', now()->subDay()->format('Y-m-d 08:00:00')),
        gbrFollowUpData([['Bearing Oblak', ['Mainshaft']]]),
        $admin
    );

    $d = gbrAnalysis();

    expect($d['summary'])->toBe(['cases' => 3, 'machines' => 2, 'repeated_machines' => 1, 'problem_lines' => 4])
        ->and($d['byPart']->pluck('count', 'label')->all())->toBe(['Mainshaft' => 3, 'Innershaft 2' => 1, 'Innershaft 1' => 0])
        ->and($d['byPartFinding']->pluck('count', 'label')->all())->toBe(['Mainshaft: Oblak' => 2, 'Innershaft 2: Oblak' => 1, 'Mainshaft: Bearing Oblak' => 1])
        ->and($d['repeatedMachines']->pluck('count', 'label')->all())->toBe(['GBR-R1' => 2])
        ->and($d['repeatedMachines']->first()['last_date']->toDateString())->toBe(now()->subDay()->toDateString())
        ->and($d['byBreakdownType']->pluck('count', 'label')->all())->toBe(['Accidental Maintenance' => 1, 'Action Audit Oli' => 1, 'PM' => 1])
        ->and($d['byMachineType']->pluck('count', 'label')->all())->toBe(['NDE SW' => 2, 'NDB MOT' => 1]);
});

test('monthly counts cover the chosen year or the last twelve months', function () {
    $machine = gbrMachine();
    foreach (['2025-12-20', '2026-03-05', '2026-03-28', '2026-11-02'] as $date) {
        GearboxRecord::create(gbrPayload($machine, ['pic' => 'SITI', 'action_date' => $date]));
    }

    $year = gbrAnalysis(['year' => 2026])['monthly'];
    expect($year->pluck('key')->first())->toBe('2026-01')
        ->and($year->pluck('key')->last())->toBe('2026-12')
        ->and($year->firstWhere('key', '2026-03')['count'])->toBe(2)
        ->and($year->sum('count'))->toBe(3);

    $rolling = gbrAnalysis([], '2026-12-09')['monthly'];
    expect($rolling->pluck('key')->first())->toBe('2026-01')
        ->and($rolling->pluck('key')->last())->toBe('2026-12')
        ->and($rolling->sum('count'))->toBe(3);

    expect(gbrAnalysis([], '2026-11-15')['monthly']->firstWhere('key', '2025-12')['count'])->toBe(1);
    expect(gbrAnalysis([], '2026-11-15')['monthly']->pluck('short')->take(3)->all())->toBe(['Dec 2025', 'Jan 2026', 'Feb']);
    expect(gbrAnalysis(['months' => [3]])['monthly']->sum('count'))->toBe(2);
});

test('the analysis tab follows the filters and keeps the data tab as default', function () {
    $admin = gbrUser(User::ROLE_ADMIN);
    $a = gbrMachine(['machine_type' => 'NDE SW']);
    $b = gbrMachine(['machine_type' => 'NDB ONO']);
    GearboxRecord::create(gbrPayload($a, ['machine_type' => 'NDE SW', 'pic' => 'SITI']));
    GearboxRecord::create(gbrPayload($b, ['machine_type' => 'NDB ONO', 'pic' => 'SITI']));

    $this->actingAs($admin)->get(route('reports.gearbox'))
        ->assertViewHas('tab', 'data')->assertViewHas('records');

    $this->actingAs($admin)->get(route('reports.gearbox', ['tab' => 'analysis', 'machine_type' => 'NDB ONO']))
        ->assertOk()
        ->assertViewMissing('records')
        ->assertViewHas('analysis', fn ($d) => $d['summary']['cases'] === 1)
        ->assertSee('Which gearbox part fails most often?')
        ->assertSee('No machine has more than one gearbox case in this period.')
        ->assertSee('name="tab" value="analysis"', false);
});

test('the analysis tab explains an empty state', function () {
    $admin = gbrUser(User::ROLE_ADMIN);

    $this->actingAs($admin)->get(route('reports.gearbox', ['tab' => 'analysis']))->assertSee('Nothing to count yet');

    GearboxRecord::create(gbrPayload(gbrMachine(), ['pic' => 'SITI']));
    $this->actingAs($admin)->get(route('reports.gearbox', ['tab' => 'analysis', 'search' => 'zzz']))
        ->assertSee('No gearbox cases match these filters');
});

test('analysis tab access follows the report', function () {
    $this->actingAs(gbrUser('PIC BUL'))->get(route('reports.gearbox', ['tab' => 'analysis']))->assertForbidden();
    $this->actingAs(User::factory()->supervisor()->create())->get(route('reports.gearbox', ['tab' => 'analysis']))->assertOk();
});

test('the old dashboard tab link still opens the analysis tab', function () {
    $this->actingAs(gbrUser(User::ROLE_ADMIN))->get(route('reports.gearbox', ['tab' => 'dashboard']))
        ->assertOk()
        ->assertViewHas('tab', 'analysis')
        ->assertSee('Nothing to count yet');
});
