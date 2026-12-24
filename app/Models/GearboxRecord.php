<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

/** A gearbox problem handled outside PM. Gearbox Report Data is WWD-only. */
class GearboxRecord extends Model
{
    use Auditable;

    public const AREA = 'WWD';

    /** Types offered for manual records. PM rows are always BREAKDOWN_TYPE_PM. */
    public const BREAKDOWN_TYPES = ['Finding', 'Action PdM', 'Action Audit Oli', 'Accidental Maintenance'];

    public const BREAKDOWN_TYPE_PM = 'PM';

    /** Selectable problems, mapped to their Problem Finding category in the master catalog. */
    public const PROBLEM_CATEGORIES = [
        'Innershaft 1' => 'Innershaft',
        'Innershaft 2' => 'Innershaft',
        'Mainshaft' => 'Mainshaft WWD',
    ];

    protected $fillable = [
        'order_number',
        'machine_id',
        'machine_number',
        'machine_type',
        'action_date',
        'breakdown_type',
        'pic',
        'problem',
        'remarks',
        'created_by',
    ];

    protected $casts = [
        'action_date' => 'date',
    ];

    /**
     * Findings per selectable problem, read from the same master list Fill PM uses.
     *
     * @return array<string, list<string>>
     */
    public static function findingOptions(): array
    {
        $byCategory = MachineProblemFinding::whereIn('category', array_unique(self::PROBLEM_CATEGORIES))
            ->orderBy('finding')
            ->get(['category', 'finding'])
            ->groupBy('category');

        return array_map(
            fn (string $category) => $byCategory->get($category)?->pluck('finding')->unique()->values()->all() ?? [],
            self::PROBLEM_CATEGORIES
        );
    }

    /**
     * `problem` holds one "Problem: Finding" per line, the same shape PM rows are shown in.
     *
     * @param  list<array{problem: string, finding: string}>  $items
     */
    public static function composeProblem(array $items): string
    {
        return implode("\n", array_map(fn (array $item) => $item['problem'].': '.$item['finding'], $items));
    }

    /** @return list<array{problem: string, finding: string}> */
    public function problemItems(): array
    {
        return array_map(function (string $line) {
            [$problem, $finding] = array_pad(explode(': ', $line, 2), 2, '');

            return ['problem' => $problem, 'finding' => $finding];
        }, explode("\n", (string) $this->problem));
    }

    public static function canBeCreatedBy(User $user): bool
    {
        return ($user->isAdmin() || $user->isKoordinator() || $user->isPic())
            && $user->hasArea(self::AREA);
    }

    /** A PIC may only change entries they typed in themselves. */
    public static function allowsManaging(User $user, ?int $createdBy): bool
    {
        if (! self::canBeCreatedBy($user)) {
            return false;
        }

        return ! $user->isPic() || $createdBy === $user->id;
    }

    /** On PM rows "own" means the PM is assigned to that PIC. */
    public static function allowsEditingPmRemarks(User $user, ?string $pmPic): bool
    {
        if (! self::canBeCreatedBy($user)) {
            return false;
        }

        return ! $user->isPic() || strcasecmp((string) $pmPic, $user->name) === 0;
    }

    public function canBeManagedBy(User $user): bool
    {
        return self::allowsManaging($user, $this->created_by);
    }
}
