<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Group extends Model
{
    use Auditable;

    protected $fillable = [
        'name',
        'area_id',
        'greasing_pic',
    ];

    public function machines(): HasMany
    {
        return $this->hasMany(Machine::class);
    }

    public function greasings(): HasMany
    {
        return $this->hasMany(Greasing::class);
    }

    public function greasingPoints(): HasMany
    {
        return $this->hasMany(GreasingPoint::class);
    }

    /**
     * A real FK, backfilled once (see the
     * 2026_09_29_090400_add_area_id_to_groups_table migration) from the same
     * name-matching rule the old Group::inferredArea() used. Groups whose
     * name matched neither WWD nor BUL stay area_id = null — Greasing's
     * "exclude the opposite area" visibility rule depends on that null being
     * preserved rather than defaulted.
     */
    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class);
    }

    /**
     * Groups whose greasing plan a user may see: the area rule of
     * Greasing::scopeVisibleToUser() without its per-PIC narrowing, since
     * the plan is shared by everyone working the group. A group with no
     * area stays visible, as it does there.
     */
    public function scopeGreasingVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->seesAllAreas()) {
            if (($restricted = $user->restrictedAreaNames()) === null) {
                return $query;
            }

            return $query->where(fn (Builder $q) => $q
                ->whereDoesntHave('area')
                ->orWhereHas('area', fn (Builder $qa) => $qa->whereIn('areas.name', $restricted)));
        }

        if ((! $user->isKoordinator() && ! $user->isPic()) || ! $user->area) {
            return $query->whereRaw('0 = 1');
        }

        return $query->where(fn (Builder $q) => $q
            ->whereNull('area_id')
            ->orWhere('area_id', $user->area_id));
    }
}
