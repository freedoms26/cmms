<?php

namespace App\Console\Commands;

use App\Models\PMSchedule;
use App\Services\PicDisciplineEntryGenerator;
use Illuminate\Console\Command;

/**
 * One-time (but safely repeatable) backfill for PM Schedules that were
 * already completed (actual_date set) before the Kedisiplinan PIC feature
 * existed — PicDisciplineEntryGenerator normally only runs reactively from
 * PMChecklistSaveService::save() when a checklist is saved, so a schedule
 * finished before that hook existed never got its entries generated.
 * Idempotent: generateFor() uses firstOrNew per (pm_schedule_id,
 * item_type_id), so re-running this never duplicates rows.
 */
class BackfillPicDisciplineEntries extends Command
{
    protected $signature = 'pic-discipline:backfill';

    protected $description = 'Generate PIC discipline entries for PM schedules that were completed before this feature existed';

    public function handle(PicDisciplineEntryGenerator $generator): int
    {
        $count = 0;

        PMSchedule::query()
            ->whereNotNull('actual_date')
            ->chunkById(100, function ($schedules) use ($generator, &$count) {
                foreach ($schedules as $schedule) {
                    $generator->generateFor($schedule);
                    $count++;
                }
            });

        $this->info("Generated PIC discipline entries for {$count} PM schedule(s).");

        return self::SUCCESS;
    }
}
