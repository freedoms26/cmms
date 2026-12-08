<?php

namespace App\Services;

use App\Models\Machine;
use App\Models\OilLog;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class OilLevelAnalyticsService
{
    /**
     * Build the full dashboard payload for Oil Level Monitoring (WWD only).
     *
     * @return array<string, mixed>
     */
    public function buildDashboardData(?string $requestedMachineNumber, string $periodKey, string $intervalKey): array
    {
        $area = (string) config('oil_monitoring.area', 'WWD');
        /** @var array<string, array{label: string, hours: int|null}> $periods */
        $periods = config('oil_monitoring.periods', []);
        /** @var array<string, array{label: string, seconds: int|null}> $intervals */
        $intervals = config('oil_monitoring.intervals', []);

        $periodKey = array_key_exists($periodKey, $periods) ? $periodKey : '24h';
        $intervalKey = array_key_exists($intervalKey, $intervals) ? $intervalKey : 'raw';

        $machines = Machine::query()
            ->where('area', $area)
            ->where(function ($query): void {
                $query->where('status', 'ACTIVE')
                    ->orWhereHas('oilLogs');
            })
            ->with('latestOilLog')
            ->orderBy('machine_number')
            ->get();

        $fleetItems = [];
        foreach ($machines as $machine) {
            $latest = $machine->latestOilLog;
            $unit = $latest !== null ? $latest->unit : (string) config('oil_monitoring.default_unit', OilLog::DEFAULT_UNIT);
            $thresholds = OilLog::thresholdsForUnit($unit);
            $capacity = max($thresholds['tank_capacity'], 1.0);
            $fillPercent = $latest !== null
                ? min(100.0, max(0.0, round(($latest->oil_level / $capacity) * 100, 1)))
                : 0.0;

            $fleetItems[] = [
                'id' => $machine->id,
                'machine_number' => $machine->machine_number,
                'machine_type' => $machine->machine_type,
                'description' => $machine->description,
                'has_data' => $latest !== null,
                'oil_level' => $latest?->oil_level,
                'unit' => $unit,
                'raw_value' => $latest?->raw_value,
                'status' => $latest?->status,
                'device_id' => $latest?->device_id,
                'fill_percent' => $fillPercent,
                'recorded_at' => $latest?->recorded_at->toIso8601String(),
                'recorded_at_human' => $latest?->recorded_at->format('d M Y, H:i:s'),
                'recorded_at_diff' => $latest?->recorded_at->diffForHumans(),
            ];
        }

        usort($fleetItems, function (array $a, array $b): int {
            $rankA = match ($a['status']) {
                OilLog::STATUS_CRITICAL => 0,
                OilLog::STATUS_WARNING => 1,
                OilLog::STATUS_NORMAL => 2,
                default => 3,
            };
            $rankB = match ($b['status']) {
                OilLog::STATUS_CRITICAL => 0,
                OilLog::STATUS_WARNING => 1,
                OilLog::STATUS_NORMAL => 2,
                default => 3,
            };

            return [$rankA, $a['machine_number']] <=> [$rankB, $b['machine_number']];
        });

        $fleet = collect($fleetItems);

        $summary = [
            'total_machines' => $fleet->count(),
            'monitored_count' => $fleet->where('has_data', true)->count(),
            'normal_count' => $fleet->where('status', OilLog::STATUS_NORMAL)->count(),
            'warning_count' => $fleet->where('status', OilLog::STATUS_WARNING)->count(),
            'critical_count' => $fleet->where('status', OilLog::STATUS_CRITICAL)->count(),
            'no_data_count' => $fleet->where('has_data', false)->count(),
        ];

        $selectedFleetItem = null;
        if ($requestedMachineNumber !== null && $requestedMachineNumber !== '') {
            $selectedFleetItem = $fleet->firstWhere('machine_number', $requestedMachineNumber);
        }

        if ($selectedFleetItem === null) {
            $selectedFleetItem = $fleet->firstWhere('has_data', true) ?? $fleet->first();
        }

        $selectedMachine = $selectedFleetItem !== null
            ? $machines->firstWhere('id', $selectedFleetItem['id'])
            : null;

        $detail = $selectedMachine !== null
            ? $this->buildMachineDetail($selectedMachine, $periodKey, $intervalKey)
            : null;

        return [
            'area' => $area,
            'period' => $periodKey,
            'period_label' => (string) ($periods[$periodKey]['label'] ?? '24 Jam Terakhir'),
            'interval' => $intervalKey,
            'interval_label' => (string) ($intervals[$intervalKey]['label'] ?? 'Semua Titik (Raw)'),
            'summary' => $summary,
            'fleet' => $fleetItems,
            'selected_machine_number' => $selectedMachine?->machine_number,
            'detail' => $detail,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function buildMachineDetail(Machine $machine, string $periodKey, string $intervalKey): array
    {
        /** @var array<string, array{label: string, hours: int|null}> $periods */
        $periods = config('oil_monitoring.periods', []);
        /** @var array<string, array{label: string, seconds: int|null}> $intervals */
        $intervals = config('oil_monitoring.intervals', []);

        $periodHours = array_key_exists($periodKey, $periods) ? $periods[$periodKey]['hours'] : 24;
        $bucketSeconds = array_key_exists($intervalKey, $intervals) ? $intervals[$intervalKey]['seconds'] : null;

        $query = OilLog::query()
            ->where('machine_id', $machine->id)
            ->orderBy('recorded_at')
            ->orderBy('id');

        if ($periodHours !== null) {
            $query->where('recorded_at', '>=', now()->subHours($periodHours));
        }

        /** @var Collection<int, OilLog> $periodLogs */
        $periodLogs = $query->get();

        $latestLog = $periodLogs->last() ?? $machine->latestOilLog()->first();
        $unit = $latestLog !== null ? $latestLog->unit : (string) config('oil_monitoring.default_unit', OilLog::DEFAULT_UNIT);
        $thresholds = OilLog::thresholdsForUnit($unit);

        $series = $this->aggregateSeries($periodLogs, $bucketSeconds);
        $regression = $this->computeLinearRegression($periodLogs, $unit);

        $recentLogModels = OilLog::query()
            ->where('machine_id', $machine->id)
            ->orderByDesc('recorded_at')
            ->orderByDesc('id')
            ->limit(25)
            ->get();

        $recentLogs = [];
        foreach ($recentLogModels as $log) {
            $recentLogs[] = [
                'id' => $log->id,
                'recorded_at_human' => $log->recorded_at->format('d M Y, H:i:s'),
                'device_id' => $log->device_id,
                'oil_level' => round($log->oil_level, 2),
                'unit' => $log->unit,
                'raw_value' => $log->raw_value !== null ? round($log->raw_value, 2) : null,
                'status' => $log->status,
            ];
        }

        $capacity = max($thresholds['tank_capacity'], 1.0);
        $fillPercent = $latestLog !== null
            ? min(100.0, max(0.0, round(($latestLog->oil_level / $capacity) * 100, 1)))
            : 0.0;

        return [
            'machine' => [
                'id' => $machine->id,
                'machine_number' => $machine->machine_number,
                'machine_type' => $machine->machine_type,
                'area' => $machine->area,
                'description' => $machine->description,
            ],
            'latest' => $latestLog !== null ? [
                'oil_level' => round($latestLog->oil_level, 2),
                'unit' => $latestLog->unit,
                'raw_value' => $latestLog->raw_value !== null ? round($latestLog->raw_value, 2) : null,
                'status' => $latestLog->status,
                'device_id' => $latestLog->device_id,
                'fill_percent' => $fillPercent,
                'recorded_at' => $latestLog->recorded_at->toIso8601String(),
                'recorded_at_human' => $latestLog->recorded_at->format('d M Y, H:i:s'),
                'recorded_at_diff' => $latestLog->recorded_at->diffForHumans(),
            ] : null,
            'thresholds' => $thresholds,
            'unit' => $unit,
            'series' => $series,
            'regression' => $regression,
            'recent_logs' => $recentLogs,
        ];
    }

    /**
     * Compute simple ordinary least squares linear regression (dx/dt) in PHP
     * over the chronological readings to estimate depletion rate and days to CRITICAL.
     *
     * @param  Collection<int, OilLog>  $logs
     * @return array<string, mixed>
     */
    public function computeLinearRegression(Collection $logs, string $unit = OilLog::DEFAULT_UNIT): array
    {
        $thresholds = OilLog::thresholdsForUnit($unit);
        $criticalLimit = $thresholds['warning_min'];
        $sampleCount = $logs->count();

        if ($sampleCount < 2) {
            return [
                'has_regression' => false,
                'sample_count' => $sampleCount,
                'rate_per_hour' => null,
                'rate_per_day' => null,
                'direction' => 'insufficient',
                'days_to_critical' => null,
                'is_already_critical' => false,
                'critical_limit' => $criticalLimit,
                'unit' => $unit,
                'estimate_label' => 'Butuh minimal 2 data historis untuk menghitung laju penurunan.',
                'trend_start_y' => null,
                'trend_end_y' => null,
                'span_hours' => 0.0,
            ];
        }

        /** @var OilLog $first */
        $first = $logs->first();
        /** @var OilLog $last */
        $last = $logs->last();

        $t0 = $first->recorded_at->getTimestamp();
        $points = [];

        foreach ($logs as $log) {
            $ts = $log->recorded_at->getTimestamp();
            $points[] = [
                'x' => ($ts - $t0) / 3600.0,
                'y' => $log->oil_level,
            ];
        }

        $n = count($points);
        $sumX = 0.0;
        $sumY = 0.0;

        foreach ($points as $point) {
            $sumX += $point['x'];
            $sumY += $point['y'];
        }

        $meanX = $sumX / $n;
        $meanY = $sumY / $n;

        $sxx = 0.0;
        $sxy = 0.0;

        foreach ($points as $point) {
            $dx = $point['x'] - $meanX;
            $dy = $point['y'] - $meanY;
            $sxx += $dx * $dx;
            $sxy += $dx * $dy;
        }

        $maxX = $points[$n - 1]['x'];

        if ($sxx <= 1e-9) {
            return [
                'has_regression' => false,
                'sample_count' => $sampleCount,
                'rate_per_hour' => null,
                'rate_per_day' => null,
                'direction' => 'insufficient',
                'days_to_critical' => null,
                'is_already_critical' => false,
                'critical_limit' => $criticalLimit,
                'unit' => $unit,
                'estimate_label' => 'Butuh minimal 2 waktu pengukuran berbeda untuk menghitung dx/dt.',
                'trend_start_y' => null,
                'trend_end_y' => null,
                'span_hours' => round($maxX, 2),
            ];
        }

        $slopePerHour = $sxy / $sxx;
        $intercept = $meanY - ($slopePerHour * $meanX);
        $slopePerDay = $slopePerHour * 24.0;

        $latestY = $last->oil_level;
        $isAlreadyCritical = $latestY < $criticalLimit;

        $direction = 'stable';
        if ($slopePerHour < -1e-6) {
            $direction = 'decreasing';
        } elseif ($slopePerHour > 1e-6) {
            $direction = 'increasing';
        }

        $daysToCritical = null;
        $estimateLabel = 'Level oli stabil (tidak menurun).';

        if ($isAlreadyCritical) {
            $daysToCritical = 0.0;
            $estimateLabel = 'Sudah di bawah batas CRITICAL (< '.$criticalLimit.' '.$unit.').';
        } elseif ($direction === 'decreasing') {
            $hoursRemaining = ($latestY - $criticalLimit) / abs($slopePerHour);
            $daysToCritical = round($hoursRemaining / 24.0, 2);
            $estimateLabel = $this->formatDurationEstimate($hoursRemaining);
        } elseif ($direction === 'increasing') {
            $estimateLabel = 'Level oli cenderung naik (terisi), tidak menuju batas CRITICAL.';
        }

        return [
            'has_regression' => true,
            'sample_count' => $sampleCount,
            'rate_per_hour' => round($slopePerHour, 4),
            'rate_per_day' => round($slopePerDay, 3),
            'direction' => $direction,
            'days_to_critical' => $daysToCritical,
            'is_already_critical' => $isAlreadyCritical,
            'critical_limit' => $criticalLimit,
            'unit' => $unit,
            'estimate_label' => $estimateLabel,
            'trend_start_y' => round($intercept, 2),
            'trend_end_y' => round($intercept + ($slopePerHour * $maxX), 2),
            'span_hours' => round($maxX, 2),
        ];
    }

    /**
     * Aggregate readings into time buckets when an interval is selected, or
     * downsample cleanly only if raw exceeds 500 points so the canvas stays fast.
     *
     * @param  Collection<int, OilLog>  $logs
     * @return list<array<string, mixed>>
     */
    private function aggregateSeries(Collection $logs, ?int $bucketSeconds): array
    {
        if ($logs->isEmpty()) {
            return [];
        }

        if ($bucketSeconds === null) {
            $points = $logs->values();
            $total = $points->count();
            $step = $total > 500 ? (int) ceil($total / 500) : 1;

            $series = [];
            foreach ($points as $idx => $log) {
                if ($step > 1 && $idx % $step !== 0 && $idx !== $total - 1) {
                    continue;
                }

                $series[] = [
                    'timestamp' => $log->recorded_at->toIso8601String(),
                    'label' => $log->recorded_at->format('d/m H:i'),
                    'oil_level' => round($log->oil_level, 2),
                    'raw_value' => $log->raw_value !== null ? round($log->raw_value, 2) : null,
                    'status' => $log->status,
                ];
            }

            return $series;
        }

        $grouped = [];

        foreach ($logs as $log) {
            $ts = $log->recorded_at->getTimestamp();
            $bucketTs = (int) (floor($ts / $bucketSeconds) * $bucketSeconds);

            if (! isset($grouped[$bucketTs])) {
                $grouped[$bucketTs] = [
                    'levels' => [],
                    'raws' => [],
                    'last_status' => $log->status,
                ];
            }

            $grouped[$bucketTs]['levels'][] = $log->oil_level;
            if ($log->raw_value !== null) {
                $grouped[$bucketTs]['raws'][] = $log->raw_value;
            }
            $grouped[$bucketTs]['last_status'] = $log->status;
        }

        ksort($grouped);

        $result = [];
        $timezone = (string) config('app.timezone', 'Asia/Jakarta');

        foreach ($grouped as $bucketTs => $bucket) {
            $count = count($bucket['levels']);
            $avgLevel = array_sum($bucket['levels']) / max($count, 1);
            $avgRaw = $bucket['raws'] !== []
                ? round(array_sum($bucket['raws']) / count($bucket['raws']), 2)
                : null;
            $dt = Carbon::createFromTimestamp($bucketTs, $timezone);
            $format = $bucketSeconds >= 86400 ? 'd M' : 'd/m H:i';

            $result[] = [
                'timestamp' => $dt->toIso8601String(),
                'label' => $dt->format($format),
                'oil_level' => round($avgLevel, 2),
                'raw_value' => $avgRaw,
                'status' => $bucket['last_status'],
            ];
        }

        return $result;
    }

    private function formatDurationEstimate(float $hoursRemaining): string
    {
        if ($hoursRemaining < 1.0) {
            $minutes = max(1, (int) round($hoursRemaining * 60));

            return "Sekitar {$minutes} menit lagi";
        }

        if ($hoursRemaining < 24.0) {
            $hours = round($hoursRemaining, 1);

            return "Sekitar {$hours} jam lagi";
        }

        $days = round($hoursRemaining / 24.0, 1);

        return "Sekitar {$days} hari lagi";
    }
}
