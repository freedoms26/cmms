<?php

use App\Models\Machine;
use App\Models\MachineOilPriority;
use App\Models\OilAudit;
use App\Models\User;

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
        'audit_date' => ($auditedAt ? \Carbon\Carbon::parse($auditedAt) : now()->subDay())->toDateString(),
    ]);
}

test('admin and koordinator can mark and remove a priority', function (string $role) {
    $user = $role === User::ROLE_KOORDINATOR
        ? User::factory()->koordinator()->forArea('WWD')->create()
        : User::factory()->admin()->create();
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
})->with([User::ROLE_ADMIN, User::ROLE_KOORDINATOR]);

test('PIC and supervisor cannot mark or remove a priority', function () {
    $machine = priorityMachine();
    $priority = MachineOilPriority::create([
        'machine_id' => $machine->id, 'type' => 'LEVEL_GLASS', 'marked_by_name' => 'Admin', 'marked_at' => now(),
    ]);

    foreach ([User::factory()->pic()->forArea('WWD')->create(), User::factory()->supervisor()->create()] as $user) {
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

test('entry page shows the priority to a PIC without the buttons', function () {
    $machine = priorityMachine();
    MachineOilPriority::create([
        'machine_id' => $machine->id, 'type' => 'OIL_CHANGE', 'marked_by_name' => 'Koor WWD', 'marked_at' => now(),
    ]);

    $this->actingAs(User::factory()->pic()->forArea('WWD')->create())
        ->get(route('oil-audits.entry', $machine->machine_number))
        ->assertOk()
        ->assertSee('Ganti Oli')
        ->assertSee('Marked by Koor WWD', false)
        ->assertDontSee('Remove priority')
        ->assertDontSee('Mark as priority');
});

test('entry page gives a koordinator the buttons', function () {
    $machine = priorityMachine();

    $this->actingAs(User::factory()->koordinator()->forArea('WWD')->create())
        ->get(route('oil-audits.entry', $machine->machine_number))
        ->assertOk()
        ->assertSee('Mark as priority')
        ->assertSee('Ganti Level Glass');
});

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
