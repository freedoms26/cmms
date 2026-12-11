<?php

namespace App\Services;

use App\Models\Area;
use App\Models\Machine;
use App\Models\OilAudit;
use App\Models\OilLog;
use App\Models\User;
use App\Support\AreaAuthorizationScope;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class OilLevelAnalyticsService
{
    public const OVERVIEW_PER_PAGE = 16;

    /**
     * Build paginated Overview Grid data scoped to the user's authorized areas.
     *
     * @param  array{
     *     area?: string|null,
     *     machine_type?: string|null,
     *     range_from?: int|null,
     *     range_to?: int|null,
     *     status?: string|null,
     *     search?: string|null,
     *     page?: int
     * }  $filters
     * @return array<string, mixed>
     */
    public function buildOverviewData(User $user, array $filters = []): array
    {
        $offlineMinutes = max(1, (int) config('oil_monitoring.offline_timeout_minutes', 5));
        $defaultArea = (string) config('oil_monitoring.default_area', 'WWD');

        $userAreaName = null;
        if ($user->area_id !== null) {
            $resolvedArea = Area::query()->whereKey($user->area_id)->value('name');
            $userAreaName = is_string($resolvedArea) ? $resolvedArea : null;
        }

        /** @var list<string> $selectableAreas */
        $selectableAreas = $user->seesAllAreas()
            ? array_values(array_map('strval', $user->selectableAreaNames()->all()))
            : ($userAreaName !== null ? [$userAreaName] : []);

        $requestedArea = isset($filters['area']) ? trim((string) $filters['area']) : '';
        $selectedArea = $this->resolveSelectedArea($user, $selectableAreas, $requestedArea, $defaultArea, $userAreaName);

        $adminAreaFilter = ($user->seesAllAreas() && $selectedArea !== 'ALL') ? $selectedArea : null;

        $oilChangeTypes = OilAudit::machineTypes();

        $baseQuery = Machine::query()
            ->where(function ($query): void {
                $query->where('status', 'ACTIVE')
                    ->orWhereHas('oilLogs');
            })
            ->when($oilChangeTypes !== [], function ($query) use ($oilChangeTypes): void {
                $query->where(function ($inner) use ($oilChangeTypes): void {
                    $inner->whereIn('machine_type', $oilChangeTypes)
                        ->orWhereHas('oilLogs');
                });
            })
            ->with(['latestOilLog', 'latestValidOilLog']);

        AreaAuthorizationScope::apply($baseQuery, $user, 'area', null, $adminAreaFilter);

        /** @var Collection<int, Machine> $areaMachines */
        $areaMachines = $baseQuery->get();

        $machineTypes = $areaMachines
            ->pluck('machine_type')
            ->filter(fn (?string $type): bool => $type !== null && $type !== '')
            ->unique()
            ->sort()
            ->values()
            ->all();

        $selectedType = isset($filters['machine_type']) ? trim((string) $filters['machine_type']) : '';
        $rangeFrom = $filters['range_from'] ?? null;
        $rangeTo = $filters['range_to'] ?? null;
        if ($rangeFrom !== null && $rangeTo !== null && $rangeFrom > $rangeTo) {
            [$rangeFrom, $rangeTo] = [$rangeTo, $rangeFrom];
        }

        $selectedStatus = isset($filters['status']) ? strtoupper(trim((string) $filters['status'])) : 'ALL';
        if ($selectedStatus === '') {
            $selectedStatus = 'ALL';
        }
        $search = isset($filters['search']) ? trim((string) $filters['search']) : '';

        $allItems = [];
        foreach ($areaMachines as $machine) {
            $allItems[] = $this->presentMachineCard($machine, $offlineMinutes);
        }

        // Natural numeric sort by trailing machine number; non-numbered machines go last.
        usort($allItems, function (array $a, array $b): int {
            $hasNumA = $a['sort_number'] !== null ? 0 : 1;
            $hasNumB = $b['sort_number'] !== null ? 0 : 1;

            if ($hasNumA !== $hasNumB) {
                return $hasNumA <=> $hasNumB;
            }

            if ($a['sort_number'] !== null && $b['sort_number'] !== null && $a['sort_number'] !== $b['sort_number']) {
                return $a['sort_number'] <=> $b['sort_number'];
            }

            return strnatcasecmp((string) $a['machine_number'], (string) $b['machine_number']);
        });

        // Apply non-status filters first so summary counts reflect the current fleet slice.
        $scopedItems = array_values(array_filter($allItems, function (array $item) use ($selectedType, $rangeFrom, $rangeTo, $search): bool {
            if ($selectedType !== '' && $item['machine_type'] !== $selectedType) {
                return false;
            }

            if ($search !== '') {
                $needle = mb_strtolower($search);
                $haystack = mb_strtolower((string) $item['machine_number'].' '.(string) ($item['description'] ?? ''));
                if (! str_contains($haystack, $needle)) {
                    return false;
                }
            }

            if ($rangeFrom !== null || $rangeTo !== null) {
                $num = $item['sort_number'];
                if ($num === null) {
                    return false;
                }
                if ($rangeFrom !== null && $num < $rangeFrom) {
                    return false;
                }
                if ($rangeTo !== null && $num > $rangeTo) {
                    return false;
                }
            }

            return true;
        }));

        $scopedCollection = collect($scopedItems);
        $summary = [
            'total_machines' => $scopedCollection->count(),
            'monitored_count' => $scopedCollection->where('has_data', true)->count(),
            'normal_count' => $scopedCollection->where('effective_status', OilLog::STATUS_NORMAL)->count(),
            'warning_count' => $scopedCollection->where('effective_status', OilLog::STATUS_WARNING)->count(),
            'critical_count' => $scopedCollection->where('effective_status', OilLog::STATUS_CRITICAL)->count(),
            'offline_count' => $scopedCollection->where('effective_status', OilLog::STATUS_OFFLINE)->count(),
            'anomaly_count' => $scopedCollection->where('effective_status', OilLog::STATUS_ANOMALY)->count(),
            'no_data_count' => $scopedCollection->where('has_data', false)->count(),
        ];

        $filteredItems = $selectedStatus === 'ALL'
            ? $scopedItems
            : array_values(array_filter(
                $scopedItems,
                fn (array $item): bool => $item['effective_status'] === $selectedStatus
            ));

        $page = max(1, (int) ($filters['page'] ?? 1));
        $total = count($filteredItems);
        $lastPage = max(1, (int) ceil($total / self::OVERVIEW_PER_PAGE));
        if ($page > $lastPage) {
            $page = $lastPage;
        }

        $slice = array_slice($filteredItems, ($page - 1) * self::OVERVIEW_PER_PAGE, self::OVERVIEW_PER_PAGE);

        $paginator = new LengthAwarePaginator(
            $slice,
            $total,
            self::OVERVIEW_PER_PAGE,
            $page,
            [
                'path' => route('oil-level-monitoring.index'),
            ]
        );
        $paginator->appends(array_filter([
            'area' => $user->seesAllAreas() ? $selectedArea : null,
            'machine_type' => $selectedType !== '' ? $selectedType : null,
            'range_from' => $rangeFrom,
            'range_to' => $rangeTo,
            'status' => $selectedStatus !== 'ALL' ? $selectedStatus : null,
            'search' => $search !== '' ? $search : null,
        ], fn (mixed $v): bool => $v !== null));

        return [
            'can_switch_area' => $user->seesAllAreas(),
            'areas' => $selectableAreas,
            'selected_area' => $selectedArea,
            'machine_types' => $machineTypes,
            'offline_timeout_minutes' => $offlineMinutes,
            'filters' => [
                'area' => $selectedArea,
                'machine_type' => $selectedType,
                'range_from' => $rangeFrom,
                'range_to' => $rangeTo,
                'status' => $selectedStatus,
                'search' => $search,
            ],
            'summary' => $summary,
            'paginator' => $paginator,
        ];
    }

    /**
     * Build detail report payload for a single machine, excluding anomalies from dx/dt regression.
     *
     * @return array<string, mixed>
     */
    public function buildMachineDetail(Machine $machine, string $periodKey, string $intervalKey): array
    {
        /** @var array<string, array{label: string, hours: int|null}> $periods */
        $periods = config('oil_monitoring.periods', []);
        /** @var array<string, array{label: string, seconds: int|null}> $intervals */
        $intervals = config('oil_monitoring.intervals', []);

        $periodKey = array_key_exists($periodKey, $periods) ? $periodKey : '24h';
        $intervalKey = array_key_exists($intervalKey, $intervals) ? $intervalKey : 'raw';

        $periodHours = $periods[$periodKey]['hours'];
        $bucketSeconds = $intervals[$intervalKey]['seconds'];
        $offlineMinutes = max(1, (int) config('oil_monitoring.offline_timeout_minutes', 5));

        $query = OilLog::query()
            ->where('machine_id', $machine->id)
            ->orderBy('recorded_at')
            ->orderBy('id');

        if ($periodHours !== null) {
            $query->where('recorded_at', '>=', now()->subHours($periodHours));
        }

        /** @var Collection<int, OilLog> $periodLogs */
        $periodLogs = $query->get();

        /** @var Collection<int, OilLog> $validPeriodLogs */
        $validPeriodLogs = $periodLogs->where('is_anomaly', false)->values();
        $excludedAnomalyCount = $periodLogs->where('is_anomaly', true)->count();

        $latestLog = $machine->latestOilLog()->first() ?? $periodLogs->last();
        $latestValidLog = $machine->latestValidOilLog()->first() ?? $validPeriodLogs->last();

        $unit = $latestLog !== null ? $latestLog->unit : (string) config('oil_monitoring.default_unit', OilLog::DEFAULT_UNIT);
        $thresholds = OilLog::thresholdsForUnit($unit);

        $isOffline = $latestLog !== null && $latestLog->recorded_at->lt(now()->subMinutes($offlineMinutes));
        $isCurrentAnomaly = $latestLog !== null && ! $isOffline && $latestLog->is_anomaly;

        $effectiveStatus = 'NO_DATA';
        if ($latestLog !== null) {
            if ($isOffline) {
                $effectiveStatus = OilLog::STATUS_OFFLINE;
            } elseif ($isCurrentAnomaly) {
                $effectiveStatus = OilLog::STATUS_ANOMALY;
            } else {
                $effectiveStatus = $latestLog->status;
            }
        }

        $seriesData = $this->aggregateSeries($periodLogs, $bucketSeconds);
        $regression = $this->computeLinearRegression($validPeriodLogs, $unit);
        $regression['excluded_anomaly_count'] = $excludedAnomalyCount;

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
                'status' => $log->is_anomaly ? OilLog::STATUS_ANOMALY : $log->status,
                'raw_status' => $log->status,
                'is_anomaly' => $log->is_anomaly,
                'anomaly_reason' => $log->anomaly_reason,
            ];
        }

        $capacity = max($thresholds['tank_capacity'], 1.0);
        $gaugeSourceLog = ($isCurrentAnomaly && $latestValidLog !== null) ? $latestValidLog : $latestLog;
        $fillPercent = $gaugeSourceLog !== null
            ? min(100.0, max(0.0, round(($gaugeSourceLog->oil_level / $capacity) * 100, 1)))
            : 0.0;

        return [
            'period' => $periodKey,
            'period_label' => $periods[$periodKey]['label'],
            'interval' => $intervalKey,
            'interval_label' => $intervals[$intervalKey]['label'],
            'offline_timeout_minutes' => $offlineMinutes,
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
                'effective_status' => $effectiveStatus,
                'status_label' => OilLog::labelForStatus($effectiveStatus),
                'badge_tone' => OilLog::badgeToneForStatus($effectiveStatus),
                'is_offline' => $isOffline,
                'offline_since_text' => $isOffline
                    ? 'Tidak menerima data sejak '.$latestLog->recorded_at->format('d M Y, H:i:s').' ('.$latestLog->recorded_at->diffForHumans().')'
                    : null,
                'is_anomaly' => $isCurrentAnomaly,
                'anomaly_reason' => $isCurrentAnomaly ? $latestLog->anomaly_reason : null,
                'valid_oil_level' => $latestValidLog !== null ? round($latestValidLog->oil_level, 2) : null,
                'valid_unit' => $latestValidLog?->unit,
                'valid_status' => $latestValidLog?->status,
                'valid_recorded_at_human' => $latestValidLog?->recorded_at->format('d M Y, H:i:s'),
                'device_id' => $latestLog->device_id,
                'fill_percent' => $fillPercent,
                'recorded_at' => $latestLog->recorded_at->toIso8601String(),
                'recorded_at_human' => $latestLog->recorded_at->format('d M Y, H:i:s'),
                'recorded_at_diff' => $latestLog->recorded_at->diffForHumans(),
            ] : null,
            'thresholds' => $thresholds,
            'unit' => $unit,
            'series' => $seriesData['series'],
            'anomalies' => $seriesData['anomalies'],
            'regression' => $regression,
            'recent_logs' => $recentLogs,
        ];
    }

    /**
     * Compute simple ordinary least squares linear regression (dx/dt) in PHP
     * over valid (non-anomaly) chronological readings to estimate depletion rate and days to CRITICAL.
     *
     * @param  Collection<int, OilLog>  $logs
     * @return array<string, mixed>
     */
    public function computeLinearRegression(Collection $logs, string $unit = OilLog::DEFAULT_UNIT): array
    {
        $validLogs = $logs->where('is_anomaly', false)->values();
        $thresholds = OilLog::thresholdsForUnit($unit);
        $criticalLimit = $thresholds['warning_min'];
        $sampleCount = $validLogs->count();

        if ($sampleCount < 2) {
            return [
                'has_regression' => false,
                'sample_count' => $sampleCount,
                'excluded_anomaly_count' => $logs->where('is_anomaly', true)->count(),
                'rate_per_hour' => null,
                'rate_per_day' => null,
                'direction' => 'insufficient',
                'days_to_critical' => null,
                'is_already_critical' => false,
                'critical_limit' => $criticalLimit,
                'unit' => $unit,
                'estimate_label' => 'Butuh minimal 2 data valid untuk menghitung laju penurunan.',
                'trend_start_y' => null,
                'trend_end_y' => null,
                'span_hours' => 0.0,
            ];
        }

        /** @var OilLog $first */
        $first = $validLogs->first();
        /** @var OilLog $last */
        $last = $validLogs->last();

        $t0 = $first->recorded_at->getTimestamp();
        $points = [];

        foreach ($validLogs as $log) {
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
                'excluded_anomaly_count' => $logs->where('is_anomaly', true)->count(),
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
            'excluded_anomaly_count' => $logs->where('is_anomaly', true)->count(),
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

    public function extractMachineSortNumber(string $machineNumber): ?int
    {
        if (preg_match_all('/\d+/', $machineNumber, $matches) && $matches[0] !== []) {
            return (int) end($matches[0]);
        }

        return null;
    }

    /**
     * @param  list<string>  $selectableAreas
     */
    private function resolveSelectedArea(
        User $user,
        array $selectableAreas,
        string $requestedArea,
        string $defaultArea,
        ?string $userAreaName,
    ): string {
        if (! $user->seesAllAreas()) {
            return $userAreaName ?? $defaultArea;
        }

        if ($requestedArea === 'ALL') {
            return 'ALL';
        }

        if ($requestedArea !== '' && in_array($requestedArea, $selectableAreas, true)) {
            return $requestedArea;
        }

        if (in_array($defaultArea, $selectableAreas, true)) {
            return $defaultArea;
        }

        return $selectableAreas[0] ?? 'ALL';
    }

    /**
     * @return array<string, mixed>
     */
    private function presentMachineCard(Machine $machine, int $offlineMinutes): array
    {
        $latest = $machine->latestOilLog;
        $latestValid = $machine->latestValidOilLog;
        $unit = $latest !== null ? $latest->unit : (string) config('oil_monitoring.default_unit', OilLog::DEFAULT_UNIT);
        $thresholds = OilLog::thresholdsForUnit($unit);
        $capacity = max($thresholds['tank_capacity'], 1.0);

        $isOffline = $latest !== null && $latest->recorded_at->lt(now()->subMinutes($offlineMinutes));
        $isAnomaly = $latest !== null && ! $isOffline && $latest->is_anomaly;

        $effectiveStatus = 'NO_DATA';
        if ($latest !== null) {
            if ($isOffline) {
                $effectiveStatus = OilLog::STATUS_OFFLINE;
            } elseif ($isAnomaly) {
                $effectiveStatus = OilLog::STATUS_ANOMALY;
            } else {
                $effectiveStatus = $latest->status;
            }
        }

        $gaugeSource = ($isAnomaly && $latestValid !== null) ? $latestValid : $latest;
        $fillPercent = $gaugeSource !== null
            ? min(100.0, max(0.0, round(($gaugeSource->oil_level / $capacity) * 100, 1)))
            : 0.0;

        return [
            'id' => $machine->id,
            'machine_number' => $machine->machine_number,
            'sort_number' => $this->extractMachineSortNumber($machine->machine_number),
            'area' => $machine->area,
            'machine_type' => $machine->machine_type,
            'description' => $machine->description,
            'has_data' => $latest !== null,
            'oil_level' => $latest !== null ? round($latest->oil_level, 2) : null,
            'unit' => $unit,
            'raw_value' => $latest?->raw_value !== null ? round($latest->raw_value, 2) : null,
            'raw_status' => $latest?->status,
            'effective_status' => $effectiveStatus,
            'status_label' => OilLog::labelForStatus($effectiveStatus),
            'badge_tone' => OilLog::badgeToneForStatus($effectiveStatus),
            'is_offline' => $isOffline,
            'offline_since_text' => $isOffline
                ? 'Tidak menerima data sejak '.$latest->recorded_at->format('d M Y, H:i')
                : null,
            'is_anomaly' => $isAnomaly,
            'anomaly_reason' => $isAnomaly ? $latest->anomaly_reason : null,
            'valid_oil_level' => $latestValid !== null ? round($latestValid->oil_level, 2) : null,
            'valid_unit' => $latestValid?->unit,
            'device_id' => $latest?->device_id,
            'fill_percent' => $fillPercent,
            'thresholds' => $thresholds,
            'recorded_at' => $latest?->recorded_at->toIso8601String(),
            'recorded_at_human' => $latest?->recorded_at->format('d M Y, H:i:s'),
            'recorded_at_diff' => $latest?->recorded_at->diffForHumans(),
        ];
    }

    /**
     * Aggregate non-anomaly readings into chart buckets while keeping anomalies separate
     * so they can be rendered as excluded markers without skewing the trend curve.
     *
     * @param  Collection<int, OilLog>  $logs
     * @return array{series: list<array<string, mixed>>, anomalies: list<array<string, mixed>>}
     */
    private function aggregateSeries(Collection $logs, ?int $bucketSeconds): array
    {
        if ($logs->isEmpty()) {
            return ['series' => [], 'anomalies' => []];
        }

        $anomalies = [];
        foreach ($logs->where('is_anomaly', true) as $anomalyLog) {
            $anomalies[] = [
                'timestamp' => $anomalyLog->recorded_at->toIso8601String(),
                'label' => $anomalyLog->recorded_at->format('d/m H:i'),
                'oil_level' => round($anomalyLog->oil_level, 2),
                'raw_value' => $anomalyLog->raw_value !== null ? round($anomalyLog->raw_value, 2) : null,
                'status' => OilLog::STATUS_ANOMALY,
                'anomaly_reason' => $anomalyLog->anomaly_reason,
            ];
        }

        $validLogs = $logs->where('is_anomaly', false)->values();
        if ($validLogs->isEmpty()) {
            return ['series' => [], 'anomalies' => $anomalies];
        }

        if ($bucketSeconds === null) {
            $total = $validLogs->count();
            $step = $total > 500 ? (int) ceil($total / 500) : 1;

            $series = [];
            foreach ($validLogs as $idx => $log) {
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

            return ['series' => $series, 'anomalies' => $anomalies];
        }

        $grouped = [];

        foreach ($validLogs as $log) {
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

        return ['series' => $result, 'anomalies' => $anomalies];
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
