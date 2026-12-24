<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Collection;

class OilAudit extends Model
{
    use Auditable;

    /**
     * Business rule, not authorization: Oil Audit is permanently a WWD-only
     * module — this is intentional and must not be made dynamic even though
     * Area is now master data. Enforced at the route level via the `area`
     * middleware (see routes/web.php) and, for the offline-sync path, via
     * SyncOperationController::AREA_RESTRICTED_TYPES. Extracted here so the
     * same scope can be reused outside the controller without redefining it
     * a second time.
     */
    public const AREA = 'WWD';

    /**
     * Which machine types are in Oil Audit scope now comes from the same
     * machine_maintenance_requirements master data PMSchedule::
     * requiresOilChange() reads (admin-managed, "requires_oil_change" flag)
     * instead of a second hardcoded list — a separately maintained copy
     * previously drifted out of sync with reality (see OilAuditReportController
     * git history) and silently emptied the Oil Audit report. Area itself
     * stays hardcoded (see AREA docblock above); only the machine-type
     * whitelist is sourced from master data. Deliberately NOT cached
     * (unlike PMSchedule::requiresOilChange()) — this is called across many
     * different query contexts per request/test, and a function-static
     * cache would survive a test's DB rollback and leak stale results into
     * the next test run in the same process.
     *
     * @return array<int, string>
     */
    public static function machineTypes(): array
    {
        return MachineMaintenanceRequirement::query()
            ->where('requires_oil_change', true)
            ->pluck('machine_type')
            ->all();
    }

    public const CONDITION_LABELS = [
        'OKE' => 'Oke',
        'PANTAU' => 'Pantau',
        'HAMPIR_GARIS' => 'Hampir Garis',
        'PAS_GARIS' => 'Pas Garis',
        'KRITIS' => 'Kritis',
        'OLI_KERUH' => 'Oli Keruh/Hitam',
        'GLASS_BUREM' => 'Level Glass Burem',
    ];

    /**
     * Follow-up Problem dropdown — "apa yang rusak".
     */
    public const PROBLEM_OPTIONS = [
        'Bocor Oli',
        'Bearing Oblak',
        'Baut Kendor',
        'Oli Keruh/Hitam',
        'Level Glass Burem',
        'Lainnya',
    ];

    /**
     * Follow-up Finding dropdown — "di bagian mana problem ditemukan".
     */
    public const FINDING_OPTIONS = [
        'Kapstan 1',
        'Kapstan 2',
        'Kapstan 3',
        'Kapstan 4',
        'Mainshaft',
        'Innershaft 1',
        'Innershaft 2',
        'Lainnya',
    ];

    /**
     * Problems that describe the oil / sight-glass condition itself rather
     * than a mechanical part. For these the Finding is not a machine
     * location, so only the generic option is offered.
     */
    public const GENERIC_FINDING_PROBLEMS = [
        'Oli Keruh/Hitam',
        'Level Glass Burem',
        'Lainnya',
    ];

    public const GENERIC_FINDING = 'Lainnya';

    /**
     * Allowed Finding options for a given Problem selection: the full list,
     * or just the generic option for a GENERIC_FINDING_PROBLEMS problem.
     *
     * @return array<int, string>
     */
    public static function findingOptionsFor(?string $problem): array
    {
        return in_array($problem, self::GENERIC_FINDING_PROBLEMS, true)
            ? [self::GENERIC_FINDING]
            : self::FINDING_OPTIONS;
    }

    /*
     * audit_date is deliberately NOT cast: it is the business date as a plain
     * 'Y-m-d' string (set by OilAuditCreateService). A date cast would write
     * 'Y-m-d 00:00:00' on SQLite and no longer match the unique index/lookups.
     */
    protected $fillable = [
        'machine_id',
        'machine_number',
        'machine_type',
        'area',
        'condition',
        'audited_by_user_id',
        'audited_by_name',
        'audited_at',
        'audit_date',
    ];

    protected function casts(): array
    {
        return [
            'audited_at' => 'datetime',
        ];
    }

    public function machine(): BelongsTo
    {
        return $this->belongsTo(Machine::class);
    }

    public function auditor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'audited_by_user_id');
    }

    /**
     * @return HasOne<OilAuditFollowUp, $this>
     */
    public function followUp(): HasOne
    {
        return $this->hasOne(OilAuditFollowUp::class);
    }

    public function scopeRequiringFollowUp(Builder $query): void
    {
        $query->whereIn('condition', self::followUpConditions());
    }

    public static function followUpConditions(): array
    {
        // Conditions that require follow up: include GLASS_BUREM as requested
        return ['HAMPIR_GARIS', 'PAS_GARIS', 'KRITIS', 'OLI_KERUH', 'GLASS_BUREM'];
    }

    /**
     * Low-priority findings that tend to repeat on the same machine: one
     * follow-up on the newest of them also closes the older open ones.
     * PANTAU is included: one action on the newest PANTAU (oil refill and/or
     * full check) closes the older PANTAU audits still waiting.
     */
    public const LOW_PRIORITY_CONDITIONS = ['OLI_KERUH', 'GLASS_BUREM', 'PANTAU'];

    /** Oil level below the line: an action on one of these also settles the PANTAU readings before it. */
    public const LEVEL_FINDING_CONDITIONS = ['HAMPIR_GARIS', 'PAS_GARIS', 'KRITIS'];

    /**
     * Which older open conditions an action on $condition also closes:
     * a low-priority condition closes its own repeats; a level finding
     * closes the PANTAU audits before it (the level was dealt with, so the
     * earlier "watch the level" readings are settled too). Older level
     * findings are never closed this way: each needs its own action.
     *
     * @return array<int, string>
     */
    public static function conditionsClosedBy(string $condition): array
    {
        if (in_array($condition, self::LOW_PRIORITY_CONDITIONS, true)) {
            return [$condition];
        }

        if (in_array($condition, self::LEVEL_FINDING_CONDITIONS, true)) {
            return ['PANTAU'];
        }

        return [];
    }

    /**
     * Older, still-open audits of the same machine that an action on this
     * audit also closes (see conditionsClosedBy()).
     *
     * @return Builder<OilAudit>
     */
    public function olderOpenRepeats(): Builder
    {
        $closes = self::conditionsClosedBy($this->condition);

        $query = self::query()
            ->where('machine_id', $this->machine_id)
            ->whereIn('condition', $closes)
            ->where('id', '!=', $this->id)
            ->where('audited_at', '<', $this->audited_at)
            ->whereDoesntHave('followUp');

        if (empty($closes)) {
            $query->whereRaw('1 = 0');
        }

        return $query;
    }

    /**
     * What was done on a PANTAU audit, for the Action list: null when no
     * action is recorded yet.
     */
    public function pantauActionLabel(): ?string
    {
        $followUp = $this->followUp;

        if ($this->condition !== 'PANTAU' || ! $followUp) {
            return null;
        }

        return match (true) {
            $followUp->refill_oil && $followUp->full_check => 'Oil refilled + full check',
            $followUp->refill_oil => 'Oil refilled',
            default => 'Full check',
        };
    }

    public function needsFollowUp(): bool
    {
        return in_array($this->condition, self::followUpConditions(), true);
    }

    /**
     * PANTAU is monitoring, not a pending finding: it never counts as
     * needing follow-up, but the PIC may still record an action on it
     * (oil refill and/or a full check).
     */
    public function canReceiveAction(): bool
    {
        return $this->needsFollowUp() || $this->condition === 'PANTAU';
    }

    /**
     * Who may correct the recorded condition (a wrong button at audit time):
     * an Admin, or the PIC who made this audit.
     */
    public function canEditConditionBy(User $user): bool
    {
        return $user->isAdmin()
            || ($user->isPic() && $this->audited_by_user_id !== null && $this->audited_by_user_id === $user->id);
    }

    /**
     * Whether switching to $newCondition leaves the saved follow-up without a
     * valid home: Oke needs none, and an oil-refill-only action (no problem or
     * action text) is only valid on PANTAU.
     */
    public function conditionChangeRemovesFollowUp(string $newCondition): bool
    {
        $followUp = $this->followUp;

        if (! $followUp) {
            return false;
        }

        if ($newCondition === 'PANTAU') {
            return false;
        }

        return ! in_array($newCondition, self::followUpConditions(), true) || ! $followUp->full_check;
    }

    /**
     * Consecutive PANTAU audits for a machine, newest first. The count stops
     * at the first audit that is not PANTAU, or at a PANTAU audit that already
     * has an action recorded (the oil was topped up or checked, so the streak
     * starts over).
     */
    public static function pantauStreak(int $machineId): int
    {
        $streak = 0;

        $audits = self::query()
            ->where('machine_id', $machineId)
            ->withExists('followUp')
            ->orderByDesc('audited_at')
            ->orderByDesc('id')
            ->get(['id', 'condition']);

        foreach ($audits as $audit) {
            if ($audit->condition !== 'PANTAU' || $audit->follow_up_exists) {
                break;
            }

            $streak++;
        }

        return $streak;
    }

    /** Streak length at which the entry page asks for an oil refill. */
    public const PANTAU_REFILL_REMINDER_AT = 4;

    /**
     * Machines whose current pantauStreak() is at least PANTAU_REFILL_REMINDER_AT,
     * in one query: the PANTAU audits with no action that have no later "breaking"
     * audit (not PANTAU, or with an action) on the same machine, counted per machine.
     * Same newest-first order as pantauStreak(): audited_at, then id.
     *
     * @return Collection<int, object{machine_id: int, machine_number: string, streak: int, last_audited_at: string}>
     */
    public static function refillDueMachines(Builder $scope): Collection
    {
        return $scope
            ->from('oil_audits as a')
            ->where('a.condition', 'PANTAU')
            ->whereNotExists(fn ($q) => $q->selectRaw('1')
                ->from('oil_audit_follow_ups as f')
                ->whereColumn('f.oil_audit_id', 'a.id'))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')
                ->from('oil_audits as b')
                ->whereColumn('b.machine_id', 'a.machine_id')
                ->where(fn ($later) => $later
                    ->whereColumn('b.audited_at', '>', 'a.audited_at')
                    ->orWhere(fn ($tie) => $tie
                        ->whereColumn('b.audited_at', 'a.audited_at')
                        ->whereColumn('b.id', '>', 'a.id')))
                ->where(fn ($breaks) => $breaks
                    ->where('b.condition', '!=', 'PANTAU')
                    ->orWhereExists(fn ($f) => $f->selectRaw('1')
                        ->from('oil_audit_follow_ups as bf')
                        ->whereColumn('bf.oil_audit_id', 'b.id'))))
            ->groupBy('a.machine_id', 'a.machine_number')
            ->havingRaw('count(*) >= ?', [self::PANTAU_REFILL_REMINDER_AT])
            ->selectRaw('a.machine_id, a.machine_number, count(*) as streak, max(a.audited_at) as last_audited_at')
            ->orderByDesc('streak')
            ->orderBy('a.machine_number')
            ->toBase()
            ->get();
    }

    /**
     * Extracted verbatim from OilAuditController::assertFollowUpAllowed()'s
     * scope guard, so both the online controller and the offline sync
     * handler check the exact same WWD + NDE/NDB scope.
     */
    public function isInAuditScope(): bool
    {
        return $this->area === self::AREA
            && in_array($this->machine_type, self::machineTypes(), true);
    }

    /**
     * Read/UI convenience relation onto the Area master row matching this
     * audit's `area` string. Deliberately NOT named area() — `area` is
     * already a real column on this model, and Eloquent always resolves
     * $model->area to that column, never to a same-named relation method.
     */
    public function areaMaster(): BelongsTo
    {
        return $this->belongsTo(Area::class, 'area', 'name');
    }

    public function conditionLabel(): string
    {
        return self::CONDITION_LABELS[$this->condition] ?? $this->condition;
    }

    public function conditionColor(): array
    {
        // One shade per condition, used for the badge, the timeline dot, and the history bar,
        // so a condition reads as the same colour wherever it appears. Every shade carries
        // white label text at 4.5:1 or better (WCAG AA for the 12px badge).
        return match ($this->condition) {
            'OKE' => ['badge' => 'bg-emerald-600 text-white', 'dot' => 'bg-emerald-600', 'bar' => 'bg-emerald-600'],
            'PANTAU' => ['badge' => 'bg-amber-700 text-white', 'dot' => 'bg-amber-700', 'bar' => 'bg-amber-700'],
            'HAMPIR_GARIS' => ['badge' => 'bg-orange-700 text-white', 'dot' => 'bg-orange-700', 'bar' => 'bg-orange-700'],
            'PAS_GARIS' => ['badge' => 'bg-rose-500 text-white', 'dot' => 'bg-rose-500', 'bar' => 'bg-rose-500'],
            'KRITIS' => ['badge' => 'bg-red-700 text-white', 'dot' => 'bg-red-700', 'bar' => 'bg-red-700'],
            // New conditions: give OLI_KERUH a monitoring color and GLASS_BUREM a follow-up color
            'OLI_KERUH' => ['badge' => 'bg-amber-800 text-white', 'dot' => 'bg-amber-800', 'bar' => 'bg-amber-800'],
            'GLASS_BUREM' => ['badge' => 'bg-rose-600 text-white', 'dot' => 'bg-rose-600', 'bar' => 'bg-rose-600'],
            default => ['badge' => 'bg-slate-500 text-white', 'dot' => 'bg-slate-500', 'bar' => 'bg-slate-500'],
        };
    }
}
