<?php

namespace App\Support;

use App\Models\Greasing;

/**
 * Shared look of the weekly greasing grids (one group on Schedule, every
 * group on Full Schedule), so both colour and label a week the same way.
 */
class GreasingGrid
{
    public const CELL = 'grid size-11 place-items-center rounded-sm text-xs font-bold lg:size-7';

    public const FOCUS = 'focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-primary';

    public const STATES = [
        'planned' => ['class' => 'bg-warning text-warning-contrast', 'mark' => '•', 'text' => 'planned'],
        'open' => ['class' => 'bg-warning text-warning-contrast', 'mark' => '•', 'text' => 'planned, not done yet'],
        'done' => ['class' => 'bg-success text-success-contrast', 'mark' => '✓', 'text' => 'done'],
        'late' => ['class' => 'bg-danger text-danger-contrast', 'mark' => '!', 'text' => 'overdue'],
    ];

    /**
     * Month header spans: a week belongs to the month its Monday falls in.
     *
     * @return list<array{label: string, span: int}>
     */
    public static function months(int $year, int $weeksInYear): array
    {
        $months = [];

        for ($w = 1; $w <= $weeksInYear; $w++) {
            $label = Greasing::weekBounds($year, $w)[0]->format('M');
            $last = array_key_last($months);

            if ($last !== null && $months[$last]['label'] === $label) {
                $months[$last]['span']++;
            } else {
                $months[] = ['label' => $label, 'span' => 1];
            }
        }

        return $months;
    }
}
