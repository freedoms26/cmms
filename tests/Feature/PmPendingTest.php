<?php

use App\Models\Machine;
use App\Models\MachineChecklist;
use App\Models\PMChecklist;
use App\Models\PmPendingItem;
use App\Models\PmPendingKeyword;
use App\Models\PMSchedule;
use App\Models\Sparepart;
use App\Models\User;
use App\Services\PmPendingRemarks;

function pendingPm(array $overrides = [], string $area = 'WWD'): PMSchedule
{
    $machine = Machine::create([
        'machine_number' => 'MC-'.uniqid(),
        'area' => $area,
        'machine_type' => 'NDE',
        'status' => 'ACTIVE',
    ]);

    return PMSchedule::create(array_merge([
        'machine_id' => $machine->id,
        'machine_number' => $machine->machine_number,
        'machine_type' => 'NDE',
        'area' => $area,
        'order_number' => 'ORD-'.uniqid(),
        'plan_date' => now()->subDays(10)->toDateString(),
        'plan_month' => 'December',
        'plan_year' => '2026',
        'due_date' => now()->toDateString(),
        'actual_date' => now()->subDays(5)->toDateString(),
        'pic' => 'Budi',
        'status' => 'FINISHED',
    ], $overrides));
}

function pendingChecklistItem(): MachineChecklist
{
    return MachineChecklist::create([
        'machine_type' => 'NDE', 'section' => 'Belt', 'checklist_item' => 'Drive belt',
        'section_order' => 1, 'item_order' => 1, 'maintenance_type' => 'replace',
    ]);
}

test('keyword matching respects word boundaries', function () {
    $remarks = new PmPendingRemarks;

    expect($remarks->matches('Ring kapstan tunggu PR'))->toBeTrue()
        ->and($remarks->matches('PR123 sudah diajukan'))->toBeTrue()
        ->and($remarks->matches('Belt belum diganti'))->toBeTrue()
        ->and($remarks->matches('Ganti part di next  PM'))->toBeTrue()
        ->and($remarks->matches('Press roll problem solved'))->toBeFalse()
        ->and($remarks->matches('All OK'))->toBeFalse()
        ->and($remarks->matches(null))->toBeFalse();
});

test('review lists matching PM and checklist remarks of finished PMs only', function () {
    $item = pendingChecklistItem();
    $pm = pendingPm(['remarks' => 'Bearing tunggu PR']);
    PMChecklist::create(['pm_schedule_id' => $pm->id, 'machine_checklist_id' => $item->id, 'replace' => 'YES', 'remarks' => 'Belt belum diganti']);
    pendingPm(['remarks' => 'Press roll problem solved']);
    pendingPm(['remarks' => 'Seal tunggu PR', 'status' => 'IN_PROGRESS']);

    $this->actingAs(User::factory()->admin()->create())
        ->get(route('pm-pending.index'))
        ->assertOk()
        ->assertSee('Bearing', false)
        ->assertSee('Belt', false)
        ->assertSee('Drive belt')
        ->assertDontSee('Press roll')
        ->assertDontSee('Seal');
});

test('tracking a remark moves it from review to tracked, and keeps it after the checklist is saved again', function () {
    $item = pendingChecklistItem();
    $pm = pendingPm(['remarks' => 'Done']);
    PMChecklist::create(['pm_schedule_id' => $pm->id, 'machine_checklist_id' => $item->id, 'replace' => 'YES', 'remarks' => 'Belt belum diganti']);
    $part = Sparepart::create(['material_number' => 'MAT-1', 'description' => 'V-belt A42', 'status' => 'ACTIVE']);
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->post(route('pm-pending.track', $pm), [
        'machine_checklist_id' => $item->id,
        'description' => 'Ganti V-belt',
        'status' => 'PR_SUBMITTED',
        'pr_number' => 'PR-889',
        'sparepart_id' => $part->id,
        'qty' => 2,
    ])->assertRedirect()->assertSessionHas('success');

    $tracked = PmPendingItem::sole();
    expect($tracked)
        ->source_key->toBe('checklist:'.$item->id)
        ->remark_snapshot->toBe('Belt belum diganti')
        ->area->toBe('WWD')
        ->pr_submitted_at->not->toBeNull()
        ->closed_at->toBeNull();

    $this->actingAs($admin)->get(route('pm-pending.index'))->assertDontSee('Belt belum diganti');
    $this->actingAs($admin)->get(route('pm-pending.index', ['tab' => 'tracked']))->assertSee('PR-889')->assertSee('Ganti V-belt');

    // Saving the checklist again recreates pm_checklists rows; the item must stay.
    PMChecklist::where('pm_schedule_id', $pm->id)->delete();
    PMChecklist::create(['pm_schedule_id' => $pm->id, 'machine_checklist_id' => $item->id, 'replace' => 'YES', 'remarks' => 'Belt belum diganti']);

    expect(PmPendingItem::count())->toBe(1);
    $this->actingAs($admin)->get(route('pm-pending.index'))->assertDontSee('Belt belum diganti');
});

test('a PR number is required once the PR is submitted', function () {
    $pm = pendingPm(['remarks' => 'Bearing tunggu PR']);

    $this->actingAs(User::factory()->admin()->create())
        ->post(route('pm-pending.track', $pm), ['description' => 'Bearing', 'status' => 'PR_SUBMITTED'])
        ->assertSessionHasErrors('pr_number');

    expect(PmPendingItem::count())->toBe(0);
});

test('status changes stamp dates, done closes, reopen returns to the last stage', function () {
    $pm = pendingPm(['remarks' => 'Bearing tunggu PR']);
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin)->post(route('pm-pending.track', $pm), ['description' => 'Bearing', 'status' => 'OPEN']);
    $item = PmPendingItem::sole();

    $this->actingAs($admin)->put(route('pm-pending.update', $item), ['description' => 'Bearing', 'status' => 'PART_RECEIVED', 'pr_number' => 'PR-1']);
    $item->refresh();
    expect($item->pr_submitted_at)->not->toBeNull()
        ->and($item->part_received_at)->not->toBeNull();

    $this->actingAs($admin)->put(route('pm-pending.update', $item), ['description' => 'Bearing', 'status' => 'DONE', 'pr_number' => 'PR-1']);
    $item->refresh();
    expect($item->closed_at)->not->toBeNull()
        ->and($item->closed_by)->toBe($admin->id);

    $this->actingAs($admin)->post(route('pm-pending.reopen', $item))->assertRedirect();
    expect($item->fresh())
        ->status->toBe(PmPendingItem::STATUS_PART_RECEIVED)
        ->closed_at->toBeNull();
});

test('ignoring hides a remark, and taking it back returns it to review', function () {
    $pm = pendingPm(['remarks' => 'Bearing tunggu PR']);
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->post(route('pm-pending.ignore', $pm))->assertRedirect();
    $item = PmPendingItem::sole();
    expect($item->status)->toBe(PmPendingItem::STATUS_IGNORED)
        ->and($item->closed_at)->not->toBeNull();
    $this->actingAs($admin)->get(route('pm-pending.index'))->assertDontSee('Bearing');

    $this->actingAs($admin)->post(route('pm-pending.reopen', $item))->assertRedirect();
    expect(PmPendingItem::count())->toBe(0);
    $this->actingAs($admin)->get(route('pm-pending.index'))->assertSee('Bearing', false);
});

test('a remark cannot be tracked twice', function () {
    $pm = pendingPm(['remarks' => 'Bearing tunggu PR']);
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->post(route('pm-pending.track', $pm), ['description' => 'Bearing', 'status' => 'OPEN']);
    $this->actingAs($admin)->post(route('pm-pending.track', $pm), ['description' => 'Bearing', 'status' => 'OPEN'])
        ->assertSessionHasErrors('remark');

    expect(PmPendingItem::count())->toBe(1);
});

test('koordinator manages only their own area and sees only its remarks', function () {
    $own = pendingPm(['remarks' => 'Seal WWD tunggu PR'], 'WWD');
    $other = pendingPm(['remarks' => 'Seal BUL tunggu PR'], 'BUL');
    $koordinator = User::factory()->koordinator()->forArea('WWD')->create();

    $this->actingAs($koordinator)->get(route('pm-pending.index'))
        ->assertSee('Seal WWD', false)
        ->assertDontSee('Seal BUL');

    $this->actingAs($koordinator)->post(route('pm-pending.track', $other), ['description' => 'x', 'status' => 'OPEN'])->assertForbidden();
    $this->actingAs($koordinator)->post(route('pm-pending.track', $own), ['description' => 'x', 'status' => 'OPEN'])->assertRedirect();

    expect(PmPendingItem::pluck('area')->all())->toBe(['WWD']);
});

test('PIC and supervisor can view but not write', function () {
    $pm = pendingPm(['remarks' => 'Bearing tunggu PR']);
    $item = PmPendingItem::create([
        'pm_schedule_id' => $pm->id, 'source_key' => 'pm', 'area' => 'WWD', 'machine_number' => $pm->machine_number,
        'remark_snapshot' => 'Bearing tunggu PR', 'description' => 'Bearing', 'status' => 'OPEN',
    ]);

    foreach ([User::factory()->pic()->forArea('WWD')->create(), User::factory()->supervisor()->create()] as $user) {
        $this->actingAs($user)->get(route('pm-pending.index', ['tab' => 'tracked']))->assertOk()->assertSee('Bearing')->assertDontSee('Update status');
        $this->actingAs($user)->post(route('pm-pending.track', $pm), ['description' => 'x', 'status' => 'OPEN'])->assertForbidden();
        $this->actingAs($user)->post(route('pm-pending.ignore', $pm))->assertForbidden();
        $this->actingAs($user)->put(route('pm-pending.update', $item), ['description' => 'x', 'status' => 'DONE'])->assertForbidden();
        $this->actingAs($user)->post(route('pm-pending.reopen', $item))->assertForbidden();
    }

    expect($item->fresh()->status)->toBe('OPEN');
});

test('a PM that is not finished cannot be tracked', function () {
    $pm = pendingPm(['remarks' => 'Bearing tunggu PR', 'status' => 'IN_PROGRESS']);

    $this->actingAs(User::factory()->admin()->create())
        ->post(route('pm-pending.track', $pm), ['description' => 'x', 'status' => 'OPEN'])
        ->assertNotFound();
});

test('tracked tab and closed tab show their empty states', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->get(route('pm-pending.index', ['tab' => 'tracked']))->assertSee('Nothing is being tracked');
    $this->actingAs($admin)->get(route('pm-pending.index', ['tab' => 'closed']))->assertSee('No closed items');
    $this->actingAs($admin)->get(route('pm-pending.index'))->assertSee('No remarks to review');
});

test('sidebar shows PM Pending', function () {
    $this->actingAs(User::factory()->admin()->create())
        ->get(route('pm-pending.index'))
        ->assertSee(route('pm-pending.index'), false)
        ->assertSee('PM Pending');
});

test('admin and koordinator add a keyword and matching remarks show up on review', function (string $role) {
    $user = $role === User::ROLE_KOORDINATOR
        ? User::factory()->koordinator()->forArea('WWD')->create()
        : User::factory()->admin()->create();
    pendingPm(['remarks' => 'Seal bocor, order sparepart']);

    $this->actingAs($user)->get(route('pm-pending.index'))->assertDontSee('Seal bocor');

    $this->actingAs($user)
        ->post(route('pm-pending.keywords.store'), ['keyword' => '  Order   Sparepart '])
        ->assertRedirect()
        ->assertSessionHas('success');

    expect(PmPendingKeyword::where('keyword', 'order sparepart')->value('created_by'))->toBe($user->id);
    $this->actingAs($user)->get(route('pm-pending.index'))->assertSee('Seal bocor', false);
})->with([User::ROLE_ADMIN, User::ROLE_KOORDINATOR]);

test('a keyword must be new, plain words, and at least two characters', function () {
    $admin = User::factory()->admin()->create();

    foreach (['PR', 'x', 'tunggu!', str_repeat('a', 41)] as $bad) {
        $this->actingAs($admin)->post(route('pm-pending.keywords.store'), ['keyword' => $bad])->assertSessionHasErrors('keyword');
    }

    expect(PmPendingKeyword::count())->toBe(10);
});

test('removing a keyword drops its remarks from review but keeps tracked items', function () {
    $admin = User::factory()->admin()->create();
    $listed = pendingPm(['remarks' => 'Bearing tunggu PR']);
    $tracked = pendingPm(['remarks' => 'Seal tunggu']);
    $this->actingAs($admin)->post(route('pm-pending.track', $tracked), ['description' => 'Seal', 'status' => 'OPEN']);

    foreach (['tunggu', 'pr'] as $word) {
        $this->actingAs($admin)->delete(route('pm-pending.keywords.destroy', PmPendingKeyword::where('keyword', $word)->sole()))->assertRedirect();
    }

    $this->actingAs($admin)->get(route('pm-pending.index'))->assertDontSee('Bearing');
    expect(PmPendingItem::count())->toBe(1);
});

test('with no keywords the review tab says so instead of listing remarks', function () {
    PmPendingKeyword::query()->delete();
    pendingPm(['remarks' => 'Bearing tunggu PR']);

    $this->actingAs(User::factory()->admin()->create())
        ->get(route('pm-pending.index'))
        ->assertSee('No keywords set')
        ->assertDontSee('Bearing tunggu');
});

test('PIC and supervisor see the keyword list but cannot change it', function () {
    $keyword = PmPendingKeyword::where('keyword', 'pr')->sole();

    foreach ([User::factory()->pic()->forArea('WWD')->create(), User::factory()->supervisor()->create()] as $user) {
        $this->actingAs($user)->get(route('pm-pending.index', ['tab' => 'keywords']))
            ->assertOk()->assertSee('pm berikutnya')->assertDontSee('Add keyword');
        $this->actingAs($user)->post(route('pm-pending.keywords.store'), ['keyword' => 'rusak'])->assertForbidden();
        $this->actingAs($user)->delete(route('pm-pending.keywords.destroy', $keyword))->assertForbidden();
    }

    expect(PmPendingKeyword::count())->toBe(10);
});
