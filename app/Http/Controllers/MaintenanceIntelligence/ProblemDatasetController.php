<?php

namespace App\Http\Controllers\MaintenanceIntelligence;

use App\Http\Controllers\Controller;
use App\Models\Area;
use App\Models\Machine;
use App\Services\ProblemPredictor\DatasetTable;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Dataset tab of the AI Machine Problem Predictor (ADMIN only, via the route group).
 */
class ProblemDatasetController extends Controller
{
    private const PER_PAGE = 50;

    public function index(Request $request, DatasetTable $table)
    {
        $filters = $this->filters($request);
        $rows = $table->rows($filters);
        // The form marks itself with groups_set, so "nothing ticked" differs from "never submitted".
        $hide = $request->has('groups_set')
            ? array_values(array_diff(array_keys(DatasetTable::groups()), DatasetTable::ALWAYS_SHOWN, (array) $request->query('show', [])))
            : [];

        $columns = array_values(array_filter(DatasetTable::columns(), fn (array $c) => ! in_array($c['group'], $hide, true)));
        $page = LengthAwarePaginator::resolveCurrentPage();
        $paginator = (new LengthAwarePaginator(array_slice($rows, ($page - 1) * self::PER_PAGE, self::PER_PAGE), count($rows), self::PER_PAGE, $page, ['path' => url()->current()]))
            ->withQueryString();

        $dates = array_column($rows, 'start_date');
        $completeness = DatasetTable::completeness($rows);

        return view('maintenance-intelligence.problem-predictor-dataset', [
            'filters' => $filters,
            'hide' => $hide,
            'groups' => DatasetTable::groups(),
            'columns' => $columns,
            'allColumnCount' => count(DatasetTable::columns()),
            'rows' => $paginator,
            'total' => count($rows),
            'completeness' => $completeness,
            'emptyGroups' => array_values(array_map(
                fn (string $key) => DatasetTable::groups()[$key]['label'],
                $rows === [] ? [] : array_keys(array_filter($completeness, fn (array $c) => $c['rows_with_data'] === 0)),
            )),
            'range' => $dates ? [min($dates), max($dates)] : null,
            'types' => count(array_unique(array_column($rows, 'machine_type'))),
            'areas' => Area::orderBy('name')->pluck('name'),
            'machineTypes' => Machine::query()->distinct()->orderBy('machine_type')->pluck('machine_type'),
        ]);
    }

    public function download(Request $request, DatasetTable $table)
    {
        $rows = $table->rows($this->filters($request));
        $keys = array_column(DatasetTable::columns(), 'key');

        return response()->streamDownload(function () use ($rows, $keys) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $keys);

            foreach ($rows as $row) {
                fputcsv($out, array_map(fn (string $key) => DatasetTable::display($row, $key), $keys));
            }

            fclose($out);
        }, 'problem-predictor-dataset-'.now()->toDateString().'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** @return array{area: string, machine_type: string, machine: string, from: string, to: string} */
    private function filters(Request $request): array
    {
        $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
        ]);

        return [
            'area' => $request->string('area')->toString(),
            'machine_type' => $request->string('machine_type')->toString(),
            'machine' => $request->string('machine')->trim()->toString(),
            'from' => $request->string('from')->toString(),
            'to' => $request->string('to')->toString(),
        ];
    }
}
