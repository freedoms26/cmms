<?php

namespace App\Services;

use App\Models\MachineChecklist;
use App\Models\PMChecklist;
use App\Models\PMSchedule;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * PM checklist save — extracted verbatim from
 * PMScheduleController::saveChecklist() / updatePMStatus() /
 * validatePMCompleted() so the business logic can later be reused by an
 * offline sync replay without duplicating the rule.
 *
 * The existing Fill PM UX saves measurements/problems/spareparts (see
 * PMScheduleSaveService) and the checklist as two separate steps/requests.
 * This extraction intentionally preserves that behavior rather than
 * merging them into a single transaction.
 *
 * Matches the original method's exact (non-atomic) shape: only the
 * checklist delete/recreate runs inside DB::transaction(); the
 * actual_date-from-last-session update and the status recalculation run
 * afterwards, same as before.
 */
class PMChecklistSaveService
{
    public function __construct(
        private PicDisciplineEntryGenerator $disciplineEntryGenerator = new PicDisciplineEntryGenerator
    ) {}

    /**
     * Fields required before a PM checklist may be saved. Read-only check,
     * safe to reuse for offline validation too.
     *
     * @return array<int, string>
     */
    public function completionErrors(PMSchedule $pmSchedule): array
    {
        $errors = [];

        if ($pmSchedule->requiresOilChange() && blank($pmSchedule->oil_change)) {
            $errors[] = 'Oil Change';
        }

        if (blank($pmSchedule->greasing)) {
            $errors[] = 'Greasing';
        }

        if (blank($pmSchedule->wo_zsbp)) {
            $errors[] = 'WO ZSBP';
        }

        if (blank($pmSchedule->remarks)) {
            $errors[] = 'Remarks';
        }

        if ($pmSchedule->workSessions()->exists()) {
            if ($pmSchedule->workSessions()
                ->where(fn ($q) => $q->whereNull('end_time')->orWhere('end_time', ''))
                ->exists()) {
                $errors[] = 'End Time';
            }
        } elseif (blank($pmSchedule->end_time)) {
            $errors[] = 'End Time';
        }

        if (! $pmSchedule->no_problem && ! $pmSchedule->problems()->exists()) {
            $errors[] = 'Problem';
        }

        if (! $pmSchedule->measurements()->exists()) {
            $errors[] = 'Measurement';
        } elseif ($pmSchedule->measurements()
            ->where(fn ($q) => $q->whereNull('measurement_value')
                ->orWhereRaw("TRIM(measurement_value) = ''"))
            ->exists()) {
            $errors[] = 'Measurement (actual value is empty)';
        }

        if (! $pmSchedule->no_sparepart && ! $pmSchedule->spareparts()->exists()) {
            $errors[] = 'Sparepart';
        }

        return $errors;
    }

    /**
     * Every master checklist item must have its APPLICABLE action
     * checkbox(es) set to YES before the checklist can be saved. Which
     * checkboxes are applicable (and even rendered at all — see
     * pm-schedules/checklist.blade.php) depends on the item's
     * maintenance_type:
     *   - 'replace' items (REP): Replace must be YES (remarks stay optional).
     *   - 'clean' items: both check AND clean must be YES.
     *   - 'lubrication' items: both check AND lubrication must be YES.
     *   - 'check' items: only check must be YES.
     *
     * @param  array<int, array<string, mixed>>  $checklists
     * @return array<int, string>
     */
    public function checklistErrors(PMSchedule $pmSchedule, array $checklists): array
    {
        $rowsById = collect($checklists)->keyBy(
            fn ($row) => (int) ($row['machine_checklist_id'] ?? 0)
        );

        $unfilled = MachineChecklist::where('machine_type', $pmSchedule->machine_type)
            ->get()
            ->reject(function ($item) use ($rowsById) {
                $row = $rowsById->get($item->id);

                if (! $row) {
                    return false;
                }

                if ($item->maintenance_type === 'replace') {
                    return ($row['replace'] ?? 'NO') === 'YES';
                }

                if (($row['check'] ?? 'NO') !== 'YES') {
                    return false;
                }

                return match ($item->maintenance_type) {
                    'clean' => ($row['clean'] ?? 'NO') === 'YES',
                    'lubrication' => ($row['lubrication'] ?? 'NO') === 'YES',
                    default => true, // 'check'
                };
            })
            ->count();

        return $unfilled > 0
            ? ["Checklist ({$unfilled} item belum diisi)"]
            : [];
    }

    /**
     * Normalized per-item checklist state, keyed by machine_checklist_id
     * (ascending) — the shape an offline device sends back as
     * expected_state['checklists'] and the sync-conflict resolver compares
     * field by field. Missing fields get the same defaults save() applies,
     * and a blank remark is null, so a device baseline and the server's
     * stored rows compare equal when nothing really changed.
     *
     * @param  iterable<int|string, mixed>  $rows  PMChecklist models or item arrays
     * @return array<int, array{clean: string, lubrication: string, replace: string, check: string, remarks: ?string}>
     */
    public static function normalizeState(iterable $rows): array
    {
        $state = [];

        foreach ($rows as $row) {
            $row = $row instanceof Model ? $row->getAttributes() : (array) $row;
            $id = (int) ($row['machine_checklist_id'] ?? 0);

            if ($id <= 0) {
                continue;
            }

            $remarks = isset($row['remarks']) ? trim((string) $row['remarks']) : '';

            $state[$id] = [
                'clean' => ($row['clean'] ?? 'NO') === 'YES' ? 'YES' : 'NO',
                'lubrication' => ($row['lubrication'] ?? 'NO') === 'YES' ? 'YES' : 'NO',
                'replace' => ($row['replace'] ?? 'NO') === 'YES' ? 'YES' : 'NO',
                'check' => ($row['check'] ?? 'NO') === 'YES' ? 'YES' : 'NO',
                'remarks' => $remarks === '' ? null : $remarks,
            ];
        }

        ksort($state);

        return $state;
    }

    /**
     * @return array<int, array{clean: string, lubrication: string, replace: string, check: string, remarks: ?string}>
     */
    public function currentState(PMSchedule $pmSchedule): array
    {
        return self::normalizeState(
            PMChecklist::where('pm_schedule_id', $pmSchedule->id)->get()
        );
    }

    /**
     * @param  array<int, array<string, mixed>>  $checklists
     */
    public function save(PMSchedule $pmSchedule, array $checklists): void
    {
        DB::transaction(function () use ($checklists, $pmSchedule) {

            // hapus checklist lama jika ada
            PMChecklist::where(
                'pm_schedule_id',
                $pmSchedule->id
            )->delete();

            foreach ($checklists as $item) {

                PMChecklist::create([

                    'pm_schedule_id' => $pmSchedule->id,

                    'machine_checklist_id' => $item['machine_checklist_id'],

                    'clean' => $item['clean'] ?? 'NO',

                    'lubrication' => $item['lubrication'] ?? 'NO',

                    'replace' => $item['replace'] ?? 'NO',

                    'check' => $item['check'] ?? 'NO',

                    'remarks' => $item['remarks'] ?? null,

                ]);

            }

        });

        // If there are work sessions, set completion date to last session's date when checklist is saved
        $lastSessionDate = $pmSchedule->workSessions()->latest('actual_date')->value('actual_date');
        if ($lastSessionDate) {
            $pmSchedule->update([
                'actual_date' => $lastSessionDate,
            ]);
        }

        $pmSchedule->refresh();

        $this->updateStatus($pmSchedule);

        $this->disciplineEntryGenerator->generateFor($pmSchedule);
    }

    public function updateStatus(PMSchedule $pmSchedule): void
    {

        // belum ada PM
        if (! $pmSchedule->actual_date) {

            if (now()->greaterThan($pmSchedule->due_date)) {

                $pmSchedule->update([
                    'status' => 'MISSED',
                ]);

            } else {

                $pmSchedule->update([
                    'status' => 'OPEN',
                ]);

            }

            return;
        }

        // cek apakah checklist sudah disimpan
        $hasChecklist = PMChecklist::where(
            'pm_schedule_id',
            $pmSchedule->id
        )->exists();

        if (! $hasChecklist) {

            $pmSchedule->update([
                'status' => 'IN_PROGRESS',
            ]);

            return;

        }

        // checklist sudah ada
        if (
            Carbon::parse($pmSchedule->actual_date)
                ->greaterThan(
                    Carbon::parse($pmSchedule->due_date)
                )
        ) {

            $pmSchedule->update([
                'status' => 'FINISHED',
            ]);

        } else {

            $pmSchedule->update([
                'status' => 'FINISHED_ON_TIME',
            ]);

        }

    }
}
