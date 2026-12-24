<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One greasing point of the weekly Greasing module: a machine part of one
 * machine type within one group, with its interval and lubricant. The weeks
 * it is planned in live in greasing_point_weeks, per year.
 */
class GreasingPoint extends Model
{
    use Auditable;

    public const METHODS = ['Nipple', 'Spray', 'Brush', 'Rub'];

    protected $fillable = [
        'group_id',
        'machine_type',
        'machine_range',
        'part_name',
        'interval_weeks',
        'amount',
        'method',
        'lubricant_type',
        'start_week',
        'is_active',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'interval_weeks' => 'integer',
            'start_week' => 'integer',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }

    public function weeks(): HasMany
    {
        return $this->hasMany(GreasingPointWeek::class);
    }

    /**
     * Replaces this point's planned weeks for $year, continuing the cycle:
     * from the last week planned before $year (import or plan grid edits
     * included), every interval_weeks across year ends, up to the last ISO
     * week of $year. A point with no earlier plan starts at start_week.
     * Returns the weeks written.
     *
     * @return list<int>
     */
    public function fillWeeksFromInterval(int $year): array
    {
        $this->weeks()->where('year', $year)->delete();

        if ($this->interval_weeks < 1) {
            return [];
        }

        // 0: the cycle skips $year entirely (interval longer than a year).
        $firstWeek = $this->firstWeekContinuingInto($year) ?? $this->start_week;
        $lastWeek = Greasing::weeksInYear($year);

        if (! $firstWeek || $firstWeek > $lastWeek) {
            return [];
        }

        // Not range(): it throws when the interval is longer than what is left of the year.
        $weeks = [];
        for ($week = $firstWeek; $week <= $lastWeek; $week += $this->interval_weeks) {
            $weeks[] = $week;
        }

        $this->weeks()->createMany(array_map(fn (int $week) => ['year' => $year, 'week' => $week], $weeks));

        return $weeks;
    }

    /**
     * The first week of $year in the cycle of the last earlier planned week;
     * 0 when the cycle jumps over $year; null when nothing was planned before.
     */
    private function firstWeekContinuingInto(int $year): ?int
    {
        $last = $this->weeks()
            ->where('year', '<', $year)
            ->orderByDesc('year')
            ->orderByDesc('week')
            ->first();

        if (! $last) {
            return null;
        }

        [$monday] = Greasing::weekBounds($last->year, $last->week);

        do {
            $monday = $monday->addWeeks($this->interval_weeks);
        } while ($monday->isoWeekYear() < $year);

        return $monday->isoWeekYear() === $year ? $monday->isoWeek() : 0;
    }
}
