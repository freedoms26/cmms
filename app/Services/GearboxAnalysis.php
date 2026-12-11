<?php

namespace App\Services;

use App\Models\GearboxRecord;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Counts for the Gearbox Report Data Analysis tab, over the same filtered rows as the Data tab.
 * A case is one report row. A problem occurrence is one "Part: Finding" line, so a case can hold several.
 */
class GearboxAnalysis
{
    private const TOP = 10;

    public function __construct(private GearboxReportQuery $report) {}

    /**
     * @param  array{search?: string, year?: ?int, months?: list<int>, machine_type?: ?string}  $filters
     */
    public function build(array $filters, ?CarbonImmutable $today = null): array
    {
        $rows = $this->rowsWithProblems($filters);
        $lines = $rows->flatMap(fn (object $row) => $this->problemLines($row->problem));
        $perMachine = $rows->groupBy('machine_number');
        $repeated = $perMachine->filter(fn (Collection $cases) => $cases->count() >= 2);

        return [
            'summary' => [
                'cases' => $rows->count(),
                'machines' => $perMachine->count(),
                'repeated_machines' => $repeated->count(),
                'problem_lines' => $lines->count(),
            ],
            'byPart' => $this->ranked(
                collect(array_keys(GearboxRecord::PROBLEM_CATEGORIES))
                    ->mapWithKeys(fn (string $part) => [$part => $lines->where('part', $part)->count()])
                    ->union($lines->pluck('part')->countBy())
            ),
            'byPartFinding' => $this->ranked(
                $lines->map(fn (array $line) => $line['finding'] === '' ? $line['part'] : $line['part'].': '.$line['finding'])->countBy()
            )->take(self::TOP)->values(),
            'repeatedMachines' => $repeated
                ->map(fn (Collection $cases, $machine) => [
                    'label' => (string) $machine,
                    'count' => $cases->count(),
                    'machine_type' => $cases->pluck('machine_type')->filter()->first(),
                    'last_date' => Carbon::parse($cases->max('action_date')),
                ])
                ->sortBy([['count', 'desc'], ['label', 'asc']])
                ->take(self::TOP)
                ->values(),
            'byBreakdownType' => $this->ranked($rows->pluck('breakdown_type')->map(fn ($t) => $t ?: 'Not set')->countBy())->values(),
            'byMachineType' => $this->ranked($rows->pluck('machine_type')->map(fn ($t) => $t ?: 'Not set')->countBy())->take(self::TOP)->values(),
            'monthly' => $this->monthly($rows, $filters['year'] ?? null, $today ?? CarbonImmutable::today()),
        ];
    }

    private function rowsWithProblems(array $filters): Collection
    {
        $rows = $this->report->rows($filters)->get();
        $ids = fn (string $source) => $rows->where('source', $source)->pluck('id')->all();
        $pm = $this->report->pmProblemText($ids(GearboxReportQuery::SOURCE_PM));
        $audit = $this->report->auditProblemText($ids(GearboxReportQuery::SOURCE_AUDIT));

        return $rows->each(function (object $row) use ($pm, $audit) {
            $row->problem = match ($row->source) {
                GearboxReportQuery::SOURCE_PM => $pm->get($row->id),
                GearboxReportQuery::SOURCE_AUDIT => $audit->get($row->id),
                default => $row->problem,
            };
        });
    }

    /** @return Collection<int, array{part: string, finding: string}> */
    private function problemLines(?string $text): Collection
    {
        return collect(explode("\n", (string) $text))
            ->map(fn (string $line) => trim($line))
            ->filter()
            ->map(function (string $line) {
                [$part, $finding] = array_pad(explode(': ', $line, 2), 2, '');

                return ['part' => trim($part), 'finding' => trim($finding)];
            })
            ->values();
    }

    /**
     * Highest count first, ties in alphabetical order so the ranking never shuffles between loads.
     *
     * @param  Collection<string, int>  $counts
     * @return Collection<int, array{label: string, count: int}>
     */
    private function ranked(Collection $counts): Collection
    {
        return $counts
            ->map(fn (int $count, $label) => ['label' => (string) $label, 'count' => $count])
            ->sortBy([['count', 'desc'], ['label', 'asc']])
            ->values();
    }

    /** Twelve months: the chosen year, or the twelve up to this month when no year is chosen. */
    private function monthly(Collection $rows, ?int $year, CarbonImmutable $today): Collection
    {
        $start = $year
            ? CarbonImmutable::create($year, 1, 1)
            : $today->startOfMonth()->subMonths(11);

        $counts = $rows->countBy(fn (object $row) => Carbon::parse($row->action_date)->format('Y-m'));

        return collect(range(0, 11))->map(function (int $offset) use ($start, $counts) {
            $month = $start->addMonths($offset);

            return [
                'key' => $month->format('Y-m'),
                // The year shows where it changes, so a window across New Year stays readable.
                'short' => $offset === 0 || $month->month === 1 ? $month->format('M Y') : $month->format('M'),
                'label' => $month->format('F Y'),
                'count' => $counts->get($month->format('Y-m'), 0),
            ];
        });
    }
}
