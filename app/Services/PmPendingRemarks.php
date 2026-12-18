<?php

namespace App\Services;

use App\Models\PMChecklist;
use App\Models\PmPendingItem;
use App\Models\PmPendingKeyword;
use App\Models\PMSchedule;
use App\Models\User;
use App\Support\AreaAuthorizationScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\HtmlString;

/**
 * Finished-PM remarks (PM header and checklist items) that read like work
 * still waiting: a part on a PR, a job not done yet. Remarks that already
 * have a PmPendingItem (tracked or ignored) are left out.
 *
 * SQL narrows with LIKE so it runs the same on MySQL and SQLite; the
 * word-boundary check runs in PHP, so "pr" does not match "press".
 *
 * @phpstan-type Candidate array{pm_schedule_id: int, machine_checklist_id: ?int, source_key: string, source: string, remark: string, date: ?string, machine_id: ?int, machine_number: ?string, machine_type: ?string, area: ?string, pic: ?string, order_number: ?string}
 */
class PmPendingRemarks
{
    public const PER_PAGE = 25;

    /** Rows read per source before the PHP filter; the period filter keeps this far below in practice. */
    private const SCAN_LIMIT = 3000;

    public const DEFAULT_MONTHS = 6;

    /** @var list<string>|null */
    private ?array $keywords = null;

    /** Keywords from the Keywords tab, read once per request. @return list<string> */
    public function keywords(): array
    {
        return $this->keywords ??= PmPendingKeyword::orderBy('keyword')->pluck('keyword')->all();
    }

    /** @param  list<string>  $keywords */
    public static function pattern(array $keywords): string
    {
        // Keywords are stored with single spaces; any run of whitespace in a remark matches one.
        $words = array_map(fn (string $k) => str_replace(' ', '\s+', preg_quote($k, '/')), $keywords);

        // Letters may not touch the keyword on either side; digits may follow ("PR123").
        return '/(?<![\p{L}\p{N}])('.implode('|', $words).')(?![\p{L}])/iu';
    }

    public function matches(?string $remark): bool
    {
        return $remark !== null && trim($remark) !== '' && $this->keywords() !== []
            && preg_match(self::pattern($this->keywords()), $remark) === 1;
    }

    /** The remark, escaped, with each keyword wrapped in <mark>. */
    public function highlight(string $remark): HtmlString
    {
        if ($this->keywords() === []) {
            return new HtmlString(e($remark));
        }

        return new HtmlString(preg_replace(self::pattern($this->keywords()), '<mark>$1</mark>', e($remark)));
    }

    /**
     * @param  array{area?: ?string, machine?: ?string, from?: ?string, to?: ?string, q?: ?string}  $filters
     * @return LengthAwarePaginator<int, Candidate>
     */
    public function candidates(User $user, array $filters, int $page = 1): LengthAwarePaginator
    {
        $all = $this->keywords() === []
            ? collect()
            : $this->pmRemarks($user, $filters)->concat($this->checklistRemarks($user, $filters));

        $all = $this->withoutTracked($all)
            ->sortByDesc(fn (array $c) => ($c['date'] ?? '').'|'.str_pad((string) $c['pm_schedule_id'], 10, '0', STR_PAD_LEFT))
            ->values();

        return new LengthAwarePaginator(
            $all->forPage($page, self::PER_PAGE)->values(),
            $all->count(),
            self::PER_PAGE,
            $page,
            ['path' => LengthAwarePaginator::resolveCurrentPath(), 'pageName' => 'page'],
        );
    }

    /** @return Collection<int, Candidate> */
    private function pmRemarks(User $user, array $filters): Collection
    {
        $query = PMSchedule::query()
            ->select(['id', 'machine_id', 'machine_number', 'machine_type', 'area', 'pic', 'order_number', 'actual_date', 'remarks'])
            ->whereNotNull('remarks');

        $this->scope($query, $user, $filters, 'pm_schedules', 'pm_schedules.remarks');

        return $query->orderByDesc('actual_date')->limit(self::SCAN_LIMIT)->get()
            ->filter(fn (PMSchedule $pm) => $this->matches($pm->remarks))
            ->map(fn (PMSchedule $pm) => [
                'pm_schedule_id' => $pm->id,
                'machine_checklist_id' => null,
                'source_key' => PmPendingItem::SOURCE_PM,
                'source' => 'PM remarks',
                'remark' => $pm->remarks,
                'date' => $pm->actual_date,
                'machine_id' => $pm->machine_id,
                'machine_number' => $pm->machine_number,
                'machine_type' => $pm->machine_type,
                'area' => $pm->area,
                'pic' => $pm->pic,
                'order_number' => $pm->order_number,
            ])
            ->values();
    }

    /** @return Collection<int, Candidate> */
    private function checklistRemarks(User $user, array $filters): Collection
    {
        $query = PMChecklist::query()
            ->join('pm_schedules', 'pm_schedules.id', '=', 'pm_checklists.pm_schedule_id')
            ->join('machine_checklists', 'machine_checklists.id', '=', 'pm_checklists.machine_checklist_id')
            ->select([
                'pm_checklists.pm_schedule_id',
                'pm_checklists.machine_checklist_id',
                'pm_checklists.remarks',
                'machine_checklists.checklist_item',
                'pm_schedules.machine_id',
                'pm_schedules.machine_number',
                'pm_schedules.machine_type',
                'pm_schedules.area',
                'pm_schedules.pic',
                'pm_schedules.order_number',
                'pm_schedules.actual_date',
            ])
            ->whereNotNull('pm_checklists.remarks');

        $this->scope($query, $user, $filters, 'pm_schedules', 'pm_checklists.remarks');

        return $query->orderByDesc('pm_schedules.actual_date')->limit(self::SCAN_LIMIT)->get()
            ->filter(fn ($row) => $this->matches($row->remarks))
            ->map(fn ($row) => [
                'pm_schedule_id' => (int) $row->pm_schedule_id,
                'machine_checklist_id' => (int) $row->machine_checklist_id,
                'source_key' => PmPendingItem::checklistSourceKey((int) $row->machine_checklist_id),
                'source' => $row->checklist_item,
                'remark' => $row->remarks,
                'date' => $row->actual_date,
                'machine_id' => $row->machine_id,
                'machine_number' => $row->machine_number,
                'machine_type' => $row->machine_type,
                'area' => $row->area,
                'pic' => $row->pic,
                'order_number' => $row->order_number,
            ])
            ->values();
    }

    private function scope(Builder $query, User $user, array $filters, string $pm, string $remarkColumn): void
    {
        AreaAuthorizationScope::apply($query, $user, "{$pm}.area", null, $user->seesAllAreas() ? ($filters['area'] ?? null) : null);

        $query->whereIn("{$pm}.status", PMSchedule::DONE_STATUSES);

        $query->where(function (Builder $q) use ($remarkColumn) {
            foreach ($this->keywords() as $keyword) {
                // Multi-word keywords are matched on their first word here; PHP checks the rest.
                $q->orWhere($remarkColumn, 'like', '%'.strtok($keyword, ' ').'%');
            }
        });

        if (! empty($filters['from'])) {
            $query->whereDate("{$pm}.actual_date", '>=', $filters['from']);
        }

        if (! empty($filters['to'])) {
            $query->whereDate("{$pm}.actual_date", '<=', $filters['to']);
        }

        if (! empty($filters['machine'])) {
            $query->where("{$pm}.machine_number", 'like', '%'.$filters['machine'].'%');
        }

        if (! empty($filters['q'])) {
            $query->where($remarkColumn, 'like', '%'.$filters['q'].'%');
        }
    }

    /**
     * @param  Collection<int, Candidate>  $candidates
     * @return Collection<int, Candidate>
     */
    private function withoutTracked(Collection $candidates): Collection
    {
        if ($candidates->isEmpty()) {
            return $candidates;
        }

        $taken = $candidates->pluck('pm_schedule_id')->unique()->chunk(500)
            ->flatMap(fn (Collection $ids) => PmPendingItem::query()
                ->whereIn('pm_schedule_id', $ids->all())
                ->get(['pm_schedule_id', 'source_key'])
                ->map(fn (PmPendingItem $i) => $i->pm_schedule_id.'|'.$i->source_key))
            ->flip();

        return $candidates->reject(fn (array $c) => $taken->has($c['pm_schedule_id'].'|'.$c['source_key']))->values();
    }
}
