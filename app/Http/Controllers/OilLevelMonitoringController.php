<?php

namespace App\Http\Controllers;

use App\Models\Machine;
use App\Models\User;
use App\Services\OilLevelAnalyticsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\View\View;

class OilLevelMonitoringController extends Controller
{
    public function __construct(
        private readonly OilLevelAnalyticsService $analytics,
    ) {}

    public function index(Request $request): View
    {
        $overview = $this->resolveOverview($request);
        $refreshOptions = config('oil_monitoring.refresh_options', []);
        $selectedRefresh = $this->resolveRefreshSeconds($request, $refreshOptions);

        return view('oil-level-monitoring.index', [
            'overview' => $overview,
            'paginator' => $overview['paginator'],
            'refreshOptions' => $refreshOptions,
            'selectedRefresh' => $selectedRefresh,
        ]);
    }

    public function overviewData(Request $request): JsonResponse
    {
        $overview = $this->resolveOverview($request);
        /** @var LengthAwarePaginator<int, array<string, mixed>> $paginator */
        $paginator = $overview['paginator'];

        return response()->json([
            'selected_area' => $overview['selected_area'],
            'offline_timeout_minutes' => $overview['offline_timeout_minutes'],
            'summary' => $overview['summary'],
            'items' => $paginator->items(),
            'pagination' => [
                'total' => $paginator->total(),
                'per_page' => $paginator->perPage(),
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'from' => $paginator->firstItem(),
                'to' => $paginator->lastItem(),
            ],
        ]);
    }

    public function show(Request $request, Machine $machine): View
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->hasArea($machine->area), 403, 'Unauthorized');

        $period = $request->string('period')->trim()->toString() ?: '24h';
        $interval = $request->string('interval')->trim()->toString() ?: 'raw';
        $refreshOptions = config('oil_monitoring.refresh_options', []);
        $refresh = $this->resolveRefreshSeconds($request, $refreshOptions);

        $detail = $this->analytics->buildMachineDetail($machine, $period, $interval);

        return view('oil-level-monitoring.show', [
            'detail' => $detail,
            'periods' => config('oil_monitoring.periods', []),
            'intervals' => config('oil_monitoring.intervals', []),
            'refreshOptions' => $refreshOptions,
            'selectedRefresh' => $refresh,
        ]);
    }

    public function data(Request $request, Machine $machine): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->hasArea($machine->area), 403, 'Unauthorized');

        $period = $request->string('period')->trim()->toString() ?: '24h';
        $interval = $request->string('interval')->trim()->toString() ?: 'raw';

        return response()->json(
            $this->analytics->buildMachineDetail($machine, $period, $interval)
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function resolveOverview(Request $request): array
    {
        /** @var User $user */
        $user = $request->user();

        $rangeFromRaw = $request->query('range_from');
        $rangeToRaw = $request->query('range_to');

        return $this->analytics->buildOverviewData($user, [
            'area' => is_string($request->query('area')) ? $request->query('area') : null,
            'machine_type' => is_string($request->query('machine_type')) ? $request->query('machine_type') : null,
            'range_from' => is_numeric($rangeFromRaw) ? (int) $rangeFromRaw : null,
            'range_to' => is_numeric($rangeToRaw) ? (int) $rangeToRaw : null,
            'status' => is_string($request->query('status')) ? $request->query('status') : null,
            'search' => is_string($request->query('search')) ? $request->query('search') : null,
            'page' => max(1, (int) $request->integer('page', 1)),
        ]);
    }

    /**
     * @param  array<int, string>  $refreshOptions
     */
    private function resolveRefreshSeconds(Request $request, array $refreshOptions): int
    {
        $default = (int) config('oil_monitoring.default_refresh_seconds', 10);
        $refresh = (int) $request->integer('refresh', $default);

        return array_key_exists($refresh, $refreshOptions) ? $refresh : $default;
    }
}
