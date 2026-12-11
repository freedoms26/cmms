<?php

namespace App\Http\Controllers;

use App\Models\GearboxRecord;
use App\Services\GearboxAnalysis;
use App\Services\GearboxReportQuery;
use Carbon\Carbon;
use Illuminate\Http\Request;

class GearboxReportController extends Controller
{
    public function index(Request $request, GearboxReportQuery $report, GearboxAnalysis $analysis)
    {
        $user = $request->user();
        $filters = $this->filters($request);
        // ?tab=dashboard is the tab's old name, kept so saved links still open it.
        $tab = in_array($request->input('tab'), ['analysis', 'dashboard'], true) ? 'analysis' : 'data';

        $oldest = $report->rows()->min('action_date');
        $newest = $report->rows()->max('action_date');

        $shared = [
            'tab' => $tab,
            'canCreate' => GearboxRecord::canBeCreatedBy($user),
            'hasData' => $oldest !== null,
            'hasFilters' => $filters['search'] !== '' || $filters['year'] || $filters['months'] || $filters['machine_type'],
            'search' => $filters['search'],
            'selectedYear' => $filters['year'],
            'selectedMonths' => $filters['months'],
            'selectedMachineType' => $filters['machine_type'],
            'years' => $oldest ? range(Carbon::parse($newest)->year, Carbon::parse($oldest)->year) : [],
            'machineTypes' => $report->rows()->whereNotNull('machine_type')->distinct()->orderBy('machine_type')->pluck('machine_type'),
        ];

        if ($tab === 'analysis') {
            return view('reports.gearbox.index', $shared + ['analysis' => $analysis->build($filters)]);
        }

        $records = $report->rows($filters)
            ->orderByDesc('action_date')
            ->orderBy('source')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        $pageIds = fn (string $source) => collect($records->items())->where('source', $source)->pluck('id')->all();
        $pmProblems = $report->pmProblemText($pageIds(GearboxReportQuery::SOURCE_PM));
        $auditProblems = $report->auditProblemText($pageIds(GearboxReportQuery::SOURCE_AUDIT));

        $records->through(function (object $row) use ($user, $pmProblems, $auditProblems) {
            $isManual = $row->source === GearboxReportQuery::SOURCE_MANUAL;
            $isPm = $row->source === GearboxReportQuery::SOURCE_PM;

            if (! $isManual) {
                $row->problem = ($isPm ? $pmProblems : $auditProblems)->get($row->id);
            }

            $row->action_date = Carbon::parse($row->action_date);
            $row->can_manage = $isManual && GearboxRecord::allowsManaging(
                $user,
                $row->created_by === null ? null : (int) $row->created_by
            );
            $row->can_edit_remarks = $isPm && GearboxRecord::allowsEditingPmRemarks($user, $row->pic);

            return $row;
        });

        return view('reports.gearbox.index', $shared + ['records' => $records]);
    }

    /** @return array{search: string, year: ?int, months: list<int>, machine_type: ?string} */
    private function filters(Request $request): array
    {
        return [
            'search' => trim((string) $request->input('search', '')),
            'year' => $request->filled('year') ? (int) $request->input('year') : null,
            'months' => collect((array) $request->input('month', []))
                ->map(fn ($m) => (int) $m)
                ->filter(fn ($m) => $m >= 1 && $m <= 12)
                ->values()
                ->all(),
            'machine_type' => $request->input('machine_type') ?: null,
        ];
    }
}
