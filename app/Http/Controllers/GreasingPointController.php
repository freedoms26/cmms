<?php

namespace App\Http\Controllers;

use App\Models\GreasingPoint;
use App\Models\Group;
use App\Services\Greasing\GreasingScheduleGenerator;
use App\Services\Greasing\GreasingScheduleImporter;
use App\Services\Greasing\GreasingWorkbookReader;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Throwable;

/**
 * Master list of greasing points (Master > Greasing Points). ADMIN and
 * KOORDINATOR edit; SUPERVISOR only reaches the index (RoleMiddleware).
 */
class GreasingPointController extends Controller
{
    public function __construct(private GreasingScheduleGenerator $generator) {}

    public function index(Request $request)
    {
        $groups = Group::greasingVisibleTo($request->user())->orderBy('name')->get(['id', 'name']);

        $points = GreasingPoint::query()
            ->whereIn('group_id', $groups->pluck('id'))
            ->with('group:id,name')
            ->when($request->filled('group_id'), fn ($q) => $q->where('group_id', $request->group_id))
            ->when($request->filled('search'), fn ($q) => $q->where(fn ($qq) => $qq
                ->where('part_name', 'like', '%'.$request->search.'%')
                ->orWhere('machine_type', 'like', '%'.$request->search.'%')
                ->orWhere('lubricant_type', 'like', '%'.$request->search.'%')))
            ->orderBy('group_id')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->paginate(50)
            ->withQueryString();

        return view('greasing-points.index', [
            'points' => $points,
            'groups' => $groups,
            'defaultYear' => now()->isoWeekYear,
        ]);
    }

    public function create(Request $request)
    {
        return view('greasing-points.form', [
            'point' => new GreasingPoint(['is_active' => true, 'group_id' => $request->query('group_id')]),
            'groups' => Group::greasingVisibleTo($request->user())->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request)
    {
        $validated = $this->validated($request);
        $validated['sort_order'] = (int) GreasingPoint::where('group_id', $validated['group_id'])->max('sort_order') + 1;

        GreasingPoint::create($validated);

        return redirect()
            ->route('greasing-points.index', ['group_id' => $validated['group_id']])
            ->with('success', 'Greasing point added. Plan its weeks on the Greasing plan grid, or with Generate from interval.');
    }

    public function edit(Request $request, GreasingPoint $greasingPoint)
    {
        $this->authorizeGroup($request, $greasingPoint->group_id);

        return view('greasing-points.form', [
            'point' => $greasingPoint,
            'groups' => Group::greasingVisibleTo($request->user())->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function update(Request $request, GreasingPoint $greasingPoint)
    {
        $this->authorizeGroup($request, $greasingPoint->group_id);
        $validated = $this->validated($request, $greasingPoint);
        $oldGroupId = $greasingPoint->group_id;

        $greasingPoint->update($validated);

        // Open checklist items carry a copy of the point; refresh them.
        foreach ($greasingPoint->weeks()->distinct()->pluck('year') as $year) {
            $this->generator->generate((int) $year, $greasingPoint->group_id);

            if ($oldGroupId !== $greasingPoint->group_id) {
                $this->generator->generate((int) $year, $oldGroupId);
            }
        }

        return redirect()
            ->route('greasing-points.index', ['group_id' => $greasingPoint->group_id])
            ->with('success', 'Greasing point updated.');
    }

    public function destroy(Request $request, GreasingPoint $greasingPoint)
    {
        $this->authorizeGroup($request, $greasingPoint->group_id);

        $years = $greasingPoint->weeks()->distinct()->pluck('year');
        $groupId = $greasingPoint->group_id;
        $greasingPoint->delete();

        // Its open checklist items go with it; done ones stay as history.
        foreach ($years as $year) {
            $this->generator->generate((int) $year, $groupId);
        }

        return back()->with('success', 'Greasing point deleted. Parts already done stay in their jobs.');
    }

    public function import(Request $request, GreasingWorkbookReader $reader, GreasingScheduleImporter $importer)
    {
        $request->validate([
            'file' => 'required|file|max:20480|extensions:xlsx',
            'year' => 'nullable|integer|min:2000|max:2100',
        ], [
            'file.extensions' => 'Upload the schedule as an .xlsx file.',
        ]);

        try {
            $grid = $reader->read($request->file('file')->getRealPath());
        } catch (Throwable $e) {
            report($e);

            return back()->withErrors(['file' => 'The file could not be read as an Excel workbook.']);
        }

        $result = $importer->import($grid, $request->integer('year') ?: null);

        return redirect()
            ->route('greasing-points.index')
            ->with('greasing_point_import', $result);
    }

    /**
     * Rebuilds the year's planned weeks from each point's start week and
     * interval, then regenerates the jobs. Points without a start week keep
     * their current plan.
     */
    public function generate(Request $request)
    {
        $validated = $request->validate([
            'year' => 'required|integer|min:2000|max:2100',
            'group_id' => 'nullable|exists:groups,id',
        ]);

        $groupIds = Group::greasingVisibleTo($request->user())
            ->when($validated['group_id'] ?? null, fn ($q, $id) => $q->whereKey($id))
            ->pluck('id');

        $points = GreasingPoint::whereIn('group_id', $groupIds)
            ->where('is_active', true)
            ->where(fn ($q) => $q->whereNotNull('start_week')
                ->orWhereHas('weeks', fn ($w) => $w->where('year', '<', $validated['year'])))
            ->get();

        // All or nothing: a failure part-way must not leave half a year planned.
        $created = DB::transaction(function () use ($points, $groupIds, $validated) {
            $points->each(fn (GreasingPoint $point) => $point->fillWeeksFromInterval($validated['year']));

            return $groupIds->sum(fn ($groupId) => $this->generator->generate($validated['year'], $groupId)['created']);
        });

        return redirect()
            ->route('greasing-points.index', array_filter(['group_id' => $validated['group_id'] ?? null]))
            ->with('success', "{$validated['year']} plan rebuilt for {$points->count()} points; {$created} weekly jobs created.");
    }

    private function validated(Request $request, ?GreasingPoint $point = null): array
    {
        $validated = $request->validate([
            'group_id' => ['required', Rule::exists('groups', 'id')],
            'machine_type' => 'required|string|max:255',
            'machine_range' => 'nullable|string|max:2000',
            'part_name' => [
                'required', 'string', 'max:255',
                Rule::unique('greasing_points', 'part_name')
                    ->where('group_id', $request->input('group_id'))
                    ->where('machine_type', $request->input('machine_type'))
                    ->ignore($point?->id),
            ],
            'interval_weeks' => 'required|integer|min:1|max:52',
            'start_week' => 'nullable|integer|min:1|max:53',
            'amount' => 'nullable|string|max:50',
            'method' => 'nullable|string|max:50',
            'lubricant_type' => 'nullable|string|max:100',
            'is_active' => 'nullable|boolean',
        ], [
            'part_name.unique' => 'This group already has this part for this machine type.',
        ]);

        $this->authorizeGroup($request, (int) $validated['group_id']);
        $validated['is_active'] = $request->boolean('is_active');

        return $validated;
    }

    private function authorizeGroup(Request $request, int $groupId): void
    {
        $user = $request->user();
        abort_unless($user->isAdmin() || $user->isKoordinator(), 403);
        abort_unless(Group::greasingVisibleTo($user)->whereKey($groupId)->exists(), 403);
    }
}
