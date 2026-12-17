<?php

namespace App\Console\Commands;

use App\Models\OilAudit;
use App\Services\OilAuditFollowUpService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Closes open low-priority audits (Pantau / Oli Keruh / Glass Burem) that a
 * later action on the same machine should have closed under
 * OilAudit::conditionsClosedBy(), but did not: the action was saved before
 * that rule existed, before the level-finding rule was added, or the older
 * audit arrived later through offline sync.
 *
 * Dry run by default; --apply writes. Each open audit gets a copy of the
 * follow-up on the nearest later audit that closes it. Safely repeatable:
 * audits that already have a follow-up are never touched.
 */
class CloseStaleOilAuditRepeats extends Command
{
    protected $signature = 'oil-audit:close-stale-repeats {--apply : Write the follow-ups (without it, only list what would be closed)}';

    protected $description = 'Close open Pantau / Oli Keruh / Glass Burem audits that a later action on the same machine already settled';

    public function handle(OilAuditFollowUpService $service): int
    {
        $apply = (bool) $this->option('apply');
        $rows = [];

        OilAudit::query()
            ->whereIn('condition', OilAudit::LOW_PRIORITY_CONDITIONS)
            ->whereDoesntHave('followUp')
            ->orderBy('id')
            ->chunkById(200, function ($audits) use ($apply, $service, &$rows) {
                foreach ($audits as $audit) {
                    $closer = $this->nearestCloser($audit);

                    if (! $closer) {
                        continue;
                    }

                    $rows[] = [
                        $audit->machine_number,
                        $audit->audited_at->format('Y-m-d'),
                        $audit->conditionLabel(),
                        $closer->audited_at->format('Y-m-d'),
                        $closer->conditionLabel(),
                    ];

                    if ($apply) {
                        DB::transaction(fn () => $service->copyTo($closer->followUp, $audit));
                    }
                }
            });

        if (empty($rows)) {
            $this->info('No open audit needs closing.');

            return self::SUCCESS;
        }

        $this->table(['Machine', 'Open audit', 'Condition', 'Closed by audit', 'Its condition'], $rows);

        $count = count($rows);
        $apply
            ? $this->info("Closed {$count} audit(s).")
            : $this->warn("Dry run: {$count} audit(s) would be closed. Run again with --apply to write.");

        return self::SUCCESS;
    }

    /**
     * The nearest later audit of the same machine, with a follow-up, whose
     * action closes $audit under OilAudit::conditionsClosedBy().
     */
    private function nearestCloser(OilAudit $audit): ?OilAudit
    {
        $closers = collect(array_keys(OilAudit::CONDITION_LABELS))
            ->filter(fn ($condition) => in_array($audit->condition, OilAudit::conditionsClosedBy($condition), true))
            ->values()
            ->all();

        return OilAudit::query()
            ->where('machine_id', $audit->machine_id)
            ->whereIn('condition', $closers)
            ->where('audited_at', '>', $audit->audited_at)
            ->whereHas('followUp')
            ->with('followUp')
            ->orderBy('audited_at')
            ->orderBy('id')
            ->first();
    }
}
