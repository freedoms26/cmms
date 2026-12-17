<?php

use App\Models\Machine;
use App\Models\OilAudit;
use App\Models\OilAuditFollowUp;

function staleMachine(): Machine
{
    return Machine::create([
        'machine_number' => 'MC-'.uniqid(),
        'area' => 'WWD',
        'machine_type' => oilAuditMachineType(),
        'status' => 'ACTIVE',
    ]);
}

function staleAudit(Machine $machine, string $condition, int $daysAgo): OilAudit
{
    return OilAudit::create([
        'machine_id' => $machine->id,
        'machine_number' => $machine->machine_number,
        'machine_type' => $machine->machine_type,
        'area' => 'WWD',
        'condition' => $condition,
        'audited_by_name' => 'Tester',
        'audited_at' => now()->subDays($daysAgo),
        'audit_date' => now()->subDays($daysAgo)->toDateString(),
    ]);
}

function staleFollowUp(OilAudit $audit, string $action, ?string $problem = null): OilAuditFollowUp
{
    $followUp = OilAuditFollowUp::create([
        'oil_audit_id' => $audit->id,
        'refill_oil' => $problem === null,
        'full_check' => $problem !== null,
        'problem' => $problem,
        'action_taken' => $action,
        'pic_name' => 'PIC '.$action,
        'actioned_at' => $audit->audited_at->copy()->addDay(),
    ]);

    if ($problem) {
        $followUp->problems()->create(['problem' => $problem])->findings()->create(['finding' => 'Kapstan 1']);
    }

    return $followUp;
}

test('a dry run lists what would be closed and writes nothing', function () {
    $machine = staleMachine();
    $old = staleAudit($machine, 'PANTAU', 20);
    staleFollowUp(staleAudit($machine, 'KRITIS', 10), 'Ganti seal', 'Bocor Oli');

    $this->artisan('oil-audit:close-stale-repeats')
        ->expectsOutputToContain('Dry run: 1 audit(s) would be closed')
        ->assertSuccessful();

    expect($old->fresh()->followUp)->toBeNull();
});

test('apply copies the follow-up of the nearest later closing audit', function () {
    $machine = staleMachine();
    $old = staleAudit($machine, 'PANTAU', 30);
    $nearest = staleAudit($machine, 'PANTAU', 20);
    $nearestFollowUp = staleFollowUp($nearest, 'Refill dekat');
    staleFollowUp(staleAudit($machine, 'KRITIS', 10), 'Ganti seal', 'Bocor Oli');

    $this->artisan('oil-audit:close-stale-repeats --apply')
        ->expectsOutputToContain('Closed 1 audit(s).')
        ->assertSuccessful();

    $copy = $old->fresh()->followUp;
    expect($copy->action_taken)->toBe('Refill dekat')
        ->and($copy->pic_name)->toBe('PIC Refill dekat')
        ->and($copy->actioned_at->toDateTimeString())->toBe($nearestFollowUp->actioned_at->toDateTimeString())
        ->and($copy->refill_oil)->toBeTrue();
});

test('a level finding closes older Pantau and its problems come along', function () {
    $machine = staleMachine();
    $old = staleAudit($machine, 'PANTAU', 20);
    staleFollowUp(staleAudit($machine, 'PAS_GARIS', 10), 'Ganti seal', 'Bocor Oli');

    $this->artisan('oil-audit:close-stale-repeats --apply')->assertSuccessful();

    $copy = $old->fresh()->followUp;
    expect($copy->action_taken)->toBe('Ganti seal')
        ->and($copy->problems()->first()->findings()->first()->finding)->toBe('Kapstan 1');
});

test('audits with no closing action after them stay open, and level findings are never closed', function () {
    $machine = staleMachine();
    $lonePantau = staleAudit($machine, 'PANTAU', 5);
    $oldHampir = staleAudit($machine, 'HAMPIR_GARIS', 30);
    $oldKeruh = staleAudit($machine, 'OLI_KERUH', 25);
    staleFollowUp(staleAudit($machine, 'KRITIS', 10), 'Ganti seal', 'Bocor Oli');

    $this->artisan('oil-audit:close-stale-repeats --apply')->assertSuccessful();

    expect($lonePantau->fresh()->followUp)->toBeNull()
        ->and($oldHampir->fresh()->followUp)->toBeNull()
        ->and($oldKeruh->fresh()->followUp)->toBeNull();
});

test('running it twice does not create duplicates', function () {
    $machine = staleMachine();
    staleAudit($machine, 'GLASS_BUREM', 20);
    staleFollowUp(staleAudit($machine, 'GLASS_BUREM', 10), 'Lap glass', 'Level Glass Burem');

    $this->artisan('oil-audit:close-stale-repeats --apply')->assertSuccessful();
    $this->artisan('oil-audit:close-stale-repeats --apply')
        ->expectsOutputToContain('No open audit needs closing.')
        ->assertSuccessful();

    expect(OilAuditFollowUp::count())->toBe(2);
});
