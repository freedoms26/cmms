<?php

use App\Models\Machine;
use App\Models\MachineOilPriority;
use App\Models\OilAudit;
use App\Models\User;
use Carbon\Carbon;

function priorityMachine(array $overrides = []): Machine
{
    return Machine::create(array_merge([
        'machine_number' => 'MC-'.uniqid(),
        'area' => 'WWD',
        'machine_type' => oilAuditMachineType(),
        'status' => 'ACTIVE',
    ], $overrides));
}

function priorityAudit(Machine $machine, string $condition = 'KRITIS', ?string $auditedAt = null): OilAudit
{
    return OilAudit::create([
        'machine_id' => $machine->id,
        'machine_number' => $machine->machine_number,
        'machine_type' => $machine->machine_type,
        'area' => $machine->area,
        'condition' => $condition,
        'audited_by_name' => 'Tester',
        'audited_at' => $auditedAt ?? now()->subDay(),
        'audit_date' => ($auditedAt ? Carbon::parse($auditedAt) : now()->subDay())->toDateString(),
    ]);
}

test('admin, koordinator, and PIC can mark and remove a priority', function (string $role) {
    $user = match ($role) {
        User::ROLE_KOORDINATOR => User::factory()->koordinator()->forArea('WWD')->create(),
        User::ROLE_PIC => User::factory()->pic()->forArea('WWD')->create(),
        default => User::factory()->admin()->create(),
    };
    $machine = priorityMachine();

    $this->actingAs($user)
        ->post(route('oil-audits.priority.mark', $machine), ['type' => 'OIL_CHANGE'])
        ->assertRedirect()
        ->assertSessionHas('success');

    $priority = MachineOilPriority::sole();
    expect($priority->type)->toBe('OIL_CHANGE')
        ->and($priority->marked_by_name)->toBe($user->name)
        ->and($priority->cleared_at)->toBeNull();

    $this->actingAs($user)->delete(route('oil-audits.priority.clear', $priority))->assertRedirect();

    expect($priority->fresh())
        ->cleared_at->not->toBeNull()
        ->cleared_reason->toBe(MachineOilPriority::CLEARED_MANUAL);
})->with([User::ROLE_ADMIN, User::ROLE_KOORDINATOR, User::ROLE_PIC]);

test('supervisor and guest cannot mark or remove a priority', function () {
    $machine = priorityMachine();
    $priority = MachineOilPriority::create([
        'machine_id' => $machine->id, 'type' => 'LEVEL_GLASS', 'marked_by_name' => 'Admin', 'marked_at' => now(),
    ]);

    foreach ([User::factory()->supervisor()->create(), User::factory()->guest()->create()] as $user) {
        $this->actingAs($user)->post(route('oil-audits.priority.mark', $machine), ['type' => 'OIL_CHANGE'])->assertForbidden();
        $this->actingAs($user)->delete(route('oil-audits.priority.clear', $priority))->assertForbidden();
    }

    expect(MachineOilPriority::count())->toBe(1)
        ->and($priority->fresh()->cleared_at)->toBeNull();
});

test('marking an already active type does not add a second row, but both types can be active', function () {
    $admin = User::factory()->admin()->create();
    $machine = priorityMachine();

    $this->actingAs($admin)->post(route('oil-audits.priority.mark', $machine), ['type' => 'OIL_CHANGE']);
    $this->actingAs($admin)->post(route('oil-audits.priority.mark', $machine), ['type' => 'OIL_CHANGE']);
    $this->actingAs($admin)->post(route('oil-audits.priority.mark', $machine), ['type' => 'LEVEL_GLASS']);

    expect($machine->activeOilPriorities()->pluck('type')->all())->toBe(['OIL_CHANGE', 'LEVEL_GLASS']);
});

test('an unknown type is rejected', function () {
    $this->actingAs(User::factory()->admin()->create())
        ->post(route('oil-audits.priority.mark', priorityMachine()), ['type' => 'PAINT'])
        ->assertSessionHasErrors('type');

    expect(MachineOilPriority::count())->toBe(0);
});

test('a machine outside oil audit scope returns 404', function () {
    $this->actingAs(User::factory()->admin()->create())
        ->post(route('oil-audits.priority.mark', priorityMachine(['area' => 'BUL'])), ['type' => 'OIL_CHANGE'])
        ->assertNotFound();
});

test('entry page shows the priority to a supervisor without the buttons', function () {
    $machine = priorityMachine();
    MachineOilPriority::create([
        'machine_id' => $machine->id, 'type' => 'OIL_CHANGE', 'marked_by_name' => 'Koor WWD', 'marked_at' => now(),
    ]);

    $this->actingAs(User::factory()->supervisor()->forArea('WWD')->create())
        ->get(route('oil-audits.entry', $machine->machine_number))
        ->assertOk()
        ->assertSee('Ganti Oli')
        ->assertSee('Marked by Koor WWD', false)
        ->assertDontSee('Remove priority')
        ->assertDontSee('Mark as priority');
});

test('entry page gives a koordinator and a PIC the buttons', function (string $role) {
    $machine = priorityMachine();
    $user = $role === User::ROLE_PIC
        ? User::factory()->pic()->forArea('WWD')->create()
        : User::factory()->koordinator()->forArea('WWD')->create();

    $this->actingAs($user)
        ->get(route('oil-audits.entry', $machine->machine_number))
        ->assertOk()
        ->assertSee('Mark as priority')
        ->assertSee('Ganti Level Glass');
})->with([User::ROLE_KOORDINATOR, User::ROLE_PIC]);

test('saving a follow-up clears the active priorities of that machine only', function () {
    $admin = User::factory()->admin()->create();
    $machine = priorityMachine();
    $other = priorityMachine();
    $audit = priorityAudit($machine);

    foreach ([[$machine, 'OIL_CHANGE'], [$machine, 'LEVEL_GLASS'], [$other, 'OIL_CHANGE']] as [$m, $type]) {
        MachineOilPriority::create(['machine_id' => $m->id, 'type' => $type, 'marked_by_name' => 'Admin', 'marked_at' => now()]);
    }

    $this->actingAs($admin)->post(route('oil-audits.follow-up.store', $audit), [
        'problems' => [['problem' => 'Bocor Oli', 'findings' => [['finding' => 'Kapstan 1']]]],
        'action_taken' => 'Ganti oli.',
    ])->assertRedirect();

    expect($machine->activeOilPriorities()->count())->toBe(0)
        ->and(MachineOilPriority::where('machine_id', $machine->id)->pluck('cleared_reason')->unique()->all())->toBe([MachineOilPriority::CLEARED_FOLLOW_UP])
        ->and($other->activeOilPriorities()->count())->toBe(1);
});

test('action page lists every machine with an active priority, whatever its latest audit', function () {
    $admin = User::factory()->admin()->create();
    $oke = priorityMachine(['machine_number' => 'MC-PRIO-OKE']);
    priorityAudit($oke, 'OKE');
    $neverAudited = priorityMachine(['machine_number' => 'MC-PRIO-NEW']);
    $cleared = priorityMachine(['machine_number' => 'MC-PRIO-DONE']);
    $outOfScope = priorityMachine(['machine_number' => 'MC-PRIO-BUL', 'area' => 'BUL']);

    MachineOilPriority::create(['machine_id' => $oke->id, 'type' => 'OIL_CHANGE', 'marked_by_name' => 'Koor A', 'marked_at' => now()->subDays(3)]);
    MachineOilPriority::create(['machine_id' => $oke->id, 'type' => 'LEVEL_GLASS', 'marked_by_name' => 'Koor B', 'marked_at' => now()->subDay()]);
    MachineOilPriority::create(['machine_id' => $neverAudited->id, 'type' => 'LEVEL_GLASS', 'marked_by_name' => 'Admin', 'marked_at' => now()->subDays(5)]);
    MachineOilPriority::create(['machine_id' => $cleared->id, 'type' => 'OIL_CHANGE', 'marked_by_name' => 'Admin', 'marked_at' => now()->subDays(2), 'cleared_at' => now()]);
    MachineOilPriority::create(['machine_id' => $outOfScope->id, 'type' => 'OIL_CHANGE', 'marked_by_name' => 'Admin', 'marked_at' => now()]);

    $response = $this->actingAs($admin)->get(route('oil-audits.report'));

    $response->assertOk();
    // Oldest mark first.
    expect($response->viewData('priorityMachines')->pluck('machine_number')->all())->toBe(['MC-PRIO-NEW', 'MC-PRIO-OKE']);
    $response->assertSee('Priority machines')
        ->assertSee('Marked '.now()->subDays(3)->format('d M Y').' by Koor A', false)
        ->assertSee('Latest audit: Oke', false)
        ->assertSee('Latest audit: none', false);
});

test('the priority machines list is hidden when no machine has an active priority', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->get(route('oil-audits.report'))
        ->assertOk()
        ->assertDontSee('Priority machines');
});
