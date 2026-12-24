<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A machine flagged by an Admin or Koordinator as needing an oil change or a
 * new level glass first. Active while cleared_at is null; closed by hand or
 * by the next oil audit follow-up saved for the machine.
 */
class MachineOilPriority extends Model
{
    use Auditable;

    public const TYPES = [
        'OIL_CHANGE' => 'Ganti Oli',
        'LEVEL_GLASS' => 'Ganti Level Glass',
    ];

    public const CLEARED_MANUAL = 'MANUAL';

    public const CLEARED_FOLLOW_UP = 'FOLLOW_UP';

    protected $fillable = [
        'machine_id',
        'type',
        'marked_by_user_id',
        'marked_by_name',
        'marked_at',
        'cleared_at',
        'cleared_by_name',
        'cleared_reason',
    ];

    protected function casts(): array
    {
        return [
            'marked_at' => 'datetime',
            'cleared_at' => 'datetime',
        ];
    }

    public function machine(): BelongsTo
    {
        return $this->belongsTo(Machine::class);
    }

    public function scopeActive(Builder $query): void
    {
        $query->whereNull('cleared_at');
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }
}
