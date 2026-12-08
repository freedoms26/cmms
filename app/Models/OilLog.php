<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $machine_id
 * @property string $machine_number
 * @property string|null $device_id
 * @property float $oil_level
 * @property string $unit
 * @property float|null $raw_value
 * @property string $status
 * @property array<string, mixed>|null $payload
 * @property Carbon $recorded_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class OilLog extends Model
{
    public const STATUS_NORMAL = 'NORMAL';

    public const STATUS_WARNING = 'WARNING';

    public const STATUS_CRITICAL = 'CRITICAL';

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
        'payload',
        'recorded_at',
    ];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'oil_level' => 'float',
        'raw_value' => 'float',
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

    public static function badgeToneForStatus(?string $status): string
    {
        return match ($status) {
            self::STATUS_NORMAL => 'success',
            self::STATUS_WARNING => 'warning',
            self::STATUS_CRITICAL => 'danger',
            default => 'neutral',
        };
    }
}
