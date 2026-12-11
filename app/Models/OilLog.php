<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $machine_id
 * @property string $machine_number
 * @property string|null $device_id
 * @property float $oil_level
 * @property string $unit
 * @property float|null $raw_value
 * @property string $status
 * @property bool $is_anomaly
 * @property string|null $anomaly_reason
 * @property array<string, mixed>|null $payload
 * @property CarbonInterface $recorded_at
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class OilLog extends Model
{
    public const STATUS_NORMAL = 'NORMAL';

    public const STATUS_WARNING = 'WARNING';

    public const STATUS_CRITICAL = 'CRITICAL';

    public const STATUS_OFFLINE = 'OFFLINE';

    public const STATUS_ANOMALY = 'ANOMALY';

    public const DEFAULT_UNIT = 'L';

    public const DEFAULT_NORMAL_MIN_LITERS = 10.0;

    public const DEFAULT_WARNING_MIN_LITERS = 5.0;

    public const DEFAULT_TANK_CAPACITY_LITERS = 20.0;

    public const DEFAULT_NORMAL_MIN_CM = 40.0;

    public const DEFAULT_WARNING_MIN_CM = 30.0;

    public const DEFAULT_TANK_CAPACITY_CM = 60.0;

    protected $fillable = [
        'machine_id',
        'machine_number',
        'device_id',
        'oil_level',
        'unit',
        'raw_value',
        'status',
        'is_anomaly',
        'anomaly_reason',
        'payload',
        'recorded_at',
    ];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'oil_level' => 'float',
        'raw_value' => 'float',
        'is_anomaly' => 'boolean',
        'payload' => 'array',
        'recorded_at' => 'datetime',
    ];

    /**
     * @return BelongsTo<Machine, $this>
     */
    public function machine(): BelongsTo
    {
        return $this->belongsTo(Machine::class);
    }

    /**
     * @return array{normal_min: float, warning_min: float, tank_capacity: float}
     */
    public static function thresholdsForUnit(string $unit = self::DEFAULT_UNIT): array
    {
        $configured = config("oil_monitoring.thresholds.{$unit}");

        if (is_array($configured)) {
            return [
                'normal_min' => (float) ($configured['normal_min'] ?? self::DEFAULT_NORMAL_MIN_LITERS),
                'warning_min' => (float) ($configured['warning_min'] ?? self::DEFAULT_WARNING_MIN_LITERS),
                'tank_capacity' => (float) ($configured['tank_capacity'] ?? self::DEFAULT_TANK_CAPACITY_LITERS),
            ];
        }

        if ($unit === 'cm') {
            return [
                'normal_min' => self::DEFAULT_NORMAL_MIN_CM,
                'warning_min' => self::DEFAULT_WARNING_MIN_CM,
                'tank_capacity' => self::DEFAULT_TANK_CAPACITY_CM,
            ];
        }

        return [
            'normal_min' => (float) config('oil_monitoring.thresholds.L.normal_min', self::DEFAULT_NORMAL_MIN_LITERS),
            'warning_min' => (float) config('oil_monitoring.thresholds.L.warning_min', self::DEFAULT_WARNING_MIN_LITERS),
            'tank_capacity' => (float) config('oil_monitoring.thresholds.L.tank_capacity', self::DEFAULT_TANK_CAPACITY_LITERS),
        ];
    }

    public static function resolveStatus(float $oilLevel, string $unit = self::DEFAULT_UNIT): string
    {
        $thresholds = self::thresholdsForUnit($unit);

        if ($oilLevel >= $thresholds['normal_min']) {
            return self::STATUS_NORMAL;
        }

        if ($oilLevel >= $thresholds['warning_min']) {
            return self::STATUS_WARNING;
        }

        return self::STATUS_CRITICAL;
    }

    /**
     * Detect tilt/pan-flip or extreme transient spike anomalies so they can be
     * flagged on logs and excluded from dx/dt linear regression.
     *
     * @return array{is_anomaly: bool, reason: string|null}
     */
    public static function evaluateAnomaly(Machine $machine, float $oilLevel, string $unit, CarbonInterface $recordedAt): array
    {
        $extremeLowMax = (float) config('oil_monitoring.anomaly.extreme_low_max', 1.0);

        if ($oilLevel <= $extremeLowMax) {
            return [
                'is_anomaly' => true,
                'reason' => "Pembacaan ekstrem rendah (<= {$extremeLowMax} {$unit}), indikasi bak miring atau dibalik.",
            ];
        }

        $jumpMinutes = max(1, (int) config('oil_monitoring.anomaly.jump_window_minutes', 5));
        $maxJump = (float) config(
            "oil_monitoring.anomaly.max_jump_by_unit.{$unit}",
            config('oil_monitoring.anomaly.default_max_jump', 15.0)
        );

        $previousValid = self::query()
            ->where('machine_id', $machine->id)
            ->where('is_anomaly', false)
            ->where('recorded_at', '<=', $recordedAt)
            ->orderByDesc('recorded_at')
            ->orderByDesc('id')
            ->first();

        if ($previousValid !== null) {
            $secondsDiff = abs($recordedAt->getTimestamp() - $previousValid->recorded_at->getTimestamp());
            $delta = abs($oilLevel - $previousValid->oil_level);

            if ($secondsDiff <= ($jumpMinutes * 60) && $delta >= $maxJump) {
                $roundedDelta = round($delta, 2);

                return [
                    'is_anomaly' => true,
                    'reason' => "Perubahan ekstrem {$roundedDelta} {$unit} dalam {$secondsDiff} detik, indikasi bak miring atau dibalik.",
                ];
            }
        }

        return [
            'is_anomaly' => false,
            'reason' => null,
        ];
    }

    public static function badgeToneForStatus(?string $status): string
    {
        return match ($status) {
            self::STATUS_NORMAL => 'success',
            self::STATUS_WARNING => 'warning',
            self::STATUS_CRITICAL => 'danger',
            self::STATUS_ANOMALY => 'info',
            default => 'neutral',
        };
    }

    public static function labelForStatus(?string $status): string
    {
        return match ($status) {
            self::STATUS_ANOMALY => 'ANOMALI',
            self::STATUS_OFFLINE => 'OFFLINE',
            self::STATUS_NORMAL => 'NORMAL',
            self::STATUS_WARNING => 'WARNING',
            self::STATUS_CRITICAL => 'CRITICAL',
            default => 'NO DATA',
        };
    }
}
