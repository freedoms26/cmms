<?php

namespace App\Http\Controllers;

use App\Services\OilLevelAnalyticsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class OilLevelMonitoringController extends Controller
{
    public function __construct(
        private readonly OilLevelAnalyticsService $analytics,
    ) {}

    public function index(Request $request): View
    {
        $machineNumber = $request->string('machine')->trim()->toString();
        $period = $request->string('period')->trim()->toString() ?: '24h';
        $interval = $request->string('interval')->trim()->toString() ?: 'raw';
        $refresh = (int) $request->integer('refresh', 30);

        $refreshOptions = config('oil_monitoring.refresh_options', []);
        if (! array_key_exists($refresh, $refreshOptions)) {
            $refresh = 30;
        }

        $dashboard = $this->analytics->buildDashboardData(
            $machineNumber !== '' ? $machineNumber : null,
            $period,
            $interval,
        );

        return view('oil-level-monitoring.index', [
            'dashboard' => $dashboard,
            'periods' => config('oil_monitoring.periods', []),
            'intervals' => config('oil_monitoring.intervals', []),
            'refreshOptions' => $refreshOptions,
            'selectedRefresh' => $refresh,
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        $machineNumber = $request->string('machine')->trim()->toString();
        $period = $request->string('period')->trim()->toString() ?: '24h';
        $interval = $request->string('interval')->trim()->toString() ?: 'raw';

        $dashboard = $this->analytics->buildDashboardData(
            $machineNumber !== '' ? $machineNumber : null,
            $period,
            $interval,
        );

        return response()->json($dashboard);
    }
}
