<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Support\AreaAuthorizationScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Work left over from a PM (a part waiting on a PR, a job not finished),
 * tracked from a PM remark or a checklist item remark until it is done.
 */
class PmPendingItem extends Model
{
    use Auditable;

    public const STATUS_OPEN = 'OPEN';

    public const STATUS_PR_SUBMITTED = 'PR_SUBMITTED';

    public const STATUS_PART_RECEIVED = 'PART_RECEIVED';

    public const STATUS_DONE = 'DONE';

    public const STATUS_IGNORED = 'IGNORED';

    public const STATUSES = [
        self::STATUS_OPEN => 'Open',
        self::STATUS_PR_SUBMITTED => 'PR submitted',
        self::STATUS_PART_RECEIVED => 'Part received',
        self::STATUS_DONE => 'Done',
        self::STATUS_IGNORED => 'Ignored',
    ];

    /** Statuses that keep an item on the Tracked tab. */
    public const OPEN_STATUSES = [self::STATUS_OPEN, self::STATUS_PR_SUBMITTED, self::STATUS_PART_RECEIVED];

    public const SOURCE_PM = 'pm';

    protected $fillable = [
        'pm_schedule_id',
        'machine_checklist_id',
        'source_key',
        'machine_id',
        'machine_number',
        'area',
        'remark_snapshot',
        'description',
        'status',
        'pr_number',
        'sparepart_id',
        'qty',
        'notes',
        'pr_submitted_at',
        'part_received_at',
        'closed_at',
        'created_by',
        'updated_by',
        'closed_by',
    ];

    protected function casts(): array
    {
        return [
            'pr_submitted_at' => 'datetime',
            'part_received_at' => 'datetime',
            'closed_at' => 'datetime',
            'qty' => 'integer',
        ];
    }

    public static function checklistSourceKey(int $machineChecklistId): string
    {
        return "checklist:{$machineChecklistId}";
    }

    public function pmSchedule(): BelongsTo
    {
        return $this->belongsTo(PMSchedule::class);
    }

    public function machineChecklist(): BelongsTo
    {
        return $this->belongsTo(MachineChecklist::class);
    }

    public function sparepart(): BelongsTo
    {
        return $this->belongsTo(Sparepart::class);
    }

    public function closedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function scopeOpen(Builder $query): void
    {
        $query->whereIn('status', self::OPEN_STATUSES);
    }

    public function scopeClosed(Builder $query): void
    {
        $query->whereNotIn('status', self::OPEN_STATUSES);
    }

    /** Area visibility only: every PIC of the area sees the area's items. */
    public function scopeVisibleToUser(Builder $query, User $user, ?string $adminAreaFilter = null): Builder
    {
        return AreaAuthorizationScope::apply($query, $user, 'pm_pending_items.area', null, $adminAreaFilter);
    }

    /** ADMIN manages every area, a KOORDINATOR only their own. */
    public static function canManageArea(User $user, ?string $area): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        return $user->isKoordinator() && $area !== null && $user->area?->name === $area;
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN_STATUSES, true);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    /** Badge tone per DESIGN.md: amber/orange only for statuses that wait on someone. */
    public function statusTone(): string
    {
        return match ($this->status) {
            self::STATUS_OPEN => 'warning',
            self::STATUS_PR_SUBMITTED => 'info',
            self::STATUS_PART_RECEIVED => 'primary',
            self::STATUS_DONE => 'success',
            default => 'neutral',
        };
    }

    public function sourceLabel(): string
    {
        return $this->machineChecklist?->checklist_item ?? 'PM remarks';
    }
}
