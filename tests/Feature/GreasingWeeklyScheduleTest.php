<?php

use App\Http\Controllers\GreasingScheduleController;
use App\Models\Area;
use App\Models\Greasing;
use App\Models\GreasingFinding;
use App\Models\GreasingItem;
use App\Models\GreasingPoint;
use App\Models\Group;
use App\Models\Machine;
use App\Models\User;
use App\Services\Greasing\GreasingScheduleGenerator;
use App\Services\Greasing\GreasingScheduleImporter;
use App\Services\Greasing\GreasingWorkbookReader;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;

/** The real "draft jadwal greasing 2027.xlsx", read into the grid GreasingWorkbookReader returns. */
function greasingFixtureGrid(): array
{
    return json_decode(file_get_contents(base_path('tests/Fixtures/greasing-schedule-2027.json')), true);
}

function greasingArea(string $name): Area
{
    return Area::firstOrCreate(['name' => $name], ['slug' => strtolower($name), 'is_active' => true]);
}

/** Groups named the way the Group master writes them, not the way the form does ("Bul 9"). */
function makeGreasingFormGroups(): void
{
    foreach (range(1, 16) as $n) {
        Group::create(['name' => sprintf('BUL %02d', $n), 'area_id' => greasingArea('BUL')->id]);
    }

    foreach (range(1, 4) as $n) {
        Group::create(['name' => sprintf('WWD %02d', $n), 'area_id' => greasingArea('WWD')->id]);
    }
}

function makeGreasingPoint(Group $group, array $attributes = []): GreasingPoint
{
    return GreasingPoint::create(array_merge([
        'group_id' => $group->id,
        'machine_type' => 'BF OLD',
        'part_name' => 'Part '.uniqid(),
        'interval_weeks' => 4,
        'amount' => '3',
        'method' => 'Nipple',
        'lubricant_type' => 'Mobil 28',
        'is_active' => true,
    ], $attributes));
}

function greasingWeeklyJob(Group $group, int $year, int $week): ?Greasing
{
    return Greasing::weekly()->where('group_id', $group->id)->where('year', $year)->where('week', $week)->first();
}

// ---------------------------------------------------------------- import

test('importing the 2027 form loads every group block with its planned weeks', function () {
    makeGreasingFormGroups();

    $result = app(GreasingScheduleImporter::class)->import(greasingFixtureGrid());

    expect($result['year'])->toBe(2027)
        ->and($result['groups'])->toHaveCount(20)
        ->and($result['missing_groups'])->toBe([])
        ->and($result['errors'])->toBe([]);

    $bul01 = Group::where('name', 'BUL 01')->first();
    $torsion = GreasingPoint::where('group_id', $bul01->id)->where('machine_type', 'BF OLD')->where('part_name', 'Torsionshaft')->first();

    expect($torsion->interval_weeks)->toBe(4)
        ->and($torsion->amount)->toBe('3')
        ->and($torsion->method)->toBe('Nipple')
        ->and($torsion->lubricant_type)->toBe('Mobil 28')
        ->and($torsion->machine_range)->toBe('1001-1016, 2001-2016')
        ->and($torsion->start_week)->toBe(1)
        ->and($torsion->weeks()->where('year', 2027)->orderBy('week')->pluck('week')->all())
        ->toBe([1, 5, 9, 13, 17, 21, 25, 29, 33, 37, 41, 45, 49]);
});

test('a grey part with no yellow week is imported as inactive', function () {
    makeGreasingFormGroups();
    app(GreasingScheduleImporter::class)->import(greasingFixtureGrid());

    $cradle = GreasingPoint::whereRelation('group', 'name', 'BUL 01')->where('part_name', 'Cradle')->first();
    $mainshaft = GreasingPoint::whereRelation('group', 'name', 'BUL 01')->where('part_name', 'Mainshaft')->first();

    expect($cradle->is_active)->toBeFalse()
        ->and($cradle->weeks()->count())->toBe(0)
        ->and($mainshaft->is_active)->toBeTrue();
});

test('"Bul 9" on the form matches the group named BUL 09', function () {
    expect(GreasingScheduleImporter::groupKey('Bul 9'))->toBe(GreasingScheduleImporter::groupKey('BUL 09'))
        ->and(GreasingScheduleImporter::groupKey('bul-01'))->toBe(GreasingScheduleImporter::groupKey('Bul 01'))
        ->and(GreasingScheduleImporter::groupKey('WWD 01'))->not->toBe(GreasingScheduleImporter::groupKey('BUL 01'));
});

test('amounts keep their written form: 1.5 and 3+5', function () {
    makeGreasingFormGroups();
    app(GreasingScheduleImporter::class)->import(greasingFixtureGrid());

    $wwd04 = Group::where('name', 'WWD 04')->first();

    expect(GreasingPoint::where('group_id', $wwd04->id)->where('machine_type', 'SHUIXING')->where('part_name', 'Capstan 1')->value('amount'))->toBe('3+5')
        ->and(GreasingPoint::whereRelation('group', 'name', 'BUL 01')->where('part_name', 'Falsetwister')->value('amount'))->toBe('1.5');
});

test('groups missing from the Group master are reported and skipped', function () {
    Group::create(['name' => 'BUL 01', 'area_id' => greasingArea('BUL')->id]);

    $result = app(GreasingScheduleImporter::class)->import(greasingFixtureGrid());

    expect($result['groups'])->toBe(['BUL 01'])
        ->and($result['missing_groups'])->toHaveCount(19)
        ->and($result['missing_groups'])->toContain('WWD 04', 'Bul 9');
});

test('import creates one weekly job per group per planned week, with a line per due part', function () {
    makeGreasingFormGroups();
    $result = app(GreasingScheduleImporter::class)->import(greasingFixtureGrid());

    $bul01 = Group::where('name', 'BUL 01')->first();
    $week1 = greasingWeeklyJob($bul01, 2027, 1);

    expect($result['jobs_created'])->toBeGreaterThan(0)
        ->and($week1->plan_date->toDateString())->toBe('2027-01-04')
        ->and($week1->due_date->toDateString())->toBe('2027-01-10')
        ->and($week1->status)->toBe('OPEN')
        ->and($week1->cycle)->toBe('W01')
        ->and($week1->items()->pluck('part_name')->sort()->values()->all())->toBe(['Falsetwister', 'Torsionshaft']);
});

test('importing the same file twice changes nothing', function () {
    makeGreasingFormGroups();
    $importer = app(GreasingScheduleImporter::class);
    $importer->import(greasingFixtureGrid());

    $counts = [GreasingPoint::count(), Greasing::count(), GreasingItem::count()];
    $second = $importer->import(greasingFixtureGrid());

    expect([GreasingPoint::count(), Greasing::count(), GreasingItem::count()])->toBe($counts)
        ->and($second['created'])->toBe(0)
        ->and($second['jobs_created'])->toBe(0);
});

test('without a year in the title the form year is used, and with neither the import stops', function () {
    makeGreasingFormGroups();
    $grid = greasingFixtureGrid();
    unset($grid[2]); // the "SCHEDULE GREASING BUL & WWD 2027" title row

    $importer = app(GreasingScheduleImporter::class);

    expect($importer->import($grid)['errors'][0])->toContain('Year not found')
        ->and(GreasingPoint::count())->toBe(0)
        ->and($importer->import($grid, 2028)['year'])->toBe(2028);
});

test('the reader turns the real workbook into exactly the fixture grid', function () {
    $grid = app(GreasingWorkbookReader::class)->read(base_path('tests/Fixtures/greasing-schedule-2027.xlsx'));

    expect($grid)->toEqual(greasingFixtureGrid())
        ->and($grid[11]['values'][3])->toBe('Bul 01')
        ->and(in_array(6, $grid[13]['filled'], true))->toBeTrue()
        // Cradle: no yellow in the week columns (K = 11 onward), part cell greyed.
        ->and(array_filter($grid[13]['yellow'], fn ($col) => $col >= 11))->toBe([]);
});

test('uploading the draft .xlsx on Greasing Points imports the whole form', function () {
    makeGreasingFormGroups();
    $admin = User::factory()->create(roleAttributes('ADMIN'));
    $file = new UploadedFile(base_path('tests/Fixtures/greasing-schedule-2027.xlsx'), 'draft jadwal greasing 2027.xlsx', null, null, true);

    $this->actingAs($admin)
        ->post(route('greasing-points.import'), ['file' => $file])
        ->assertRedirect(route('greasing-points.index'))
        ->assertSessionHas('greasing_point_import', fn ($r) => $r['year'] === 2027
            && count($r['groups']) === 20
            && $r['created'] === 186
            && $r['inactive'] === 19
            && $r['weeks'] === 1101
            && $r['jobs_created'] === 293
            && $r['errors'] === []);
});

test('a file that is not a workbook gives a readable error', function () {
    $admin = User::factory()->create(roleAttributes('ADMIN'));
    $file = UploadedFile::fake()->createWithContent('schedule.xlsx', 'not a zip');

    $this->actingAs($admin)
        ->from(route('greasing-points.index'))
        ->post(route('greasing-points.import'), ['file' => $file])
        ->assertSessionHasErrors(['file' => 'The file could not be read as an Excel workbook.']);
});

// ---------------------------------------------------------------- generator

test('ISO weeks: plan is Monday and due is Sunday', function () {
    [$plan, $due] = Greasing::weekBounds(2027, 1);
    [$plan53, $due53] = Greasing::weekBounds(2026, 53);

    expect($plan->toDateString())->toBe('2027-01-04')
        ->and($due->toDateString())->toBe('2027-01-10')
        ->and(Greasing::weeksInYear(2026))->toBe(53)
        ->and(Greasing::weeksInYear(2027))->toBe(52)
        ->and($plan53->toDateString())->toBe('2026-12-28')
        ->and($due53->toDateString())->toBe('2027-01-03');
});

test('fill from interval plans start week, start + interval, ... to the end of the year', function () {
    $point = makeGreasingPoint(Group::create(['name' => 'G1']), ['interval_weeks' => 12, 'start_week' => 3]);

    expect($point->fillWeeksFromInterval(2027))->toBe([3, 15, 27, 39, 51]);
});

test('removing a planned week drops the open line but never a done one', function () {
    $group = Group::create(['name' => 'G1']);
    $a = makeGreasingPoint($group, ['part_name' => 'Mainshaft']);
    $b = makeGreasingPoint($group, ['part_name' => 'Cradle']);
    $a->weeks()->create(['year' => 2027, 'week' => 5]);
    $b->weeks()->create(['year' => 2027, 'week' => 5]);

    $generator = app(GreasingScheduleGenerator::class);
    $generator->generate(2027);
    $job = greasingWeeklyJob($group, 2027, 5);
    $job->items()->where('greasing_point_id', $a->id)->update(['is_done' => true, 'action_date' => '2027-02-01']);

    $a->weeks()->delete();
    $b->weeks()->delete();
    $generator->generate(2027);

    expect($job->fresh()->items()->pluck('part_name')->all())->toBe(['Mainshaft']);
});

test('a job left with nothing planned and never started is removed', function () {
    $group = Group::create(['name' => 'G1']);
    $point = makeGreasingPoint($group);
    $point->weeks()->create(['year' => 2027, 'week' => 8]);

    $generator = app(GreasingScheduleGenerator::class);
    $generator->generate(2027);
    expect(greasingWeeklyJob($group, 2027, 8))->not->toBeNull();

    $point->weeks()->delete();
    $generator->generate(2027);

    expect(greasingWeeklyJob($group, 2027, 8))->toBeNull();
});

test('inactive points get no checklist line', function () {
    $group = Group::create(['name' => 'G1']);
    makeGreasingPoint($group, ['part_name' => 'Cradle', 'is_active' => false])->weeks()->create(['year' => 2027, 'week' => 2]);

    app(GreasingScheduleGenerator::class)->generate(2027);

    expect(greasingWeeklyJob($group, 2027, 2))->toBeNull();
});

// ---------------------------------------------------------------- execute

function greasingWeeklyJobFor(User $pic, string $area = 'WWD'): Greasing
{
    $group = Group::create(['name' => $area.' '.uniqid(), 'area_id' => greasingArea($area)->id]);
    makeGreasingPoint($group, ['part_name' => 'Mainshaft'])->weeks()->create(['year' => 2027, 'week' => 10]);
    makeGreasingPoint($group, ['part_name' => 'Cradle'])->weeks()->create(['year' => 2027, 'week' => 10]);
    app(GreasingScheduleGenerator::class)->generate(2027);

    $job = greasingWeeklyJob($group, 2027, 10);
    $job->update(['pic' => $pic->name]);

    return $job;
}

function greasingChecklistPayload(Greasing $job, array $dates): array
{
    $items = [];

    foreach ($job->items()->orderBy('id')->get() as $i => $item) {
        $date = $dates[$i] ?? null;
        $items[$item->id] = ['done' => $date ? '1' : '0', 'action_date' => $date];
    }

    return ['items' => $items];
}

test('ticking some parts keeps the job OPEN', function () {
    $pic = User::factory()->create(roleAttributes('PIC WWD'));
    $job = greasingWeeklyJobFor($pic);

    $this->actingAs($pic)
        ->post(route('greasing-schedules.execute.store', $job), greasingChecklistPayload($job, ['2027-03-09']))
        ->assertRedirect(GreasingScheduleController::panelUrl($job));

    expect($job->fresh()->status)->toBe('OPEN')
        ->and($job->fresh()->action_date)->toBeNull()
        ->and($job->items()->where('is_done', true)->count())->toBe(1);
});

test('every part done by Sunday finishes the job on time', function () {
    $pic = User::factory()->create(roleAttributes('PIC WWD'));
    $job = greasingWeeklyJobFor($pic);

    $this->actingAs($pic)->post(route('greasing-schedules.execute.store', $job), greasingChecklistPayload($job, ['2027-03-08', '2027-03-14']));

    expect($job->fresh()->status)->toBe('FINISH ON TIME')
        ->and($job->fresh()->action_date->toDateString())->toBe('2027-03-14');
});

test('a part done after Sunday finishes the job late', function () {
    $pic = User::factory()->create(roleAttributes('PIC WWD'));
    $job = greasingWeeklyJobFor($pic);

    $this->actingAs($pic)->post(route('greasing-schedules.execute.store', $job), greasingChecklistPayload($job, ['2027-03-08', '2027-03-15']));

    expect($job->fresh()->status)->toBe('FINISH');
});

test('a ticked part needs an action date', function () {
    $pic = User::factory()->create(roleAttributes('PIC WWD'));
    $job = greasingWeeklyJobFor($pic);
    $item = $job->items()->first();

    $this->actingAs($pic)
        ->from(GreasingScheduleController::panelUrl($job))
        ->post(route('greasing-schedules.execute.store', $job), ['items' => [$item->id => ['done' => '1', 'action_date' => '']]])
        ->assertSessionHasErrors("items.{$item->id}.action_date");

    expect($item->fresh()->is_done)->toBeFalse();
});

test('a PIC cannot execute a job assigned to someone else or in another area', function () {
    $owner = User::factory()->create(roleAttributes('PIC WWD'));
    $other = User::factory()->create(roleAttributes('PIC WWD'));
    $bulPic = User::factory()->create(roleAttributes('PIC BUL'));
    $job = greasingWeeklyJobFor($owner);

    $this->actingAs($other)->post(route('greasing-schedules.execute.store', $job), greasingChecklistPayload($job, ['2027-03-08']))->assertForbidden();
    $this->actingAs($bulPic)->post(route('greasing-schedules.execute.store', $job), greasingChecklistPayload($job, ['2027-03-08']))->assertForbidden();
});

test('clicking a week opens its panel with the checklist, START and the findings form', function () {
    $pic = User::factory()->create(roleAttributes('PIC WWD'));
    $job = greasingWeeklyJobFor($pic);
    Machine::create(['machine_number' => 'M-'.uniqid(), 'group_id' => $job->group_id, 'area' => 'WWD', 'machine_type' => 'NDE SW']);

    $this->actingAs($pic)->get(GreasingScheduleController::panelUrl($job))
        ->assertOk()
        ->assertSee('id="week-panel"', false)
        ->assertSee('Mainshaft')
        ->assertSee('Cradle')
        ->assertSee('Start date &amp; time', false)
        ->assertSee('Save checklist')
        ->assertSee('Add finding');
});

test('another PIC sees the week panel read-only', function () {
    $owner = User::factory()->create(roleAttributes('PIC WWD'));
    $other = User::factory()->create(roleAttributes('PIC WWD'));
    $job = greasingWeeklyJobFor($owner);

    $this->actingAs($other)->get(GreasingScheduleController::panelUrl($job))
        ->assertOk()
        ->assertSee('Mainshaft')
        ->assertDontSee('Save checklist')
        ->assertDontSee('Add finding')
        ->assertDontSee('Start date &amp; time', false);
});

test('the old execute URLs land on the grid with the week panel open', function () {
    $pic = User::factory()->create(roleAttributes('PIC WWD'));
    $job = greasingWeeklyJobFor($pic);

    $this->actingAs($pic)->get(route('greasing-schedules.execute', $job))
        ->assertRedirect(GreasingScheduleController::panelUrl($job));
    $this->actingAs($pic)->get(route('greasings.execute', $job))
        ->assertRedirect(GreasingScheduleController::panelUrl($job));
});

test('the panel of a job from another group or year is not opened', function () {
    $pic = User::factory()->create(roleAttributes('PIC WWD'));
    $job = greasingWeeklyJobFor($pic);
    $otherGroup = Group::create(['name' => 'WWD X'.uniqid(), 'area_id' => greasingArea('WWD')->id]);

    $this->actingAs($pic)->get(route('greasing-schedules.index', ['year' => 2027, 'group_id' => $otherGroup->id, 'job' => $job->id]))
        ->assertOk()
        ->assertDontSee('id="week-panel"', false);
});

test('a finding added on a weekly job shows on Greasing Findings until it is closed', function () {
    $pic = User::factory()->create(roleAttributes('PIC WWD'));
    $job = greasingWeeklyJobFor($pic);
    $machine = Machine::create(['machine_number' => 'M-'.uniqid(), 'group_id' => $job->group_id, 'area' => 'WWD', 'machine_type' => 'NDE SW']);

    $this->actingAs($pic)->post(route('greasings.findings.store', $job), [
        'machine_id' => $machine->id,
        'finding_area' => 'Mainshaft',
        'remarks' => 'Nipple broken',
    ])->assertRedirect();

    $this->actingAs($pic)->get(route('greasing-findings.index'))->assertOk()->assertSee('Nipple broken');

    $finding = $job->findings()->first();
    $this->actingAs($pic)->patch(route('greasings.findings.update', [$job, $finding]), ['action' => 'Nipple replaced']);

    $this->actingAs($pic)->get(route('greasing-findings.index'))->assertDontSee('Nipple broken');
    $this->actingAs($pic)->get(route('greasing-findings.index', ['status' => 'COMPLETED']))->assertSee('Nipple broken');
});

test('a typed machine number finds a machine of the group or of its area, case and spaces ignored', function () {
    $pic = User::factory()->create(roleAttributes('PIC WWD'));
    $job = greasingWeeklyJobFor($pic);
    $own = Machine::create(['machine_number' => 'WS-01', 'group_id' => $job->group_id, 'area' => 'WWD', 'machine_type' => 'NDE SW']);
    $otherGroup = Group::create(['name' => 'WWD other '.uniqid(), 'area_id' => greasingArea('WWD')->id]);
    $sameArea = Machine::create(['machine_number' => 'WS-77', 'group_id' => $otherGroup->id, 'area' => 'WWD', 'machine_type' => 'NDE SW']);

    $this->actingAs($pic)->post(route('greasings.findings.store', $job), [
        'machine_number' => ' ws-01 ', 'finding_area' => 'Mainshaft', 'remarks' => 'Nipple broken',
    ])->assertSessionHasNoErrors();
    $this->actingAs($pic)->post(route('greasings.findings.store', $job), [
        'machine_number' => 'WS-77', 'finding_area' => 'Cradle', 'remarks' => 'Leaking',
    ])->assertSessionHasNoErrors();

    expect($job->findings()->orderBy('id')->pluck('machine_id')->all())->toBe([$own->id, $sameArea->id]);
});

test('a typed machine number outside the area is refused', function () {
    $pic = User::factory()->create(roleAttributes('PIC WWD'));
    $job = greasingWeeklyJobFor($pic);
    $bulGroup = Group::create(['name' => 'BUL '.uniqid(), 'area_id' => greasingArea('BUL')->id]);
    Machine::create(['machine_number' => 'BL-01', 'group_id' => $bulGroup->id, 'area' => 'BUL', 'machine_type' => 'NDE SW']);

    foreach (['BL-01', 'NOPE-99'] as $number) {
        $this->actingAs($pic)->post(route('greasings.findings.store', $job), [
            'machine_number' => $number, 'finding_area' => 'Mainshaft', 'remarks' => 'x',
        ])->assertSessionHasErrors('machine_number');
    }

    expect($job->findings()->count())->toBe(0);
});

test('the week panel offers the group machines as suggestions for a typed machine number', function () {
    $pic = User::factory()->create(roleAttributes('PIC WWD'));
    $job = greasingWeeklyJobFor($pic);
    Machine::create(['machine_number' => 'WS-01', 'group_id' => $job->group_id, 'area' => 'WWD', 'machine_type' => 'NDE SW']);

    $this->actingAs($pic)->get(GreasingScheduleController::panelUrl($job))
        ->assertOk()
        ->assertSee('name="machine_number"', false)
        ->assertSee('list="finding-machines"', false)
        ->assertSee('<option value="WS-01">', false);
});

// ---------------------------------------------------------------- plan grid

test('a coordinator adds and removes a planned week from the grid', function () {
    $koordinator = User::factory()->create(roleAttributes('KOORDINATOR WWD'));
    $group = Group::create(['name' => 'WWD 09', 'area_id' => greasingArea('WWD')->id]);
    $point = makeGreasingPoint($group);

    $this->actingAs($koordinator)
        ->post(route('greasing-schedules.toggle-week'), ['cell' => "{$point->id}-7", 'year' => 2027])
        ->assertRedirect();

    expect(greasingWeeklyJob($group, 2027, 7)?->items()->count())->toBe(1);

    $this->actingAs($koordinator)->post(route('greasing-schedules.toggle-week'), ['cell' => "{$point->id}-7", 'year' => 2027]);

    expect(greasingWeeklyJob($group, 2027, 7))->toBeNull();
});

test('a PIC or a coordinator of another area cannot change the plan', function () {
    $group = Group::create(['name' => 'WWD 09', 'area_id' => greasingArea('WWD')->id]);
    $point = makeGreasingPoint($group);

    $this->actingAs(User::factory()->create(roleAttributes('PIC WWD')))
        ->post(route('greasing-schedules.toggle-week'), ['cell' => "{$point->id}-7", 'year' => 2027])
        ->assertForbidden();

    $this->actingAs(User::factory()->create(roleAttributes('KOORDINATOR BUL')))
        ->post(route('greasing-schedules.toggle-week'), ['cell' => "{$point->id}-7", 'year' => 2027])
        ->assertForbidden();

    expect($point->weeks()->count())->toBe(0);
});

test('the plan grid renders for the imported form', function () {
    Carbon::setTestNow('2027-03-10 08:00:00');
    makeGreasingFormGroups();
    app(GreasingScheduleImporter::class)->import(greasingFixtureGrid());
    $admin = User::factory()->create(roleAttributes('ADMIN'));
    $bul01 = Group::where('name', 'BUL 01')->first();

    $this->actingAs($admin)->get(route('greasing-schedules.index', ['year' => 2027, 'group_id' => $bul01->id]))
        ->assertOk()
        ->assertSee('Torsionshaft')
        ->assertSee('Inactive')
        ->assertSee('Torsionshaft, week 49: planned, not done yet', false)
        ->assertSee('Torsionshaft, week 5: overdue', false)
        ->assertSee('Torsionshaft, week 6: not planned', false);

    $job = greasingWeeklyJob($bul01, 2027, 49);
    $this->actingAs($admin)->get(route('greasing-schedules.index', ['year' => 2027, 'group_id' => $bul01->id]))
        ->assertSee('Edit plan')
        ->assertSee('job='.$job->id, false)
        ->assertDontSee('Remove from plan');

    $this->actingAs($admin)->get(route('greasing-schedules.index', ['year' => 2027, 'group_id' => $bul01->id, 'edit' => 1]))
        ->assertSee('Done editing')
        ->assertSee('Torsionshaft, week 49: planned, not done yet. Remove from plan', false)
        ->assertSee('Torsionshaft, week 6: not planned. Add to plan', false);

    Carbon::setTestNow();
});

test('a PIC sees neither Edit plan nor toggle buttons', function () {
    $pic = User::factory()->create(roleAttributes('PIC WWD'));
    $job = greasingWeeklyJobFor($pic);

    $this->actingAs($pic)->get(route('greasing-schedules.index', ['year' => 2027, 'group_id' => $job->group_id, 'edit' => 1]))
        ->assertOk()
        ->assertSee('job='.$job->id, false)
        ->assertDontSee('Edit plan')
        ->assertDontSee('Remove from plan');
});

// ---------------------------------------------------------------- default PIC

test('new weekly jobs get the group default PIC', function () {
    $group = Group::create(['name' => 'WWD 11', 'area_id' => greasingArea('WWD')->id, 'greasing_pic' => 'BUDI']);
    makeGreasingPoint($group)->weeks()->create(['year' => 2027, 'week' => 3]);

    app(GreasingScheduleGenerator::class)->generate(2027);

    expect(greasingWeeklyJob($group, 2027, 3)->pic)->toBe('BUDI');
});

test('changing the default PIC moves open, unstarted weeks but keeps manual and started ones', function () {
    $koordinator = User::factory()->create(roleAttributes('KOORDINATOR WWD'));
    $budi = User::factory()->create([...roleAttributes('PIC WWD'), 'name' => 'BUDI']);
    $andi = User::factory()->create([...roleAttributes('PIC WWD'), 'name' => 'ANDI']);
    User::factory()->create([...roleAttributes('PIC WWD'), 'name' => 'CICI']);
    $group = Group::create(['name' => 'WWD 12', 'area_id' => greasingArea('WWD')->id, 'greasing_pic' => 'BUDI']);
    $point = makeGreasingPoint($group);
    foreach ([3, 4, 5, 6] as $w) {
        $point->weeks()->create(['year' => 2027, 'week' => $w]);
    }
    app(GreasingScheduleGenerator::class)->generate(2027);
    greasingWeeklyJob($group, 2027, 4)->update(['pic' => 'CICI']);
    greasingWeeklyJob($group, 2027, 5)->update(['start_time' => '2027-01-25 08:00:00']);
    greasingWeeklyJob($group, 2027, 6)->update(['pic' => null]);

    $this->actingAs($koordinator)
        ->postJson(route('greasing-schedules.group-pic'), ['group_id' => $group->id, 'pic' => $andi->name])
        ->assertOk()
        ->assertJson(['success' => true, 'updated' => 2]);

    expect($group->fresh()->greasing_pic)->toBe('ANDI')
        ->and(greasingWeeklyJob($group, 2027, 3)->pic)->toBe('ANDI')
        ->and(greasingWeeklyJob($group, 2027, 4)->pic)->toBe('CICI')
        ->and(greasingWeeklyJob($group, 2027, 5)->pic)->toBe('BUDI')
        ->and(greasingWeeklyJob($group, 2027, 6)->pic)->toBe('ANDI');
});

test('the default PIC is refused for a PIC, another area coordinator and a PIC outside the area', function () {
    $group = Group::create(['name' => 'WWD 13', 'area_id' => greasingArea('WWD')->id]);
    $bulPic = User::factory()->create([...roleAttributes('PIC BUL'), 'name' => 'DODI']);
    $url = route('greasing-schedules.group-pic');

    $this->actingAs(User::factory()->create(roleAttributes('PIC WWD')))
        ->postJson($url, ['group_id' => $group->id, 'pic' => 'X'])->assertForbidden();
    $this->actingAs(User::factory()->create(roleAttributes('KOORDINATOR BUL')))
        ->postJson($url, ['group_id' => $group->id, 'pic' => $bulPic->name])->assertForbidden();
    $this->actingAs(User::factory()->create(roleAttributes('KOORDINATOR WWD')))
        ->postJson($url, ['group_id' => $group->id, 'pic' => $bulPic->name])->assertStatus(422);

    expect($group->fresh()->greasing_pic)->toBeNull();
});

test('a PIC opens on the group they are default PIC of', function () {
    $pic = User::factory()->create([...roleAttributes('PIC WWD'), 'name' => 'EKO']);
    Group::create(['name' => 'WWD 01', 'area_id' => greasingArea('WWD')->id]);
    $mine = Group::create(['name' => 'WWD 02', 'area_id' => greasingArea('WWD')->id, 'greasing_pic' => 'EKO']);
    makeGreasingPoint($mine, ['part_name' => 'Eko part']);

    $this->actingAs($pic)->get(route('greasing-schedules.index', ['year' => 2027]))
        ->assertOk()
        ->assertSee('Eko part');
});

// ---------------------------------------------------------------- Greasing Old

test('Greasing Old lists only per-date schedules and sends weekly jobs to the new execute page', function () {
    $admin = User::factory()->create(roleAttributes('ADMIN'));
    $pic = User::factory()->create(roleAttributes('PIC WWD'));
    $weekly = greasingWeeklyJobFor($pic);
    $legacy = Greasing::create([
        'group_id' => $weekly->group_id,
        'order_number' => 'WO-LEGACY-1',
        'cycle' => '4W',
        'plan_date' => '2026-08-01',
        'due_date' => Greasing::calculateDueDate('2026-08-01'),
        'status' => 'OPEN',
    ]);

    $this->actingAs($admin)->get(route('greasings.index'))
        ->assertOk()
        ->assertSee('Greasing Old')
        ->assertSee('WO-LEGACY-1')
        ->assertDontSee('W10');

    $this->actingAs($pic)->get(route('greasings.execute', $weekly))
        ->assertRedirect(GreasingScheduleController::panelUrl($weekly));

    $this->actingAs($pic)->post(route('greasings.execute.store', $weekly), ['action_date' => '2027-03-08'])
        ->assertNotFound();

    $this->actingAs($admin)->get(route('greasings.edit', $weekly))->assertNotFound();

    expect($legacy->fresh()->week)->toBeNull();
});

// ---------------------------------------------------------------- Greasing Points

test('a coordinator adds a point and generates its plan from the interval', function () {
    $koordinator = User::factory()->create(roleAttributes('KOORDINATOR BUL'));
    $group = Group::create(['name' => 'BUL 20', 'area_id' => greasingArea('BUL')->id]);

    $this->actingAs($koordinator)->post(route('greasing-points.store'), [
        'group_id' => $group->id,
        'machine_type' => 'BF OLD',
        'part_name' => 'Mainshaft',
        'interval_weeks' => 12,
        'start_week' => 2,
        'amount' => '9',
        'method' => 'Nipple',
        'lubricant_type' => 'Mobil 28',
        'is_active' => '1',
    ])->assertRedirect();

    $this->actingAs($koordinator)
        ->post(route('greasing-points.generate'), ['year' => 2027, 'group_id' => $group->id])
        ->assertRedirect();

    $point = GreasingPoint::where('part_name', 'Mainshaft')->first();

    expect($point->weeks()->orderBy('week')->pluck('week')->all())->toBe([2, 14, 26, 38, 50])
        ->and(Greasing::weekly()->where('group_id', $group->id)->count())->toBe(5);
});

test('the same part twice for one type of one group is refused', function () {
    $koordinator = User::factory()->create(roleAttributes('KOORDINATOR BUL'));
    $group = Group::create(['name' => 'BUL 20', 'area_id' => greasingArea('BUL')->id]);
    makeGreasingPoint($group, ['part_name' => 'Mainshaft']);

    $this->actingAs($koordinator)->post(route('greasing-points.store'), [
        'group_id' => $group->id,
        'machine_type' => 'BF OLD',
        'part_name' => 'Mainshaft',
        'interval_weeks' => 12,
    ])->assertSessionHasErrors('part_name');
});

test('a supervisor sees Greasing Points but cannot change them', function () {
    $supervisor = User::factory()->create(['role' => User::ROLE_SUPERVISOR]);
    $group = Group::create(['name' => 'BUL 20']);
    makeGreasingPoint($group, ['part_name' => 'Mainshaft']);

    $this->actingAs($supervisor)->get(route('greasing-points.index'))->assertOk()->assertSee('Mainshaft')->assertDontSee('Add point');
    $this->actingAs($supervisor)->post(route('greasing-points.generate'), ['year' => 2027])->assertForbidden();
});

test('a group with greasing points cannot be deleted', function () {
    $admin = User::factory()->create(roleAttributes('ADMIN'));
    $group = Group::create(['name' => 'BUL 20']);
    makeGreasingPoint($group);

    $this->actingAs($admin)->delete(route('groups.destroy', $group));

    expect(Group::find($group->id))->not->toBeNull();
});

// ---------------------------------------------------------------- Generate continues the cycle

function greasingPlannedWeeks(GreasingPoint $point, int $year): array
{
    return $point->weeks()->where('year', $year)->orderBy('week')->pluck('week')->all();
}

function greasingPlanWeeks(GreasingPoint $point, int $year, array $weeks): void
{
    foreach ($weeks as $week) {
        $point->weeks()->create(['year' => $year, 'week' => $week]);
    }
}

test('generating the next year continues each cycle from the last planned week', function () {
    $group = Group::create(['name' => 'BUL 30', 'area_id' => greasingArea('BUL')->id]);
    $twelve = makeGreasingPoint($group, ['interval_weeks' => 12, 'start_week' => 3]);
    $four = makeGreasingPoint($group, ['interval_weeks' => 4, 'start_week' => 1]);
    greasingPlanWeeks($twelve, 2027, [3, 15, 27, 39, 51]);
    greasingPlanWeeks($four, 2027, range(1, 49, 4));

    // 2027 has 52 ISO weeks: 51 + 12 = 2028 W11; 49 + 4 = 2028 W1.
    expect($twelve->fillWeeksFromInterval(2028))->toBe([11, 23, 35, 47])
        ->and($four->fillWeeksFromInterval(2028))->toBe(range(1, 49, 4));
});

test('a week moved on the plan grid shifts the next year', function () {
    $group = Group::create(['name' => 'BUL 31', 'area_id' => greasingArea('BUL')->id]);
    $point = makeGreasingPoint($group, ['interval_weeks' => 12, 'start_week' => 3]);
    greasingPlanWeeks($point, 2027, [3, 15, 27, 39, 50]);

    expect($point->fillWeeksFromInterval(2028))->toBe([10, 22, 34, 46]);
});

test('a skipped year still continues the cycle', function () {
    $group = Group::create(['name' => 'BUL 32', 'area_id' => greasingArea('BUL')->id]);
    $point = makeGreasingPoint($group, ['interval_weeks' => 12, 'start_week' => 3]);
    greasingPlanWeeks($point, 2027, [3, 15, 27, 39, 51]);

    // 2028 would be 11, 23, 35, 47 (52 weeks), so 2029 starts at 47 + 12 - 52 = 7.
    expect($point->fillWeeksFromInterval(2029))->toBe([7, 19, 31, 43]);
});

test('an interval longer than what is left of the year plans one week', function () {
    $group = Group::create(['name' => 'BUL 34', 'area_id' => greasingArea('BUL')->id]);
    $point = makeGreasingPoint($group, ['interval_weeks' => 12, 'start_week' => 50]);

    expect($point->fillWeeksFromInterval(2027))->toBe([50]);

    $point->update(['interval_weeks' => 52]);

    // 2027 W50 + 52 weeks = 2028 W50: one week, no error.
    expect($point->fillWeeksFromInterval(2028))->toBe([50]);
});

test('a point with no earlier plan starts at its start week', function () {
    $group = Group::create(['name' => 'BUL 33', 'area_id' => greasingArea('BUL')->id]);
    $point = makeGreasingPoint($group, ['interval_weeks' => 12, 'start_week' => 2]);

    expect($point->fillWeeksFromInterval(2028))->toBe([2, 14, 26, 38, 50])
        ->and(makeGreasingPoint($group, ['start_week' => null])->fillWeeksFromInterval(2028))->toBe([]);
});

test('Generate plans the next year from the imported form, points without a start week included', function () {
    makeGreasingFormGroups();
    app(GreasingScheduleImporter::class)->import(greasingFixtureGrid());
    $bul01 = Group::where('name', 'BUL 01')->first();
    $torsion = GreasingPoint::where('group_id', $bul01->id)->where('part_name', 'Torsionshaft')->first();
    $torsion->update(['start_week' => null]);

    $this->actingAs(User::factory()->create(roleAttributes('ADMIN')))
        ->post(route('greasing-points.generate'), ['year' => 2028, 'group_id' => $bul01->id])
        ->assertRedirect();

    expect(greasingPlannedWeeks($torsion, 2028))->toBe(range(1, 49, 4))
        ->and(greasingWeeklyJob($bul01, 2028, 1))->not->toBeNull()
        ->and(greasingPlannedWeeks($torsion, 2027))->toBe(range(1, 49, 4));
});

// ---------------------------------------------------------------- tabs and Full Schedule

test('Schedule, Full Schedule and Findings are tabs of the one Greasing menu', function () {
    $admin = User::factory()->create(roleAttributes('ADMIN'));

    foreach (['greasing-schedules.index', 'greasing-schedules.full', 'greasing-findings.index'] as $routeName) {
        $this->actingAs($admin)->get(route($routeName))
            ->assertOk()
            ->assertSee('aria-label="Greasing"', false)
            ->assertSee('Full Schedule')
            ->assertSee('>Findings</a>', false)
            ->assertDontSee('Greasing Findings');
    }
});

test('Full Schedule shows every visible group in one grid, cells open the week panel', function () {
    Carbon::setTestNow('2027-03-10 08:00:00');
    makeGreasingFormGroups();
    app(GreasingScheduleImporter::class)->import(greasingFixtureGrid());
    $bul01 = Group::where('name', 'BUL 01')->first();
    $job = greasingWeeklyJob($bul01, 2027, 49);

    $response = $this->actingAs(User::factory()->create(roleAttributes('ADMIN')))
        ->get(route('greasing-schedules.full'))
        ->assertOk()
        ->assertSee('Full schedule 2027')
        ->assertSee('BUL 01, Torsionshaft, week 49: planned, not done yet. Open week 49', false)
        ->assertSee('job='.$job->id, false);

    foreach (Group::whereHas('greasingPoints')->pluck('name') as $name) {
        $response->assertSee($name);
    }

    $this->actingAs(User::factory()->create(roleAttributes('KOORDINATOR BUL')))
        ->get(route('greasing-schedules.full'))
        ->assertSee('BUL 01')
        ->assertDontSee('WWD 01');

    Carbon::setTestNow();
});

test('a supervisor opens Full Schedule; a year without a plan shows the empty state', function () {
    $supervisor = User::factory()->create(['role' => User::ROLE_SUPERVISOR]);

    $this->actingAs($supervisor)->get(route('greasing-schedules.full', ['year' => 2026]))
        ->assertOk()
        ->assertSee('No greasing plan yet.');
});

// ---------------------------------------------------------------- Greasing Report

test('a weekly job and its finding count on the Greasing Report', function () {
    $admin = User::factory()->create(roleAttributes('ADMIN'));
    $pic = User::factory()->create(roleAttributes('PIC WWD'));
    $job = greasingWeeklyJobFor($pic);
    $machine = Machine::create(['machine_number' => 'M-'.uniqid(), 'group_id' => $job->group_id, 'area' => 'WWD', 'machine_type' => 'NDE SW']);

    $this->actingAs($pic)->post(route('greasing-schedules.execute.store', $job), greasingChecklistPayload($job, ['2027-03-09', '2027-03-10']));
    $this->actingAs($pic)->post(route('greasings.findings.store', $job), ['machine_id' => $machine->id, 'finding_area' => 'Mainshaft', 'remarks' => 'Seal worn']);

    $response = $this->actingAs($admin)->get(route('reports.greasing', ['period_type' => 'yearly', 'year' => 2027]))
        ->assertOk()
        ->assertSee('W10 · 2027')
        ->assertSee('Seal worn');

    expect($response->viewData('kpi'))->toMatchArray(['total' => 1, 'finish_on_time' => 1, 'closing_percent' => 100.0])
        ->and($response->viewData('findingSummary')['total'])->toBe(1)
        ->and($response->viewData('findingSummary')['top_area']->label)->toBe(GreasingFinding::normalizeFindingArea('Mainshaft'));
});

test('Full Schedule offers zoom out, zoom in and fit to screen', function () {
    makeGreasingFormGroups();
    app(GreasingScheduleImporter::class)->import(greasingFixtureGrid());

    $this->actingAs(User::factory()->create(roleAttributes('ADMIN')))
        ->get(route('greasing-schedules.full', ['year' => 2027]))
        ->assertOk()
        ->assertSee('aria-label="Zoom out"', false)
        ->assertSee('aria-label="Zoom in"', false)
        ->assertSee('Fit to screen');
});
