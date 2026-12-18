<?php

use App\Models\Machine;
use App\Models\MachineChecklist;
use App\Models\PMChecklist;
use App\Models\PMSchedule;
use App\Models\User;
use Carbon\Carbon;

function exportMachine(string $area = 'WWD'): Machine
{
    return Machine::create([
        'machine_number' => 'MC-'.uniqid(),
        'area' => $area,
        'machine_type' => 'NDE',
        'status' => 'ACTIVE',
    ]);
}

function exportSchedule(Machine $machine, array $overrides = []): PMSchedule
{
    return PMSchedule::create(array_merge([
        'machine_id' => $machine->id,
        'machine_number' => $machine->machine_number,
        'machine_type' => $machine->machine_type,
        'area' => $machine->area,
        'order_number' => 'ORD-'.uniqid(),
        'plan_date' => '2026-12-01',
        'plan_month' => 'December',
        'plan_year' => '2026',
        'due_date' => '2026-12-15',
        'status' => 'OPEN',
    ], $overrides));
}

/** @return array{clean: MachineChecklist, replace: MachineChecklist} */
function exportChecklistItems(string $type = 'NDE'): array
{
    return [
        'clean' => MachineChecklist::create([
            'machine_type' => $type, 'section' => 'Motor', 'checklist_item' => 'Clean motor fan',
            'section_order' => 1, 'item_order' => 1, 'maintenance_type' => 'clean',
        ]),
        'replace' => MachineChecklist::create([
            'machine_type' => $type, 'section' => 'Belt', 'checklist_item' => 'Drive belt',
            'section_order' => 2, 'item_order' => 1, 'maintenance_type' => 'replace',
        ]),
    ];
}

function decodedPdf($response): string
{
    return base64_decode($response->json('content'));
}

test('admin downloads a filled checklist pdf', function () {
    $items = exportChecklistItems();
    $pm = exportSchedule(exportMachine(), ['order_number' => 'ORD-77']);
    PMChecklist::create(['pm_schedule_id' => $pm->id, 'machine_checklist_id' => $items['clean']->id, 'clean' => 'YES', 'check' => 'YES', 'remarks' => 'Dusty']);

    $response = $this->actingAs(User::factory()->admin()->create())
        ->get(route('pm-schedules.checklist-pdf', $pm))
        ->assertOk()
        ->assertJsonStructure(['filename', 'content']);

    expect(decodedPdf($response))->toStartWith('%PDF')
        ->and($response->json('filename'))->toBe("Checklist_{$pm->machine_number}_ORD-77_2026-12-01.pdf");
});

test('the pdf view ticks saved actions and greys out actions an item does not have', function () {
    $items = exportChecklistItems();
    $results = collect([
        $items['clean']->id => new PMChecklist(['clean' => 'YES', 'check' => 'NO', 'remarks' => 'Dusty']),
    ]);

    $html = view('pm-schedules.checklist-pdf', [
        'items' => MachineChecklist::orderBy('section_order')->get(),
        'results' => $results,
        'header' => ['Machine Number' => 'MC-1', 'Machine Type' => 'NDE'],
        'blank' => false,
        'generatedAt' => '17-12-2026 10:00',
    ])->render();

    // Clean item: clean ticked, check empty, lubrication greyed, replace empty.
    // Replace item: clean/check/lubrication greyed, replace box required.
    expect(substr_count($html, '&#10003;</span>'))->toBe(1)
        ->and(substr_count($html, 'class="action na"'))->toBe(4)
        ->and($html)->toContain('box required')
        ->and($html)->toContain('Dusty')
        ->and($html)->toContain('Motor')
        ->and($html)->toContain('Belt');
});

test('blank form downloads for a machine type and rejects an unknown one', function () {
    exportChecklistItems();
    $admin = User::factory()->admin()->create();

    $response = $this->actingAs($admin)
        ->getJson(route('machine-checklists.export.blank', ['machine_type' => 'NDE']))
        ->assertOk();
    expect(decodedPdf($response))->toStartWith('%PDF')
        ->and($response->json('filename'))->toBe('Checklist_Blank_NDE.pdf');

    $this->actingAs($admin)
        ->getJson(route('machine-checklists.export.blank', ['machine_type' => 'NOPE']))
        ->assertNotFound();
});

test('PIC and supervisor cannot use any export route', function () {
    exportChecklistItems();
    $pm = exportSchedule(exportMachine());

    foreach ([User::factory()->pic()->forArea('WWD')->create(), User::factory()->supervisor()->create()] as $user) {
        $this->actingAs($user)->get(route('machine-checklists.export'))->assertForbidden();
        $this->actingAs($user)->get(route('machine-checklists.export.blank', ['machine_type' => 'NDE']))->assertForbidden();
        $this->actingAs($user)->get(route('pm-schedules.checklist-pdf', $pm))->assertForbidden();
    }
});

test('koordinator cannot export a PM from another area', function () {
    exportChecklistItems();
    $pm = exportSchedule(exportMachine('BUL'));

    $this->actingAs(User::factory()->koordinator()->forArea('WWD')->create())
        ->get(route('pm-schedules.checklist-pdf', $pm))
        ->assertForbidden();
});

test('export page lists only PMs with a saved checklist in the koordinator area', function () {
    $items = exportChecklistItems();
    $withChecklist = exportSchedule(exportMachine(), ['order_number' => 'ORD-HAS']);
    exportSchedule(exportMachine(), ['order_number' => 'ORD-EMPTY']);
    $otherArea = exportSchedule(exportMachine('BUL'), ['order_number' => 'ORD-BUL']);
    foreach ([$withChecklist, $otherArea] as $pm) {
        PMChecklist::create(['pm_schedule_id' => $pm->id, 'machine_checklist_id' => $items['clean']->id, 'clean' => 'YES']);
    }

    $this->actingAs(User::factory()->koordinator()->forArea('WWD')->create())
        ->get(route('machine-checklists.export'))
        ->assertOk()
        ->assertSee('ORD-HAS')
        ->assertDontSee('ORD-EMPTY')
        ->assertDontSee('ORD-BUL')
        ->assertSee('Download blank form')
        ->assertSee(route('machine-checklists.export'));
});

test('checklist page export button is only for admin and koordinator', function () {
    exportChecklistItems();
    $pic = User::factory()->pic()->forArea('WWD')->create();
    $pm = exportSchedule(exportMachine(), ['pic' => $pic->name]);

    $this->actingAs(User::factory()->koordinator()->forArea('WWD')->create())
        ->get(route('pm-schedules.checklist', $pm))
        ->assertOk()
        ->assertSee('Export checklist');

    $this->actingAs($pic)
        ->get(route('pm-schedules.checklist', $pm))
        ->assertOk()
        ->assertDontSee('Export checklist');
});

test('machine checklist master shows the export tab to admin and koordinator only', function () {
    $exportUrl = route('machine-checklists.export');

    $this->actingAs(User::factory()->koordinator()->forArea('WWD')->create())
        ->get(route('machine-checklists.index'))
        ->assertOk()
        ->assertSee('Export PDF')
        ->assertSee($exportUrl);

    $this->actingAs(User::factory()->supervisor()->create())
        ->get(route('machine-checklists.index'))
        ->assertOk()
        ->assertDontSee('Export PDF')
        ->assertDontSee($exportUrl);
});

test('export tab keeps the checklist menu active and is no longer under reports', function () {
    $this->actingAs(User::factory()->admin()->create())
        ->get(route('machine-checklists.export'))
        ->assertOk()
        ->assertSee('Checklist items')
        ->assertDontSee('PM Checklist Export');
});
