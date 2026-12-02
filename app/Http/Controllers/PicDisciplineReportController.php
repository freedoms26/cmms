<?php

namespace App\Http\Controllers;

use App\Exports\PicDisciplineReportExport;
use App\Models\PicDisciplineEntry;
use App\Models\PicDisciplineItemType;
use App\Models\PMSchedule;
use App\Models\User;
use App\Services\PicDisciplineKpiCalculator;
use App\Support\AreaAuthorizationScope;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Quarterly Kedisiplinan PIC report AND manual input, combined into one
 * page: Achieved/Breach/% per PIC per administration item, an overall
 * Average per PIC, and — expanded per item — every underlying PM Schedule
 * instance. Auto items (FILL_PM) show a read-only badge; manual items show
 * an inline date input saved via PicDisciplineEntryController::update()
 * (see resources/views/pic-discipline/entries/partials/entry-cell.blade.php
 * and entry-script.blade.php, reused here). ADMIN/KOORDINATOR full access,
 * SUPERVISOR read-only (via the `reports.` route-name convention in
 * RoleMiddleware), PIC has no access at all (see routes/web.php — this
 * report's route group deliberately excludes PIC, unlike the other
 * reports.* routes).
 */
class PicDisciplineReportController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();

        $year = $request->filled('year') ? (int) $request->input('year') : (int) now()->year;
        $quarter = $request->filled('quarter') ? (int) $request->input('quarter') : (int) ceil(now()->month / 3);
        $area = $user->seesAllAreas() && $user->selectableAreaNames()->contains($request->input('area'))
            ? $request->input('area')
            : null;
        $pic = $request->input('pic') ?: null;

        $itemTypes = PicDisciplineItemType::where('is_active', true)->orderBy('sort_order')->get();

        $entries = $this->filteredEntries($user, $year, $quarter, $area, $pic)->get();

        $pics = $entries->pluck('picUser')->filter()->unique('id')->sortBy('name')->values();

        // [pic_user_id][item_type_id] => entries (oldest due_date first), so
        // each item's expandable detail list reads top-to-bottom chronologically.
        $detail = $entries->groupBy('pic_user_id')
            ->map(fn ($picEntries) => $picEntries->groupBy('item_type_id')
                ->map(fn ($itemEntries) => $itemEntries->sortBy('due_date')->values()));

        return view('reports.pic-discipline.index', [
            'itemTypes' => $itemTypes,
            'pics' => $pics,
            'detail' => $detail,
            'perItem' => PicDisciplineKpiCalculator::perItemByPic($entries),
            'overall' => PicDisciplineKpiCalculator::overallByPic($entries),
            'canEdit' => $user->isAdmin() || $user->isKoordinator(),
            'isAdmin' => $user->seesAllAreas(),
            'years' => $this->availableYears($user, $year),
            'quarters' => [1, 2, 3, 4],
            'areas' => $user->selectableAreaNames(),
            'picOptions' => User::where('role', User::ROLE_PIC)
                ->when(! $user->seesAllAreas(), fn ($q) => $q->where('area_id', $user->area_id))
                ->orderBy('name')
                ->pluck('name'),
            'selectedYear' => $year,
            'selectedQuarter' => $quarter,
            'selectedArea' => $area,
            'selectedPic' => $pic,
        ]);
    }

    public function export(Request $request)
    {
        $user = $request->user();

        $year = $request->filled('year') ? (int) $request->input('year') : (int) now()->year;
        $quarter = $request->filled('quarter') ? (int) $request->input('quarter') : (int) ceil(now()->month / 3);
        $area = $user->seesAllAreas() && $user->selectableAreaNames()->contains($request->input('area'))
            ? $request->input('area')
            : null;
        $pic = $request->input('pic') ?: null;

        $itemTypes = PicDisciplineItemType::where('is_active', true)->orderBy('sort_order')->get();
        $entries = $this->filteredEntries($user, $year, $quarter, $area, $pic)->get();
        $pics = $entries->pluck('picUser')->filter()->unique('id')->sortBy('name')->values();

        return Excel::download(
            new PicDisciplineReportExport(
                $itemTypes,
                $pics,
                PicDisciplineKpiCalculator::perItemByPic($entries),
                PicDisciplineKpiCalculator::overallByPic($entries),
            ),
            'pic-discipline-'.now()->format('Y-m-d_His').'.xlsx'
        );
    }

    /**
     * Filtered by the PM Schedule's actual_date (when the PM was really
     * done), not the entries' own due_date — due_date drifts a few days
     * past actual_date (each item's grace period), so a PM done right at
     * quarter-end could otherwise land in the NEXT quarter here. Filtering
     * on actual_date keeps "Q4 2026" meaning "PMs done in Q4 2026",
     * matching what a PIC/koordinator actually expects from the filter.
     */
    private function filteredEntries(User $user, int $year, int $quarter, ?string $area, ?string $pic)
    {
        [$startMonth, $endMonth] = [$quarter * 3 - 2, $quarter * 3];

        $query = PicDisciplineEntry::query()
            ->visibleToUser($user)
            ->with(['pmSchedule', 'picUser', 'itemType'])
            ->whereHas('pmSchedule', function ($q) use ($year, $startMonth, $endMonth, $area) {
                $q->whereYear('actual_date', $year)
                    ->whereMonth('actual_date', '>=', $startMonth)
                    ->whereMonth('actual_date', '<=', $endMonth);

                if ($area) {
                    $q->where('area', $area);
                }
            });

        if ($pic) {
            $query->whereHas('picUser', fn ($q) => $q->where('name', $pic));
        }

        return $query;
    }

    private function availableYears(User $user, ?int $selectedYear): array
    {
        $scope = AreaAuthorizationScope::apply(
            PMSchedule::query()->whereNotNull('actual_date'),
            $user,
            'area'
        );
        $min = (clone $scope)->min('actual_date');
        $max = (clone $scope)->max('actual_date');

        $years = $min && $max
            ? range((int) Carbon::parse($max)->format('Y'), (int) Carbon::parse($min)->format('Y'))
            : [];

        if ($selectedYear && ! in_array($selectedYear, $years, true)) {
            $years[] = $selectedYear;
        }

        rsort($years);

        return $years ?: [now()->year];
    }
}
