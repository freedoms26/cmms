<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * `area` remains a plain, master-data-validated string column (see
 * MachineController/MachinesImport, which validate it against
 * Area::active()) rather than a real FK — this table is large, heavily
 * indexed, and queried by string equality throughout the app; a soft
 * `areaMaster()` relation below gives read access to the master row without
 * touching that existing column or its indexes.
 */
class Machine extends Model
{
    use Auditable;

    protected $fillable = [
        'machine_number',
        'group_id',
        'area',
        'machine_type',
        'description',
        'status',
        'install_date',
        'criticality',
        'remarks',
        'pm_cycle_value',
        'pm_cycle_unit',
    ];

    protected $casts = [
        'pm_cycle_value' => 'integer',
    ];

    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }

    /** Small PM row; set from the row master, same as group_id. */
    public function smallPmRow(): BelongsTo
    {
        return $this->belongsTo(SmallPmRow::class);
    }

    public function oilAudits(): HasMany
    {
        return $this->hasMany(OilAudit::class);
    }

    public function pmSchedules(): HasMany
    {
        return $this->hasMany(PMSchedule::class);
    }

    public function lastPmOverride(): HasOne
    {
        return $this->hasOne(MachineLastPmOverride::class);
    }

    public function latestOilAudit(): HasOne
    {
        return $this->hasOne(OilAudit::class)->latestOfMany('audited_at');
    }

    /**
     * @return HasMany<MachineOilPriority, $this>
     */
    public function activeOilPriorities(): HasMany
    {
        return $this->hasMany(MachineOilPriority::class)->whereNull('cleared_at')->orderBy('marked_at');
    }

    /**
     * @return HasMany<OilLog, $this>
     */
    public function oilLogs(): HasMany
    {
        return $this->hasMany(OilLog::class);
    }

    /**
     * @return HasOne<OilLog, $this>
     */
    public function latestOilLog(): HasOne
    {
        return $this->hasOne(OilLog::class)->latestOfMany(['recorded_at', 'id']);
    }

    /**
     * @return HasOne<OilLog, $this>
     */
    public function latestValidOilLog(): HasOne
    {
        return $this->hasOne(OilLog::class)->ofMany(
            ['recorded_at' => 'max', 'id' => 'max'],
            function (Builder $query): void {
                $query->where('is_anomaly', false);
            }
        );
    }

    /**
     * Read/UI convenience relation onto the Area master row matching this
     * machine's `area` string. Deliberately NOT named area() — `area` is
     * already a real column on this model, and Eloquent always resolves
     * $model->area to that column, never to a same-named relation method.
     */
    public function areaMaster(): BelongsTo
    {
        return $this->belongsTo(Area::class, 'area', 'name');
    }
}
