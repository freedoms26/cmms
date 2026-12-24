<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OilAuditFollowUp extends Model
{
    use Auditable;

    /** Only this problem, found on a shaft, counts as a gearbox problem. */
    public const GEARBOX_PROBLEM = 'Bearing Oblak';

    public static function isGearboxFinding(string $problem, ?string $finding): bool
    {
        return $problem === self::GEARBOX_PROBLEM && PMSchedule::matchesGearboxKeyword($finding);
    }

    protected $fillable = [
        'oil_audit_id',
        'refill_oil',
        'full_check',
        'gearbox_problem',
        'problem',
        'action_taken',
        'pic_user_id',
        'pic_name',
        'actioned_at',
    ];

    protected function casts(): array
    {
        return [
            'actioned_at' => 'datetime',
            'refill_oil' => 'boolean',
            'full_check' => 'boolean',
        ];
    }

    public function oilAudit(): BelongsTo
    {
        return $this->belongsTo(OilAudit::class);
    }

    public function pic(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pic_user_id');
    }

    public function problems(): HasMany
    {
        return $this->hasMany(OilAuditFollowUpProblem::class);
    }
}
