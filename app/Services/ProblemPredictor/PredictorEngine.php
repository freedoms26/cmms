<?php

namespace App\Services\ProblemPredictor;

/**
 * Deterministic, database-free engine for the AI Machine Problem Predictor.
 *
 * One entry per catalog problem of a machine type, carrying its likeliest finding.
 * A problem's score is how often it shows up on a finished PM of that type,
 * shrunk toward the other types that share the problem name:
 *
 *   score = (k_type + PRIOR * pool_rate) / (n_type + PRIOR)
 *
 * The score is a base frequency, not a calibrated probability.
 *
 * Shapes:
 *   catalog:  type => problemKey => ['problem_id' => int, 'name' => string, 'category' => categoryKey]
 *   findings: categoryKey => [findingId => name]
 *   history:  list of ['pm_id' => int, 'type' => string, 'date' => 'Y-m-d',
 *             'problems' => list of ['key' => problemKey, 'finding_id' => ?int]]
 */
class PredictorEngine
{
    public const VERSION = 'type-frequency-1.0';

    public const PRIOR = 10;      // pseudo-PMs given to the pooled rate

    public const MIN_SAMPLE = 10; // finished PMs (own type + pool) needed to show a number

    public const TOP = 5;

    public const SUFFICIENT = 'SUFFICIENT';

    public const INSUFFICIENT = 'INSUFFICIENT_DATA';

    /** @var array<string, int> */
    private array $pmByType = [];

    /** @var array<string, array<string, int>> */
    private array $problemPms = [];

    /** @var array<string, array<string, array<int, int>>> */
    private array $typeFindings = [];

    /** @var array<string, array<int, int>> */
    private array $categoryFindingCounts = [];

    /** @var array<string, list<array<string, mixed>>> */
    private array $cache = [];

    public function __construct(
        private array $catalog,
        private array $findings,
        array $history,
        private int $prior = self::PRIOR,
    ) {
        foreach ($history as $pm) {
            $type = $pm['type'];
            $this->pmByType[$type] = ($this->pmByType[$type] ?? 0) + 1;

            $keys = [];
            $pairs = [];
            foreach ($pm['problems'] as $row) {
                $keys[$row['key']] = true;
                if ($row['finding_id'] !== null) {
                    $pairs[$row['key'].'|'.$row['finding_id']] = [$row['key'], (int) $row['finding_id']];
                }
            }

            foreach (array_keys($keys) as $key) {
                $this->problemPms[$type][$key] = ($this->problemPms[$type][$key] ?? 0) + 1;
            }

            foreach ($pairs as [$key, $findingId]) {
                $this->typeFindings[$type][$key][$findingId] = ($this->typeFindings[$type][$key][$findingId] ?? 0) + 1;

                $category = $this->catalog[$type][$key]['category'] ?? null;
                if ($category !== null) {
                    $this->categoryFindingCounts[$category][$findingId] = ($this->categoryFindingCounts[$category][$findingId] ?? 0) + 1;
                }
            }
        }
    }

    public static function normalize(?string $text): string
    {
        return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', (string) $text)));
    }

    /**
     * @return array{status: string, entries: list<array<string, mixed>>}
     */
    public function forecast(string $type): array
    {
        $entries = array_values(array_filter($this->scored($type), fn (array $e) => $e['sufficient']));

        return [
            'status' => $entries === [] ? self::INSUFFICIENT : self::SUFFICIENT,
            'entries' => $entries,
        ];
    }

    /**
     * Moves problems backed by machine-specific evidence to the front. No weights are
     * invented: both groups keep their score order, and the scores stay unchanged.
     *
     * @param  list<array{key: string, finding: ?string, reason: string}>  $evidence
     * @return list<array<string, mixed>>
     */
    public function withEvidence(string $type, array $evidence): array
    {
        $byKey = [];
        foreach ($evidence as $item) {
            $byKey[$item['key']][] = $item;
        }

        $backed = [];
        $rest = [];

        foreach ($this->scored($type) as $entry) {
            $items = $byKey[$entry['key']] ?? null;

            if ($items === null) {
                if ($entry['sufficient']) {
                    $rest[] = $entry + ['evidence' => []];
                }

                continue;
            }

            foreach ($items as $item) {
                $match = $this->findingNamed($entry['findings'], $item['finding']);
                if ($match !== null) {
                    $entry['finding_id'] = $match['id'];
                    $entry['finding'] = $match['name'];
                    $entry['finding_share'] = $match['share'];
                    break;
                }
            }

            $backed[] = $entry + ['evidence' => array_values(array_unique(array_column($items, 'reason')))];
        }

        return array_merge($backed, $rest);
    }

    /**
     * Where an Oil Audit follow-up points in the PM catalog. A leak or loose bearing at a
     * numbered capstan names its finding too; the shafts only name the part. Plain Innershaft
     * (saved before the 1/2 split) points at both.
     *
     * @return list<array{key: string, finding: ?string}>
     */
    public static function oilFollowUpTargets(string $problem, string $location): array
    {
        $finding = match (self::normalize($problem)) {
            'bocor oli' => 'bocor',
            'bearing oblak' => 'oblak',
            default => null,
        };
        $location = self::normalize($location);

        if (preg_match('/^kapstan (\d)$/', $location, $m)) {
            return $finding === null ? [] : [['key' => 'capstan '.$m[1], 'finding' => $finding]];
        }

        return match ($location) {
            'mainshaft' => [['key' => 'mainshaft', 'finding' => $finding]],
            'innershaft 1', 'innershaft 2' => [['key' => $location, 'finding' => $finding]],
            'innershaft' => [
                ['key' => 'innershaft 1', 'finding' => $finding],
                ['key' => 'innershaft 2', 'finding' => $finding],
            ],
            default => [],
        };
    }

    /**
     * Every catalog problem of the type, best score first, including the ones without
     * enough data (machine evidence may still point at them).
     *
     * @return list<array<string, mixed>>
     */
    private function scored(string $type): array
    {
        if (isset($this->cache[$type])) {
            return $this->cache[$type];
        }

        $typeTotal = $this->pmByType[$type] ?? 0;
        $entries = [];

        foreach ($this->catalog[$type] ?? [] as $key => $item) {
            $k = $this->problemPms[$type][$key] ?? 0;
            $poolN = 0;
            $poolK = 0;

            foreach ($this->pmByType as $other => $count) {
                if ((string) $other === $type || ! isset($this->catalog[$other][$key])) {
                    continue;
                }
                $poolN += $count;
                $poolK += $this->problemPms[$other][$key] ?? 0;
            }

            $sufficient = $typeTotal + $poolN >= self::MIN_SAMPLE && $k + $poolK > 0;

            // With no other type to borrow from, the type's own rate stands as it is.
            $poolRate = $poolN > 0 ? $poolK / $poolN : ($typeTotal > 0 ? $k / $typeTotal : 0);
            $denominator = $typeTotal + $this->prior;
            $score = $denominator > 0 ? ($k + $this->prior * $poolRate) / $denominator : 0.0;

            $findings = $this->findingShares($type, $key, $item['category']);
            $top = $findings[0] ?? null;

            $entries[] = [
                'key' => $key,
                'problem_id' => $item['problem_id'],
                'problem' => $item['name'],
                'finding_id' => $top['id'] ?? null,
                'finding' => $top['name'] ?? null,
                'finding_share' => $top['share'] ?? null,
                'findings' => $findings,
                'score' => $sufficient ? $score : 0.0,
                'sufficient' => $sufficient,
                'type_hits' => $k,
                'type_total' => $typeTotal,
                'pool_hits' => $poolK,
                'pool_total' => $poolN,
            ];
        }

        usort($entries, fn (array $a, array $b) => [$b['score'], $b['type_hits'], $a['key']] <=> [$a['score'], $a['type_hits'], $b['key']]);

        return $this->cache[$type] = $entries;
    }

    /**
     * Finding mix of a (type, problem), shrunk toward the mix seen across the category.
     *
     * @return list<array{id: int, name: string, share: float}> likeliest first
     */
    private function findingShares(string $type, string $key, string $category): array
    {
        $options = $this->findings[$category] ?? [];
        $categoryCounts = array_intersect_key($this->categoryFindingCounts[$category] ?? [], $options);
        $categoryTotal = array_sum($categoryCounts);

        if ($categoryTotal === 0) {
            return [];
        }

        $own = array_intersect_key($this->typeFindings[$type][$key] ?? [], $options);
        $ownTotal = array_sum($own);
        $denominator = $ownTotal + $this->prior;

        $shares = [];
        foreach ($options as $id => $name) {
            $categoryShare = ($categoryCounts[$id] ?? 0) / $categoryTotal;
            $share = $denominator > 0 ? (($own[$id] ?? 0) + $this->prior * $categoryShare) / $denominator : $categoryShare;
            $shares[] = ['id' => (int) $id, 'name' => $name, 'share' => $share];
        }

        usort($shares, fn (array $a, array $b) => [$b['share'], $a['id']] <=> [$a['share'], $b['id']]);

        return $shares;
    }

    private function findingNamed(array $findings, ?string $name): ?array
    {
        if ($name === null) {
            return null;
        }

        foreach ($findings as $finding) {
            if (self::normalize($finding['name']) === $name) {
                return $finding;
            }
        }

        return null;
    }
}
