<?php

namespace App\Http\Controllers;

use App\Models\GearboxRecord;
use App\Services\GearboxReportQuery;
use Carbon\Carbon;
use Illuminate\Http\Request;

class GearboxReportController extends Controller
{
    public function index(Request $request, GearboxReportQuery $report)
    {
        $user = $request->user();

        $filters = [
            'search' => trim((string) $request->input('search', '')),
            'year' => $request->filled('year') ? (int) $request->input('year') : null,
            'months' => collect((array) $request->input('month', []))
                ->map(fn ($m) => (int) $m)
                ->filter(fn ($m) => $m >= 1 && $m <= 12)
                ->values()
                ->all(),
            'machine_type' => $request->input('machine_type') ?: null,
        ];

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

        $oldest = $report->rows()->min('action_date');
        $newest = $report->rows()->max('action_date');

        return view('reports.gearbox.index', [
            'records' => $records,
            'canCreate' => GearboxRecord::canBeCreatedBy($user),
            'hasFilters' => $filters['search'] !== '' || $filters['year'] || $filters['months'] || $filters['machine_type'],
            'search' => $filters['search'],
            'selectedYear' => $filters['year'],
            'selectedMonths' => $filters['months'],
            'selectedMachineType' => $filters['machine_type'],
            'years' => $oldest ? range(Carbon::parse($newest)->year, Carbon::parse($oldest)->year) : [],
            'machineTypes' => $report->rows()->whereNotNull('machine_type')->distinct()->orderBy('machine_type')->pluck('machine_type'),
        ]);
    }
}
