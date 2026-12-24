<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Support\AreaAuthorizationScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One measurement result on the Data Predictive tab. */
class PredictiveData extends Model
{
    use Auditable;

    protected $table = 'predictive_data';

    /** Column order of the table, the form, the template and the import file. */
    public const COLUMNS = [
        'machine_number' => 'Machine Number',
        'machine_type' => 'Machine Type',
        'periode' => 'Periode',
        'year' => 'Year',
        'failure_description' => 'Failure Description',
        'grade' => 'Grade',
        'fault_id' => 'Fault ID',
        'recommendation' => 'Recommendation',
        'pic_analyze' => 'PIC analyze',
        'date_measure' => 'Date measure',
        'order_number' => 'Order Number',
        'category' => 'Predictive Type',
    ];

    /** Frozen once the row has produced a WO. */
    public const LOCKED_AFTER_WO = ['machine_number', 'date_measure', 'order_number', 'category'];

    public const FAULT_GRADE = 'fault';

    public const WO_CREATED = 'created';

    public const WO_DELETED = 'deleted';

    public const WO_NOT_FAULT = 'not_fault';

    public const WO_NO_ORDER = 'no_order';

    public const WO_NO_DESCRIPTION = 'no_description';

    public const WO_ORDER_TAKEN = 'order_taken';

    public const WO_PENDING = 'pending';

    protected $fillable = [
        'machine_id',
        'machine_number',
        'area',
        'machine_type',
        'periode',
        'year',
        'failure_description',
        'grade',
        'fault_id',
        'recommendation',
        'pic_analyze',
        'date_measure',
        'order_number',
        'category',
        'work_order_id',
        'wo_created_at',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'machine_id' => 'integer',
            'work_order_id' => 'integer',
            'year' => 'integer',
            'date_measure' => 'date',
            'wo_created_at' => 'datetime',
        ];
    }

    /** Accepts "Vibration", "Air Leaked", "Air Leak" or the stored constant; null when unknown. */
    public static function categoryFromText(string $text): ?string
    {
        return match (preg_replace('/[^a-z]/', '', mb_strtolower($text))) {
            'vibration' => PredictiveWorkOrder::CATEGORY_VIBRATION,
            'airleaked', 'airleak' => PredictiveWorkOrder::CATEGORY_AIR_LEAKED,
            default => null,
        };
    }

    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(PredictiveWorkOrder::class, 'work_order_id');
    }

    public function categoryLabel(): string
    {
        return PredictiveWorkOrder::CATEGORIES[$this->category] ?? $this->category;
    }

    public function hasProducedWorkOrder(): bool
    {
        return $this->wo_created_at !== null;
    }

    public function isFault(): bool
    {
        return mb_strtolower(trim((string) $this->grade)) === self::FAULT_GRADE;
    }

    /**
     * Why the row does or does not have a WO. `order_used` is loaded by
     * scopeWithOrderUsage() so a list does not query once per row.
     */
    public function woState(): string
    {
        return match (true) {
            $this->work_order_id !== null => self::WO_CREATED,
            $this->hasProducedWorkOrder() => self::WO_DELETED,
            ! $this->isFault() => self::WO_NOT_FAULT,
            blank($this->order_number) => self::WO_NO_ORDER,
            blank($this->failure_description) => self::WO_NO_DESCRIPTION,
            (bool) $this->getAttribute('order_used') => self::WO_ORDER_TAKEN,
            default => self::WO_PENDING,
        };
    }

    public function scopeWithOrderUsage(Builder $query): Builder
    {
        return $query
            ->select($this->getTable().'.*')
            ->selectSub(
                PredictiveWorkOrder::query()
                    ->selectRaw('1')
                    ->whereColumn('predictive_work_orders.order_number', $this->getTable().'.order_number')
                    ->limit(1),
                'order_used'
            );
    }

    public function scopeVisibleToUser(Builder $query, User $user, ?string $adminAreaFilter = null): Builder
    {
        return AreaAuthorizationScope::apply(
            $query,
            $user,
            $query->getModel()->getTable().'.area',
            null,
            $adminAreaFilter,
        );
    }

    /** ADMIN may manage every area, a KOORDINATOR only their own. */
    public function isManageableBy(User $user): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        return $user->isKoordinator() && $user->area?->name === $this->area;
    }
}
