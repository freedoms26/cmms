<?php

use App\Models\Machine;
use App\Models\PMSchedule;
use App\Models\User;
use Carbon\Carbon;

function orderedPm(string $number, string $planDate, string $status, string $pic): void
{
    $machine = Machine::create(['machine_number' => $number, 'area' => 'WWD', 'machine_type' => 'NDE', 'status' => 'ACTIVE']);

    PMSchedule::create([
        'machine_id' => $machine->id,
        'machine_number' => $number,
        'machine_type' => 'NDE',
        'area' => 'WWD',
        'order_number' => 'ORD-'.$number,
        'plan_date' => $planDate,
        'plan_month' => Carbon::parse($planDate)->format('F'),
        'plan_year' => Carbon::parse($planDate)->format('Y'),
        'due_date' => Carbon::parse($planDate)->addDays(14),
        'pic' => $pic,
        'status' => $status,
    ]);
}

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-12-23 09:00'));
    $this->pic = User::factory()->pic()->forArea('WWD')->create();

    // Created out of order on purpose.
    orderedPm('MC-FIN-OLD', '2026-11-01', 'FINISHED_ON_TIME', $this->pic->name);
    orderedPm('MC-OPEN-FAR', '2026-12-10', 'OPEN', $this->pic->name);
    orderedPm('MC-MISSED-2', '2026-12-25', 'MISSED', $this->pic->name);
    orderedPm('MC-FIN-NEW', '2026-12-20', 'FINISHED', $this->pic->name);
    orderedPm('MC-OPEN-1', '2026-12-22', 'OPEN', $this->pic->name);
    orderedPm('MC-RUNNING', '2026-12-01', 'IN_PROGRESS', $this->pic->name);
});

test('PIC sees in progress first, then open and missed nearest to today, then finished newest first', function () {
    $this->actingAs($this->pic)
        ->get(route('pm-schedules.index'))
        ->assertOk()
        ->assertSeeInOrder(['MC-RUNNING', 'MC-OPEN-1', 'MC-MISSED-2', 'MC-OPEN-FAR', 'MC-FIN-NEW', 'MC-FIN-OLD']);
});

test('admin keeps plan date ascending', function () {
    $this->actingAs(User::factory()->admin()->create())
        ->get(route('pm-schedules.index'))
        ->assertOk()
        ->assertSeeInOrder(['MC-FIN-OLD', 'MC-RUNNING', 'MC-OPEN-FAR', 'MC-FIN-NEW', 'MC-OPEN-1', 'MC-MISSED-2']);
});
