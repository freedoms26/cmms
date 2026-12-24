<?php

namespace App\Services\Greasing;

use App\Models\Greasing;
use App\Models\GreasingItem;
use App\Models\GreasingPoint;
use App\Models\Group;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Turns the planned weeks of the greasing points (greasing_point_weeks) into
 * weekly jobs: one `greasings` row per group per ISO week, with one
 * `greasing_items` line per point due that week.
 *
 * Safe to run again at any time. Done items are never changed or removed,
 * so re-importing or editing the plan cannot erase work already recorded.
 */
class GreasingScheduleGenerator
{
    /**
     * @return array{created: int, deleted: int}
     */
    public function generate(int $year, ?int $groupId = null): array
    {
        return DB::transaction(function () use ($year, $groupId) {
            $planned = $this->plannedPoints($year, $groupId);

            $jobs = Greasing::weekly()
                ->where('year', $year)
                ->when($groupId, fn ($q) => $q->where('group_id', $groupId))
                ->with('items')
                ->get()
                ->keyBy(fn (Greasing $job) => $job->group_id.'-'.$job->week);

            $created = 0;
            $deleted = 0;

            foreach ($planned as $key => $points) {
                $job = $jobs->pull($key);

                if (! $job) {
                    $job = $this->createJob($year, $points->first()->group_id, (int) explode('-', $key)[1]);
                    $created++;
                }

                $this->syncItems($job, $points);
            }

            // Jobs left over have nothing planned any more.
            foreach ($jobs as $job) {
                $this->syncItems($job, collect());

                if ($this->isDisposable($job)) {
                    $job->delete();
                    $deleted++;
                }
            }

            return ['created' => $created, 'deleted' => $deleted];
        });
    }

    /**
     * Active points planned in $year, grouped by "group_id-week".
     *
     * @return Collection<string, Collection<int, GreasingPoint>>
     */
    private function plannedPoints(int $year, ?int $groupId): Collection
    {
        $planned = collect();

        GreasingPoint::query()
            ->where('is_active', true)
            ->when($groupId, fn ($q) => $q->where('group_id', $groupId))
            ->with(['weeks' => fn ($q) => $q->where('year', $year)])
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->each(function (GreasingPoint $point) use ($planned) {
                foreach ($point->weeks as $week) {
                    $key = $point->group_id.'-'.$week->week;
                    $planned->put($key, ($planned->get($key) ?? collect())->push($point));
                }
            });

        return $planned;
    }

    private function createJob(int $year, int $groupId, int $week): Greasing
    {
        [$plan, $due] = Greasing::weekBounds($year, $week);

        return Greasing::create([
            'group_id' => $groupId,
            'pic' => Group::whereKey($groupId)->value('greasing_pic'),
            'cycle' => sprintf('W%02d', $week),
            'year' => $year,
            'week' => $week,
            'plan_date' => $plan->toDateString(),
            'due_date' => $due->toDateString(),
            'status' => 'OPEN',
        ])->setRelation('items', collect());
    }

    /**
     * @param  Collection<int, GreasingPoint>  $points
     */
    private function syncItems(Greasing $job, Collection $points): void
    {
        $items = $job->items->keyBy('greasing_point_id');
        $wanted = $points->keyBy('id');

        foreach ($wanted as $pointId => $point) {
            $item = $items->get($pointId);

            if ($item?->is_done) {
                continue;
            }

            $snapshot = [
                'machine_type' => $point->machine_type,
                'part_name' => $point->part_name,
                'amount' => $point->amount,
                'method' => $point->method,
                'lubricant_type' => $point->lubricant_type,
            ];

            $item
                ? $item->update($snapshot)
                : $job->items()->create($snapshot + ['greasing_point_id' => $pointId]);
        }

        $job->items
            ->reject(fn (GreasingItem $item) => $item->is_done || $wanted->has($item->greasing_point_id))
            ->each->delete();

        $job->unsetRelation('items');
        $job->syncStatusFromItems();
    }

    /** An empty job nobody has touched can go; anything with history stays. */
    private function isDisposable(Greasing $job): bool
    {
        return ! $job->items()->exists()
            && ! $job->start_time
            && ! $job->findings()->exists();
    }
}
