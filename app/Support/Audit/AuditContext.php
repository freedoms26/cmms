<?php

namespace App\Support\Audit;

/**
 * Per-request audit state. While an import or another bulk operation runs,
 * model events are counted here instead of written one row each, so the
 * operation lands in the trail as a single entry with the totals.
 */
class AuditContext
{
    private bool $aggregating = false;

    /** @var array<class-string, array<string, int>> */
    private array $counts = [];

    public function startAggregating(): void
    {
        $this->aggregating = true;
        $this->counts = [];
    }

    /**
     * @return array<class-string, array<string, int>>
     */
    public function stopAggregating(): array
    {
        $counts = $this->counts;

        $this->aggregating = false;
        $this->counts = [];

        return $counts;
    }

    public function isAggregating(): bool
    {
        return $this->aggregating;
    }

    /**
     * @param  class-string  $modelClass
     */
    public function count(string $modelClass, string $event): void
    {
        $this->counts[$modelClass][$event] = ($this->counts[$modelClass][$event] ?? 0) + 1;
    }
}
