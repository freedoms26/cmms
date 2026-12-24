<?php

namespace App\Http\Controllers;

use App\Models\Greasing;
use App\Models\GreasingItem;
use App\Models\GreasingPoint;
use App\Models\GreasingPointWeek;
use App\Models\Group;
use App\Models\Machine;
use App\Models\User;
use App\Services\Greasing\GreasingScheduleGenerator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Weekly Greasing on one screen: the year's plan grid of one group. Selecting
 * a week opens its job (one group, one ISO week) in a panel to start it,
 * tick the parts, and record findings. ADMIN / KOORDINATOR switch the grid to
 * Edit plan to add or remove weeks.
 *
 * Start and per-week Assign PIC reuse GreasingController's endpoints;
 * findings reuse its finding endpoints.
 */
class GreasingScheduleController extends Controller
{
    public function __construct(private GreasingScheduleGenerator $generator) {}

    public function index(Request $request)
    {
        $user = $request->user();
        $today = now();
        $year = (int) $request->query('year', $today->isoWeekYear);
        $canManage = $user->isAdmin() || $user->isKoordinator();
        $groups = Group::greasingVisibleTo($user)->with('area')->orderBy('name')->get();
        $group = $this->selectedGroup($request, $user, $groups);

        return view('greasing-schedules.index', [
            'year' => $year,
            'years' => $this->yearOptions($year),
            'groups' => $groups,
            'planGroup' => $group,
            'canManage' => $canManage,
            'editing' => $canManage && $request->boolean('edit'),
            'weeksInYear' => Greasing::weeksInYear($year),
            'currentWeek' => $today->isoWeekYear === $year ? $today->isoWeek : null,
            'groupPics' => $group?->area_id ? $this->picsOf($group->area_id) : collect(),
        ] + $this->planData($year, $group) + $this->panelData($request, $user, $year, $group));
    }

    /**
     * Full Schedule: every greasing group the user may see, in one read-only
     * grid for the year. A coloured week opens that job's panel on Schedule.
     */
    public function full(Request $request)
    {
        $user = $request->user();
        $today = now();
        $year = (int) $request->query('year', $today->isoWeekYear);
        $years = $this->yearOptions($year);

        $groups = Group::greasingVisibleTo($user)
            ->whereHas('greasingPoints')
            ->orderBy('name')
            ->get(['id', 'name', 'greasing_pic']);

        $data = $this->gridData($year, $groups->pluck('id')->all());

        return view('greasing-schedules.full', [
            'year' => $year,
            'olderYear' => collect($years)->filter(fn ($y) => $y < $year)->max(),
            'newerYear' => collect($years)->filter(fn ($y) => $y > $year)->min(),
            'groups' => $groups,
            'pointsByGroup' => $data['points']->groupBy('group_id'),
            'cells' => $data['cells'],
            'jobs' => $data['jobs'],
            'canManage' => $user->isAdmin() || $user->isKoordinator(),
            'weeksInYear' => Greasing::weeksInYear($year),
            'currentWeek' => $today->isoWeekYear === $year ? $today->isoWeek : null,
        ]);
    }

    /**
     * Old address of a weekly job. Today's Activity, VME, open findings and
     * greasings.execute still link here; it opens the job's panel on the grid.
     */
    public function execute(Greasing $greasing)
    {
        abort_unless($greasing->isWeekly(), 404);

        return redirect()->to($this->panelUrl($greasing));
    }

    /**
     * Saves the checklist. A ticked item needs its action date; the job's
     * action date and status then follow from the items
     * (Greasing::syncStatusFromItems()) and are never taken from the request.
     */
    public function saveChecklist(Request $request, Greasing $greasing)
    {
        abort_unless($greasing->isWeekly(), 404);
        abort_unless($greasing->isAccessibleBy($request->user()), 403);

        $validated = $request->validate([
            'items' => 'array',
            'items.*.done' => 'nullable|boolean',
            'items.*.action_date' => 'nullable|date|required_if_accepted:items.*.done',
            'job_remarks' => 'nullable|string|max:2000',
        ], [
            'items.*.action_date.required_if_accepted' => 'Fill in the action date of every ticked part.',
        ]);

        DB::transaction(function () use ($greasing, $validated) {
            $input = $validated['items'] ?? [];

            $greasing->items()->get()->each(function (GreasingItem $item) use ($input) {
                $row = $input[$item->id] ?? [];
                $done = (bool) ($row['done'] ?? false);

                $item->update([
                    'is_done' => $done,
                    'action_date' => $done ? $row['action_date'] : null,
                ]);
            });

            $greasing->update(['remarks' => $validated['job_remarks'] ?? null]);
            $greasing->syncStatusFromItems();
        });

        $done = $greasing->items()->where('is_done', true)->count();
        $total = $greasing->items()->count();

        return redirect()
            ->to($this->panelUrl($greasing))
            ->with('success', "Week {$greasing->week} checklist saved: {$done} of {$total} parts done.");
    }

    /**
     * Sets a group's default greasing PIC. Open jobs that have not started
     * and still carry no PIC or the previous default follow the new one;
     * a PIC changed by hand on a week is kept. Called with fetch(), so it
     * answers in JSON.
     */
    public function setGroupPic(Request $request)
    {
        $user = $request->user();
        abort_unless($user->isAdmin() || $user->isKoordinator(), 403);

        $request->validate(['group_id' => 'required|integer']);
        $group = Group::greasingVisibleTo($user)->whereKey($request->integer('group_id'))->first();

        if (! $group) {
            return response()->json(['success' => false, 'message' => 'You cannot set the PIC of this group.'], 403);
        }

        if (! $group->area_id) {
            return response()->json(['success' => false, 'message' => 'This group has no area. Set one on Master > Group first.'], 422);
        }

        $pic = $request->input('pic') ?: null;
        $validator = validator(['pic' => $pic], [
            'pic' => ['nullable', 'string', 'max:255', Rule::exists('users', 'name')
                ->where(fn ($q) => $q->where('role', User::ROLE_PIC)->where('area_id', $group->area_id))],
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => 'Choose a PIC from this group\'s area.'], 422);
        }

        $previous = $group->greasing_pic;
        $group->update(['greasing_pic' => $pic]);

        $updated = Greasing::weekly()
            ->where('group_id', $group->id)
            ->where('status', 'OPEN')
            ->whereNull('start_time')
            ->where(fn ($q) => $q->whereNull('pic')->when($previous, fn ($qq) => $qq->orWhere('pic', $previous)))
            ->update(['pic' => $pic]);

        return response()->json(['success' => true, 'updated' => $updated]);
    }

    /**
     * Adds or removes one planned week of one point (a grid cell in Edit
     * plan), then regenerates that group's jobs for the year.
     */
    public function toggleWeek(Request $request)
    {
        $user = $request->user();
        abort_unless($user->isAdmin() || $user->isKoordinator(), 403);

        // Every grid cell is a submit button of one form: cell = "{point id}-{week}".
        $validated = $request->validate([
            'cell' => ['required', 'regex:/^\d+-\d{1,2}$/'],
            'year' => 'required|integer|min:2000|max:2100',
        ]);

        [$pointId, $week] = array_map('intval', explode('-', $validated['cell']));
        $point = GreasingPoint::findOrFail($pointId);
        abort_unless(Group::greasingVisibleTo($user)->whereKey($point->group_id)->exists(), 403);
        abort_if($week < 1 || $week > Greasing::weeksInYear($validated['year']), 422);

        $existing = GreasingPointWeek::where('greasing_point_id', $point->id)
            ->where('year', $validated['year'])
            ->where('week', $week)
            ->first();

        $existing ? $existing->delete() : $point->weeks()->create(['year' => $validated['year'], 'week' => $week]);
        $this->generator->generate($validated['year'], $point->group_id);

        $message = sprintf('%s · %s: week %d %s.', $point->machine_type, $point->part_name, $week, $existing ? 'removed from the plan' : 'added to the plan');

        return redirect()
            ->to(route('greasing-schedules.index', ['year' => $validated['year'], 'group_id' => $point->group_id, 'edit' => 1]).'#plan-grid')
            ->with('success', $message);
    }

    /** Grid URL of a job with its panel open. */
    public static function panelUrl(Greasing $greasing, ?int $pointId = null): string
    {
        return route('greasing-schedules.index', array_filter([
            'year' => $greasing->year,
            'group_id' => $greasing->group_id,
            'job' => $greasing->id,
            'part' => $pointId,
        ]));
    }

    /** The group asked for; else, for a PIC, the first group they are default PIC of. */
    private function selectedGroup(Request $request, User $user, $groups): ?Group
    {
        if ($request->filled('group_id')) {
            return $groups->firstWhere('id', $request->integer('group_id'));
        }

        return ($user->isPic() ? $groups->firstWhere('greasing_pic', $user->name) : null) ?? $groups->first();
    }

    /**
     * One grid row per point: which weeks are planned and, for those, the
     * state of the matching job item (done / late / open). jobsByWeek lets a
     * cell or week header open that week's job.
     */
    private function planData(int $year, ?Group $group): array
    {
        $data = $this->gridData($year, $group ? [$group->id] : []);

        return [
            'points' => $data['points'],
            'cells' => $data['cells'],
            'jobsByWeek' => $data['jobs'][$group?->id] ?? [],
        ];
    }

    /**
     * Grid data of several groups in three queries: points (with the year's
     * planned weeks), item states as cells[point][week], and job ids as
     * jobs[group][week].
     *
     * @param  list<int>  $groupIds
     */
    private function gridData(int $year, array $groupIds): array
    {
        if ($groupIds === []) {
            return ['points' => collect(), 'cells' => [], 'jobs' => []];
        }

        $points = GreasingPoint::whereIn('group_id', $groupIds)
            ->with(['weeks' => fn ($q) => $q->where('year', $year)])
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $jobs = [];
        $jobIds = [];

        Greasing::weekly()
            ->whereIn('group_id', $groupIds)
            ->where('year', $year)
            ->get(['id', 'group_id', 'week'])
            ->each(function (Greasing $job) use (&$jobs, &$jobIds) {
                $jobs[$job->group_id][$job->week] = $job->id;
                $jobIds[] = $job->id;
            });

        $today = now()->startOfDay();
        $cells = [];

        GreasingItem::query()
            ->whereIn('greasing_id', $jobIds)
            ->whereNotNull('greasing_point_id')
            ->with('greasing:id,week,due_date')
            ->get()
            ->each(function (GreasingItem $item) use (&$cells, $today) {
                $cells[$item->greasing_point_id][$item->greasing->week] = match (true) {
                    $item->is_done => 'done',
                    $item->greasing->due_date->lt($today) => 'late',
                    default => 'open',
                };
            });

        return ['points' => $points, 'cells' => $cells, 'jobs' => $jobs];
    }

    /**
     * The job whose panel is open (?job=), if it belongs to the grid shown.
     * Anyone who can see the grid can read the job; only those
     * Greasing::isAccessibleBy() allows (its PIC, the area's coordinator,
     * admin) get the forms.
     */
    private function panelData(Request $request, User $user, int $year, ?Group $group): array
    {
        $empty = ['panelJob' => null, 'panelCanWork' => false, 'panelPart' => null, 'panelMachines' => collect()];

        if (! $group || ! $request->filled('job')) {
            return $empty;
        }

        $job = Greasing::weekly()
            ->whereKey($request->integer('job'))
            ->where('group_id', $group->id)
            ->where('year', $year)
            ->with([
                'group.area',
                'items' => fn ($q) => $q->orderBy('machine_type')->orderBy('id'),
                'findings' => fn ($q) => $q->with(['machine', 'greasing.group'])->latest('id'),
            ])
            ->first();

        if (! $job) {
            return $empty;
        }

        $canWork = ! $user->isSupervisor() && $job->isAccessibleBy($user);

        return [
            'panelJob' => $job,
            'panelCanWork' => $canWork,
            'panelPart' => $request->integer('part') ?: null,
            'panelMachines' => $canWork
                ? Machine::where('group_id', $group->id)->orderBy('machine_number')->get(['id', 'machine_number'])
                : collect(),
        ];
    }

    private function picsOf(int $areaId)
    {
        return User::where('role', User::ROLE_PIC)->where('area_id', $areaId)->orderBy('name')->get(['id', 'name']);
    }

    /** @return list<int> */
    private function yearOptions(int $selected): array
    {
        return GreasingPointWeek::query()->distinct()->pluck('year')
            ->merge(Greasing::weekly()->distinct()->pluck('year'))
            ->push(now()->isoWeekYear, $selected)
            ->map(fn ($y) => (int) $y)
            ->unique()
            ->sortDesc()
            ->values()
            ->all();
    }
}
