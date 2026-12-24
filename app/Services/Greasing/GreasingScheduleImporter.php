<?php

namespace App\Services\Greasing;

use App\Models\GreasingPoint;
use App\Models\Group;
use Illuminate\Support\Facades\DB;

/**
 * Imports the "SCHEDULE GREASING BUL & WWD <year>" form (as read by
 * GreasingWorkbookReader) into greasing_points + greasing_point_weeks, then
 * generates the weekly jobs for that year.
 *
 * Form layout, repeated once per group block:
 *   header row:  C = "PIC", D = "Machine", ... K.. = "WEEK"
 *   number row:  K.. = 1, 2, 3 ... 52 (maps columns to weeks)
 *   data rows:   C = group (first row only), D = machine range, E = machine
 *                type (first row of each type), F = part, G = interval (week),
 *                H = amount (gr), I = method, J = lubricant type,
 *                week columns filled yellow = planned.
 * A part with no yellow week and a filled (grey) part cell is inactive.
 *
 * For every group in the file the year's planned weeks are replaced, so a
 * part removed from the form loses its weeks too. Points are matched on
 * (group, machine type, part) and never deleted.
 */
class GreasingScheduleImporter
{
    private const COL_GROUP = 3;      // C

    private const COL_RANGE = 4;      // D

    private const COL_TYPE = 5;       // E

    private const COL_PART = 6;       // F

    private const COL_INTERVAL = 7;   // G

    private const COL_AMOUNT = 8;     // H

    private const COL_METHOD = 9;     // I

    private const COL_LUBRICANT = 10; // J

    private const FIRST_WEEK_COL = 11; // K

    public function __construct(private GreasingScheduleGenerator $generator) {}

    /**
     * @param  array<int, array{values: array<int, mixed>, yellow: list<int>, filled: list<int>}>  $grid
     * @return array{year: ?int, groups: list<string>, missing_groups: list<string>, created: int, updated: int, inactive: int, weeks: int, jobs_created: int, errors: list<string>}
     */
    public function import(array $grid, ?int $fallbackYear = null): array
    {
        $result = [
            'year' => null,
            'groups' => [],
            'missing_groups' => [],
            'created' => 0,
            'updated' => 0,
            'inactive' => 0,
            'weeks' => 0,
            'jobs_created' => 0,
            'errors' => [],
        ];

        $year = $this->findYear($grid) ?? $fallbackYear;

        if (! $year) {
            $result['errors'][] = 'Year not found. The title must end with the year (e.g. "SCHEDULE GREASING BUL & WWD 2027"), or pick a year in the form.';

            return $result;
        }

        $result['year'] = $year;
        [$rows, $errors] = $this->parse($grid);
        $result['errors'] = $errors;

        if ($rows === []) {
            $result['errors'][] = 'No greasing point found. Check that the file uses the schedule greasing form.';

            return $result;
        }

        $groupsByKey = Group::all()->keyBy(fn (Group $group) => self::groupKey($group->name));
        $byGroup = collect($rows)->groupBy('group');

        DB::transaction(function () use ($byGroup, $groupsByKey, $year, &$result) {
            foreach ($byGroup as $groupName => $groupRows) {
                $group = $groupsByKey->get(self::groupKey($groupName));

                if (! $group) {
                    $result['missing_groups'][] = $groupName;

                    continue;
                }

                $result['groups'][] = $group->name;
                $this->importGroup($group, $groupRows->all(), $year, $result);
            }

            foreach ($result['groups'] as $groupName) {
                $groupId = $groupsByKey->get(self::groupKey($groupName))->id;
                $result['jobs_created'] += $this->generator->generate($year, $groupId)['created'];
            }
        });

        return $result;
    }

    /**
     * Case, spaces, punctuation and leading zeros are ignored, so "Bul 9",
     * "BUL 09" and "bul-09" all name the same group.
     */
    public static function groupKey(string $name): string
    {
        $key = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $name));

        return preg_replace_callback('/\d+/', fn ($m) => str_pad(ltrim($m[0], '0') ?: '0', 2, '0', STR_PAD_LEFT), $key);
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private function importGroup(Group $group, array $rows, int $year, array &$result): void
    {
        $existing = $group->greasingPoints()->get()
            ->keyBy(fn (GreasingPoint $point) => self::pointKey($point->machine_type, $point->part_name));

        $weeksByPoint = [];

        foreach ($rows as $row) {
            $key = self::pointKey($row['machine_type'], $row['part_name']);
            $attributes = [
                'machine_range' => $row['machine_range'],
                'interval_weeks' => $row['interval_weeks'],
                'amount' => $row['amount'],
                'method' => $row['method'],
                'lubricant_type' => $row['lubricant_type'],
                'is_active' => ! $row['inactive'],
                'sort_order' => $row['sort_order'],
            ];

            if ($point = $existing->get($key)) {
                // The same part listed twice for one type: merge its weeks.
                if (! isset($weeksByPoint[$point->id])) {
                    $point->update($attributes + ['start_week' => $row['weeks'][0] ?? $point->start_week]);
                    $result['updated']++;
                }
            } else {
                $point = $group->greasingPoints()->create($attributes + [
                    'machine_type' => $row['machine_type'],
                    'part_name' => $row['part_name'],
                    'start_week' => $row['weeks'][0] ?? null,
                ]);
                $existing->put($key, $point);
                $result['created']++;
            }

            if ($row['inactive']) {
                $result['inactive']++;
            }

            $weeksByPoint[$point->id] = array_merge($weeksByPoint[$point->id] ?? [], $row['weeks']);
        }

        DB::table('greasing_point_weeks')
            ->where('year', $year)
            ->whereIn('greasing_point_id', $existing->pluck('id'))
            ->delete();

        $now = now();
        $insert = [];

        foreach ($weeksByPoint as $pointId => $weeks) {
            foreach (array_unique($weeks) as $week) {
                $insert[] = ['greasing_point_id' => $pointId, 'year' => $year, 'week' => $week, 'created_at' => $now, 'updated_at' => $now];
            }
        }

        foreach (array_chunk($insert, 500) as $chunk) {
            DB::table('greasing_point_weeks')->insert($chunk);
        }

        $result['weeks'] += count($insert);
    }

    /**
     * @return array{0: list<array<string, mixed>>, 1: list<string>}
     */
    private function parse(array $grid): array
    {
        $rows = [];
        $errors = [];
        $weekColumns = $this->defaultWeekColumns();
        $inBlock = false;
        $group = null;
        $type = null;
        $range = null;
        $order = 0;

        ksort($grid);

        foreach ($grid as $rowNumber => $row) {
            $values = $row['values'];
            $groupCell = self::text($values[self::COL_GROUP] ?? null);

            if (strcasecmp($groupCell, 'PIC') === 0) {
                $inBlock = true;
                $type = null;
                $range = null;

                continue;
            }

            if ($inBlock && (int) ($values[self::FIRST_WEEK_COL] ?? 0) === 1) {
                $weekColumns = $this->weekColumnsFrom($values);

                continue;
            }

            if (! $inBlock) {
                continue;
            }

            if ($groupCell !== '') {
                // The form number under the last block ("853- MTN -F1 - 047") ends the table.
                if (preg_match('/MTN/i', $groupCell)) {
                    $inBlock = false;

                    continue;
                }

                $group = $groupCell;
            }

            if (($t = self::text($values[self::COL_TYPE] ?? null)) !== '') {
                $type = $t;
            }

            if (($r = self::text($values[self::COL_RANGE] ?? null)) !== '') {
                $range = $r;
            }

            $part = self::text($values[self::COL_PART] ?? null);

            if ($part === '') {
                continue;
            }

            if (! $group || ! $type) {
                $errors[] = "Row {$rowNumber}: \"{$part}\" has no group or machine type above it.";

                continue;
            }

            $interval = $values[self::COL_INTERVAL] ?? null;

            if (! is_numeric($interval) || (int) $interval < 1) {
                $errors[] = "Row {$rowNumber}: \"{$part}\" ({$group}, {$type}) has no valid interval.";

                continue;
            }

            $weeks = collect($row['yellow'])
                ->map(fn (int $col) => $weekColumns[$col] ?? null)
                ->filter()
                ->unique()
                ->sort()
                ->values()
                ->all();

            $rows[] = [
                'group' => $group,
                'machine_type' => $type,
                'machine_range' => $range,
                'part_name' => $part,
                'interval_weeks' => (int) $interval,
                'amount' => self::amount($values[self::COL_AMOUNT] ?? null),
                'method' => self::text($values[self::COL_METHOD] ?? null) ?: null,
                'lubricant_type' => self::text($values[self::COL_LUBRICANT] ?? null) ?: null,
                'weeks' => $weeks,
                'inactive' => $weeks === [] && in_array(self::COL_PART, $row['filled'], true),
                'sort_order' => ++$order,
            ];
        }

        return [$rows, $errors];
    }

    private function findYear(array $grid): ?int
    {
        foreach ($grid as $row) {
            foreach ($row['values'] as $value) {
                if (is_string($value) && preg_match('/SCHEDULE\s+GREASING.*?\b(20\d{2})\b/i', $value, $m)) {
                    return (int) $m[1];
                }
            }
        }

        return null;
    }

    /** @return array<int, int> column index => week */
    private function defaultWeekColumns(): array
    {
        $map = [];

        for ($week = 1; $week <= 53; $week++) {
            $map[self::FIRST_WEEK_COL + $week - 1] = $week;
        }

        return $map;
    }

    /** @return array<int, int> column index => week */
    private function weekColumnsFrom(array $values): array
    {
        $map = [];

        foreach ($values as $col => $value) {
            if ($col >= self::FIRST_WEEK_COL && is_numeric($value) && (int) $value >= 1 && (int) $value <= 53) {
                $map[$col] = (int) $value;
            }
        }

        return $map ?: $this->defaultWeekColumns();
    }

    private static function pointKey(string $type, string $part): string
    {
        return mb_strtolower(trim($type)).'|'.mb_strtolower(trim($part));
    }

    private static function text(mixed $value): string
    {
        return trim(preg_replace('/\s+/', ' ', (string) $value));
    }

    /** 3 -> "3", 1.5 -> "1.5", "3+5" -> "3+5". */
    private static function amount(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_numeric($value)) {
            return rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.');
        }

        return self::text($value) ?: null;
    }
}
