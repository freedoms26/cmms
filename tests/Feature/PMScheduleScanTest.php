<?php

use App\Models\Machine;
use App\Models\PMSchedule;
use App\Models\User;
use Carbon\Carbon;

function makeScanTestMachine(array $overrides = []): Machine
{
    return Machine::create(array_merge([
        'machine_number' => 'MC-'.uniqid(),
        'area' => 'WWD',
        'machine_type' => 'NDE',
        'status' => 'ACTIVE',
    ], $overrides));
}

function makeScanTestPmSchedule(Machine $machine, array $overrides = []): PMSchedule
{
    $planDate = $overrides['plan_date'] ?? now()->toDateString();

    return PMSchedule::create(array_merge([
        'machine_id' => $machine->id,
        'machine_number' => $machine->machine_number,
        'machine_type' => $machine->machine_type,
        'area' => $machine->area,
        'order_number' => 'ORD-'.uniqid(),
        'plan_date' => $planDate,
        'plan_month' => Carbon::parse($planDate)->format('F'),
        'plan_year' => Carbon::parse($planDate)->format('Y'),
        'due_date' => Carbon::parse($planDate)->addDays(14),
        'pic' => 'Andi',
        'status' => 'OPEN',
    ], $overrides));
}

test('pic scanning a machine with one open schedule is redirected to fill pm', function () {
    $pic = User::factory()->create([...roleAttributes('PIC WWD'), 'name' => 'Andi']);
    $machine = makeScanTestMachine();
    $pmSchedule = makeScanTestPmSchedule($machine, ['pic' => 'Andi']);

    $response = $this->actingAs($pic)->get(route('pm-schedules.scan.resolve', $machine->machine_number));

    $response->assertRedirect(route('pm-schedules.edit', $pmSchedule));
});

test('pic scanning a machine lands on the in progress schedule over an open one', function () {
    $pic = User::factory()->create([...roleAttributes('PIC WWD'), 'name' => 'Andi']);
    $machine = makeScanTestMachine();
    makeScanTestPmSchedule($machine, ['pic' => 'Andi', 'status' => 'OPEN', 'order_number' => 'ORD-OPEN']);
    $inProgress = makeScanTestPmSchedule($machine, ['pic' => 'Andi', 'status' => 'IN_PROGRESS', 'order_number' => 'ORD-WIP']);

    $response = $this->actingAs($pic)->get(route('pm-schedules.scan.resolve', $machine->machine_number));

    $response->assertRedirect(route('pm-schedules.edit', $inProgress));
});

test('pic scanning a machine lands on the earliest due schedule among equal-status matches', function () {
    $pic = User::factory()->create([...roleAttributes('PIC WWD'), 'name' => 'Andi']);
    $machine = makeScanTestMachine();
    makeScanTestPmSchedule($machine, ['pic' => 'Andi', 'status' => 'MISSED', 'due_date' => now()->addDays(5), 'order_number' => 'ORD-LATER']);
    $earlier = makeScanTestPmSchedule($machine, ['pic' => 'Andi', 'status' => 'MISSED', 'due_date' => now()->subDays(2), 'order_number' => 'ORD-EARLIER']);

    $response = $this->actingAs($pic)->get(route('pm-schedules.scan.resolve', $machine->machine_number));

    $response->assertRedirect(route('pm-schedules.edit', $earlier));
});

test('scanning an unknown machine number redirects back with an error', function () {
    $pic = User::factory()->create([...roleAttributes('PIC WWD'), 'name' => 'Andi']);

    $response = $this->actingAs($pic)->get(route('pm-schedules.scan.resolve', 'NO-SUCH-MACHINE'));

    $response->assertRedirect(route('pm-schedules.scan'));
    $response->assertSessionHas('error');
});

test('pic scanning a machine with no schedule assigned to them gets an error, not someone else schedule', function () {
    $pic = User::factory()->create([...roleAttributes('PIC WWD'), 'name' => 'Andi']);
    $machine = makeScanTestMachine();
    makeScanTestPmSchedule($machine, ['pic' => 'Budi']);

    $response = $this->actingAs($pic)->get(route('pm-schedules.scan.resolve', $machine->machine_number));

    $response->assertRedirect(route('pm-schedules.scan'));
    $response->assertSessionHas('error');
});

test('pic scanning a machine in another area gets an error, not cross-area access', function () {
    $pic = User::factory()->create([...roleAttributes('PIC WWD'), 'name' => 'Andi']);
    $machine = makeScanTestMachine(['area' => 'BUL']);
    makeScanTestPmSchedule($machine, ['area' => 'BUL', 'pic' => 'Andi']);

    $response = $this->actingAs($pic)->get(route('pm-schedules.scan.resolve', $machine->machine_number));

    $response->assertRedirect(route('pm-schedules.scan'));
    $response->assertSessionHas('error');
});

test('resolve endpoint accepts a full printed qr url and still finds the machine', function () {
    $pic = User::factory()->create([...roleAttributes('PIC WWD'), 'name' => 'Andi']);
    $machine = makeScanTestMachine(['machine_number' => '10001']);
    $pmSchedule = makeScanTestPmSchedule($machine, ['pic' => 'Andi']);

    $response = $this->actingAs($pic)->get(
        '/pm-schedules/scan/'.rawurlencode('http://example.test/m/10001')
    );

    $response->assertRedirect(route('pm-schedules.edit', $pmSchedule));
});

test('scan qr button is shown on the dashboard to every role', function () {
    $pic = User::factory()->create([...roleAttributes('PIC WWD'), 'name' => 'Andi']);
    $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

    $this->actingAs($pic)->get(route('dashboard'))
        ->assertOk()
        ->assertSee(route('pm-schedules.scan'), false);

    $this->actingAs($admin)->get(route('dashboard'))
        ->assertOk()
        ->assertSee(route('pm-schedules.scan'), false);
});

test('scan qr button is shown on the pm schedule list to every role', function () {
    $pic = User::factory()->create([...roleAttributes('PIC WWD'), 'name' => 'Andi']);
    $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

    $this->actingAs($pic)->get(route('pm-schedules.index'))
        ->assertOk()
        ->assertSee(route('pm-schedules.scan'), false);

    $this->actingAs($admin)->get(route('pm-schedules.index'))
        ->assertOk()
        ->assertSee(route('pm-schedules.scan'), false);
});

test('non pic roles get a 403 with a pic-only message when opening the scan page', function (string $role) {
    $user = $role === 'ADMIN'
        ? User::factory()->create(['role' => User::ROLE_ADMIN])
        : User::factory()->create(roleAttributes($role));

    $this->actingAs($user)->get(route('pm-schedules.scan'))
        ->assertForbidden()
        ->assertSee('hanya tersedia untuk role PIC');
})->with(['ADMIN', 'KOORDINATOR WWD']);

test('non pic roles get a 403 when hitting the resolve endpoint directly', function () {
    $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
    $machine = makeScanTestMachine();
    makeScanTestPmSchedule($machine, ['pic' => 'Andi']);

    $this->actingAs($admin)->get(route('pm-schedules.scan.resolve', $machine->machine_number))
        ->assertForbidden();
});
