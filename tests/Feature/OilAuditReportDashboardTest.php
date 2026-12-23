<?php

use App\Models\Machine;
use App\Models\OilAudit;
use App\Models\OilAuditFollowUp;
use App\Models\User;
use Carbon\Carbon;

beforeEach(function () {
    // Thursday; the week runs Mon 2026-08-24 to Sun 2026-08-30.
    Carbon::setTestNow(Carbon::parse('2026-08-27 12:00:00', 'Asia/Jakarta'));
    $this->admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
});

afterEach(function () {
    Carbon::setTestNow();
});

function dashMachine(array $overrides = []): Machine
{
    return Machine::create(array_merge([
        'machine_number' => 'MC-'.uniqid(),
        'area' => 'WWD',
        'machine_type' => oilAuditMachineType(),
        'status' => 'ACTIVE',
    ], $overrides));
}

function dashAudit(Machine $machine, string $condition, string $at): OilAudit
{
    return OilAudit::create([
        'machine_id' => $machine->id,
        'machine_number' => $machine->machine_number,
        'machine_type' => $machine->machine_type,
        'area' => $machine->area,
        'condition' => $condition,
        'audited_by_name' => 'Tester',
        'audited_at' => $at,
        'audit_date' => Carbon::parse($at)->toDateString(),
    ]);
}

function dashFollowUp(OilAudit $audit, string $actionedAt, array $overrides = []): OilAuditFollowUp
{
    return OilAuditFollowUp::create(array_merge([
        'oil_audit_id' => $audit->id,
        'problem' => 'Bocor Oli',
        'action_taken' => 'Handled',
        'pic_name' => 'PIC',
        'actioned_at' => $actionedAt,
    ], $overrides));
}

function dashboardData($test, array $query = []): array
{
    $response = $test->actingAs($test->admin)->get(route('reports.oil-audit', array_merge(['tab' => 'dashboard'], $query)));
    $response->assertOk();

    return $response->viewData('dashboard');
}

test('the machines tab stays the default and the dashboard tab replaces the table', function () {
    $machine = dashMachine(['machine_number' => 'MC-TAB-1']);
    dashAudit($machine, 'KRITIS', '2026-08-10 08:00:00');

    $this->actingAs($this->admin)->get(route('reports.oil-audit'))
        ->assertOk()
        ->assertViewHas('tab', 'machines')
        ->assertSee('data-infinite-list="machines"', false)
        ->assertSee('Machine Status')->assertSee('Trends');

    $this->actingAs($this->admin)->get(route('reports.oil-audit', ['tab' => 'dashboard']))
        ->assertOk()
        ->assertViewHas('tab', 'dashboard')
        ->assertDontSee('data-infinite-list="machines"', false)
        ->assertSee('How many findings each month?')
        ->assertSee('aria-current="page"', false);
});

test('condition summary counts distinct machines, not audits', function () {
    $a = dashMachine();
    $b = dashMachine();
    dashAudit($a, 'KRITIS', '2026-08-03 08:00:00');
    dashAudit($a, 'KRITIS', '2026-08-10 08:00:00');
    dashAudit($b, 'KRITIS', '2026-08-10 09:00:00');
    dashAudit($b, 'OKE', '2026-08-17 09:00:00');

    $conditions = dashboardData($this)['conditions'];

    expect($conditions['KRITIS'])->toMatchArray(['machines' => 2, 'audits' => 3])
        ->and($conditions['OKE'])->toMatchArray(['machines' => 1, 'audits' => 1])
        ->and($conditions['PANTAU'])->toMatchArray(['machines' => 0, 'audits' => 0]);
});

test('monthly findings bucket by month and skip non-finding conditions', function () {
    $a = dashMachine();
    $b = dashMachine();
    dashAudit($a, 'KRITIS', '2026-07-06 08:00:00');
    dashAudit($a, 'PAS_GARIS', '2026-07-13 08:00:00');
    dashAudit($b, 'OLI_KERUH', '2026-07-13 09:00:00');
    dashAudit($b, 'PANTAU', '2026-08-03 09:00:00');
    dashAudit($b, 'KRITIS', '2026-08-10 09:00:00');

    $months = collect(dashboardData($this)['monthly']['months'])->keyBy('key');

    expect($months)->toHaveCount(12)
        ->and($months['2026-07']['total'])->toBe(3)
        ->and($months['2026-07']['machines'])->toBe(2)
        ->and($months['2026-07']['by_condition']['KRITIS'])->toBe(1)
        ->and($months['2026-07']['by_condition']['OLI_KERUH'])->toBe(1)
        ->and($months['2026-08']['total'])->toBe(1);
});

test('year, month and machine type filters narrow the dashboard', function () {
    $nde = dashMachine();
    $other = dashMachine(['machine_type' => oilAuditMachineType('NDB X')]);
    dashAudit($nde, 'KRITIS', '2026-03-10 08:00:00');
    dashAudit($nde, 'KRITIS', '2026-05-10 08:00:00');
    dashAudit($other, 'KRITIS', '2026-03-11 08:00:00');
    dashAudit($nde, 'KRITIS', '2025-03-10 08:00:00');

    $data = dashboardData($this, ['year' => 2026, 'month' => [3], 'machine_type' => $nde->machine_type]);

    expect($data['conditions']['KRITIS']['audits'])->toBe(1)
        ->and(collect($data['monthly']['months'])->pluck('key')->all())->toBe(['2026-03'])
        ->and($data['period'])->toBe('2026, Mar');
});

test('follow-up status splits closed and open findings and ages the open ones', function () {
    $machine = dashMachine(['machine_number' => 'MC-OPEN']);
    $closed = dashAudit($machine, 'KRITIS', '2026-08-03 08:00:00');
    dashFollowUp($closed, '2026-08-05 08:00:00');
    dashAudit($machine, 'HAMPIR_GARIS', '2026-08-17 08:00:00');
    dashAudit($machine, 'OKE', '2026-08-24 08:00:00');

    $followUp = dashboardData($this)['followUp'];

    expect($followUp['total'])->toBe(2)
        ->and($followUp['closed'])->toBe(1)
        ->and($followUp['open'])->toBe(1)
        ->and($followUp['closed_percent'])->toBe(50.0)
        ->and($followUp['avg_days'])->toBe([['label' => 'Kritis', 'days' => 2.0]])
        ->and($followUp['oldest_open']->first()->machine_number)->toBe('MC-OPEN')
        ->and($followUp['oldest_open']->first()->age_days)->toBe(10);
});

test('worsening compares the last two level readings and ignores oil-quality conditions', function () {
    $worse = dashMachine(['machine_number' => 'MC-WORSE']);
    dashAudit($worse, 'HAMPIR_GARIS', '2026-08-10 08:00:00');
    dashAudit($worse, 'OLI_KERUH', '2026-08-15 08:00:00');
    dashAudit($worse, 'KRITIS', '2026-08-17 08:00:00');

    $better = dashMachine(['machine_number' => 'MC-BETTER']);
    dashAudit($better, 'KRITIS', '2026-08-10 08:00:00');
    dashAudit($better, 'OKE', '2026-08-17 08:00:00');

    $single = dashMachine(['machine_number' => 'MC-SINGLE']);
    dashAudit($single, 'KRITIS', '2026-08-17 08:00:00');

    $worsening = dashboardData($this)['worsening'];

    expect($worsening->pluck('machine_number')->all())->toBe(['MC-WORSE'])
        ->and($worsening->first()->from)->toBe('Hampir Garis')
        ->and($worsening->first()->to)->toBe('Kritis');
});

test('weekly compliance counts distinct machines audited per week', function () {
    $a = dashMachine();
    $b = dashMachine();
    dashMachine();
    dashMachine();
    dashAudit($a, 'OKE', '2026-08-24 08:00:00');
    dashAudit($a, 'OKE', '2026-08-25 08:00:00');
    dashAudit($b, 'OKE', '2026-08-26 08:00:00');
    dashAudit($a, 'OKE', '2026-08-18 08:00:00');

    $compliance = dashboardData($this)['compliance'];
    $weeks = collect($compliance['weeks']);

    expect($compliance['total'])->toBe(4)
        ->and($weeks)->toHaveCount(12)
        ->and($weeks->last())->toMatchArray(['audited' => 2, 'percent' => 50.0])
        ->and($weeks[10])->toMatchArray(['audited' => 1, 'percent' => 25.0]);
});

test('a refill copied onto older repeat audits counts once', function () {
    $machine = dashMachine();
    $older = dashAudit($machine, 'PANTAU', '2026-08-03 08:00:00');
    $newer = dashAudit($machine, 'PANTAU', '2026-08-10 08:00:00');
    foreach ([$older, $newer] as $audit) {
        dashFollowUp($audit, '2026-08-11 09:00:00', ['refill_oil' => true, 'full_check' => false, 'problem' => null, 'action_taken' => null]);
    }
    $gear = dashAudit($machine, 'KRITIS', '2026-07-06 08:00:00');
    dashFollowUp($gear, '2026-07-07 09:00:00', ['gearbox_problem' => 'YES', 'problem' => 'Bearing Oblak']);

    $refills = dashboardData($this)['refills'];
    $months = collect($refills['months'])->keyBy('label');

    expect($refills['total_refills'])->toBe(1)
        ->and($months['Aug 2026']['refills'])->toBe(1)
        ->and($refills['gearbox'])->toBe(1);
});

test('machines outside the oil audit scope are left out', function () {
    $inScope = dashMachine();
    $otherArea = dashMachine(['area' => 'BUL']);
    $otherType = dashMachine(['machine_type' => 'NOT-OIL']);
    foreach ([$inScope, $otherArea, $otherType] as $machine) {
        dashAudit($machine, 'KRITIS', '2026-08-10 08:00:00');
    }

    $data = dashboardData($this);

    expect($data['conditions']['KRITIS']['machines'])->toBe(1)
        ->and($data['compliance']['total'])->toBe(1)
        ->and($data['byType']->pluck('machine_type')->all())->toBe([$inScope->machine_type]);
});

test('monthly findings also count every audit per month so the trend knows where data starts', function () {
    $machine = dashMachine();
    dashAudit($machine, 'OKE', '2026-07-06 08:00:00');
    dashAudit($machine, 'PANTAU', '2026-07-13 08:00:00');
    dashAudit($machine, 'KRITIS', '2026-08-10 08:00:00');

    $months = collect(dashboardData($this)['monthly']['months'])->keyBy('key');

    expect($months['2026-06']['audits'])->toBe(0)
        ->and($months['2026-07']['audits'])->toBe(2)
        ->and($months['2026-07']['total'])->toBe(0)
        ->and($months['2026-08']['audits'])->toBe(1);
});

// ---------------------------------------------------------------------------
// Week filter
// ---------------------------------------------------------------------------

test('week options list only weeks that have an audit, newest first', function () {
    $machine = dashMachine();
    dashAudit($machine, 'OKE', '2026-08-12 08:00:00'); // week of Mon 10 Aug
    dashAudit($machine, 'OKE', '2026-08-13 08:00:00'); // same week
    dashAudit($machine, 'OKE', '2026-07-31 08:00:00'); // week of Mon 27 Jul

    $response = $this->actingAs($this->admin)->get(route('reports.oil-audit', ['tab' => 'dashboard']));

    expect($response->viewData('weekOptions'))->toBe([
        '2026-08-10' => 'W33 · 10 Aug - 16 Aug 2026',
        '2026-07-27' => 'W31 · 27 Jul - 02 Aug 2026',
    ]);
    $response->assertSee('All Weeks');
});

test('the week filter narrows the dashboard to audits dated in that week', function () {
    $machine = dashMachine();
    dashAudit($machine, 'KRITIS', '2026-08-03 08:00:00');
    dashAudit($machine, 'KRITIS', '2026-08-11 08:00:00');
    dashAudit($machine, 'PAS_GARIS', '2026-08-16 08:00:00');

    $data = dashboardData($this, ['week' => ['2026-08-10']]);

    expect($data['conditions']['KRITIS']['audits'])->toBe(1)
        ->and($data['conditions']['PAS_GARIS']['audits'])->toBe(1)
        ->and(collect($data['monthly']['months'])->pluck('key')->all())->toBe(['2026-08'])
        ->and($data['period'])->toContain('W33 · 10 Aug - 16 Aug 2026');
});

test('week values that are not a monday date are ignored', function () {
    $machine = dashMachine();
    dashAudit($machine, 'KRITIS', '2026-08-03 08:00:00');
    dashAudit($machine, 'KRITIS', '2026-08-11 08:00:00');

    $response = $this->actingAs($this->admin)->get(route('reports.oil-audit', ['tab' => 'dashboard', 'week' => ['2026-08-11', 'bogus', '2026-13-01']]));

    $response->assertOk()->assertViewHas('selectedWeeks', []);
    expect($response->viewData('dashboard')['conditions']['KRITIS']['audits'])->toBe(2);
});

test('week and month together keep only their overlap', function () {
    $machine = dashMachine();
    dashAudit($machine, 'KRITIS', '2026-07-30 08:00:00'); // week of 27 Jul, July
    dashAudit($machine, 'KRITIS', '2026-08-01 08:00:00'); // week of 27 Jul, August

    $data = dashboardData($this, ['week' => ['2026-07-27'], 'month' => [8]]);

    expect($data['conditions']['KRITIS']['audits'])->toBe(1);
});

test('the machines tab filters on the latest audit week and the analysis follows', function () {
    $inWeek = dashMachine(['machine_number' => 'MC-IN-WEEK']);
    $audit = dashAudit($inWeek, 'KRITIS', '2026-08-11 08:00:00');
    $followUp = dashFollowUp($audit, '2026-08-11 10:00:00');
    $followUp->problems()->create(['problem' => 'Bocor Oli'])->findings()->create(['finding' => 'Kapstan 1']);

    $outside = dashMachine(['machine_number' => 'MC-OUT-WEEK']);
    $old = dashAudit($outside, 'KRITIS', '2026-08-04 08:00:00');
    $oldFollowUp = dashFollowUp($old, '2026-08-04 10:00:00');
    $oldFollowUp->problems()->create(['problem' => 'Bocor Oli'])->findings()->create(['finding' => 'Mainshaft']);

    $response = $this->actingAs($this->admin)->get(route('reports.oil-audit', ['week' => ['2026-08-10']]));

    $response->assertOk();
    expect($response->viewData('machines')->pluck('machine_number')->all())->toBe(['MC-IN-WEEK'])
        ->and($response->viewData('findingFrequency')->pluck('finding')->all())->toBe(['Kapstan 1']);
});

test('monthly findings split each condition into closed (follow-up recorded) and open', function () {
    $machine = dashMachine();
    $closed = dashAudit($machine, 'KRITIS', '2026-08-03 08:00:00');
    dashFollowUp($closed, '2026-08-04 08:00:00');
    dashAudit($machine, 'KRITIS', '2026-08-10 08:00:00');
    dashAudit($machine, 'GLASS_BUREM', '2026-08-17 08:00:00');

    $august = collect(dashboardData($this)['monthly']['months'])->firstWhere('key', '2026-08');

    expect($august['by_condition']['KRITIS'])->toBe(2)
        ->and($august['closed_by_condition']['KRITIS'])->toBe(1)
        ->and($august['by_condition']['GLASS_BUREM'])->toBe(1)
        ->and($august['closed_by_condition']['GLASS_BUREM'])->toBe(0);
});
