<?php

namespace App\Services;

use App\Models\PMChecklist;
use App\Models\PmPendingItem;
use App\Models\PMSchedule;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Tracking a PM remark as pending work, moving it along the PR flow
 * (Open, PR submitted, Part received, Done) and reopening it.
 */
class PmPendingItemService
{
    /** Statuses a user may pick on the track/update form. */
    public const FORM_STATUSES = [
        PmPendingItem::STATUS_OPEN,
        PmPendingItem::STATUS_PR_SUBMITTED,
        PmPendingItem::STATUS_PART_RECEIVED,
        PmPendingItem::STATUS_DONE,
    ];

    /** @return array<string, mixed> */
    public function validate(array $input): array
    {
        return Validator::make($input, [
            'description' => ['required', 'string', 'max:2000'],
            'status' => ['required', Rule::in(self::FORM_STATUSES)],
            'pr_number' => [
                'nullable', 'string', 'max:64',
                Rule::requiredIf(in_array($input['status'] ?? null, [PmPendingItem::STATUS_PR_SUBMITTED, PmPendingItem::STATUS_PART_RECEIVED], true)),
            ],
            'sparepart_id' => ['nullable', 'integer', 'exists:spareparts,id'],
            'qty' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ], [
            'pr_number.required' => 'Fill in the PR number once the PR is submitted.',
        ])->validate();
    }

    /** The remark text a source points at, or null when it is gone or empty. */
    public function remarkFor(PMSchedule $pm, ?int $machineChecklistId): ?string
    {
        $remark = $machineChecklistId === null
            ? $pm->remarks
            : PMChecklist::where('pm_schedule_id', $pm->id)->where('machine_checklist_id', $machineChecklistId)->value('remarks');

        return $remark !== null && trim($remark) !== '' ? $remark : null;
    }

    public function track(PMSchedule $pm, ?int $machineChecklistId, array $data, User $user): PmPendingItem
    {
        return $this->create($pm, $machineChecklistId, $user, $data);
    }

    /** Hides a remark that matched a keyword but is not pending work. */
    public function ignore(PMSchedule $pm, ?int $machineChecklistId, User $user): PmPendingItem
    {
        return $this->create($pm, $machineChecklistId, $user, ['status' => PmPendingItem::STATUS_IGNORED]);
    }

    public function update(PmPendingItem $item, array $data, User $user): void
    {
        $item->fill($data);
        $this->stampTransition($item, $user);
        $item->updated_by = $user->id;
        $item->save();
    }

    /**
     * An ignored remark goes back to the review list (the row is removed);
     * a done item returns to the last stage it reached.
     */
    public function reopen(PmPendingItem $item, User $user): void
    {
        if ($item->status === PmPendingItem::STATUS_IGNORED) {
            $item->delete();

            return;
        }

        $item->status = match (true) {
            $item->part_received_at !== null => PmPendingItem::STATUS_PART_RECEIVED,
            $item->pr_submitted_at !== null => PmPendingItem::STATUS_PR_SUBMITTED,
            default => PmPendingItem::STATUS_OPEN,
        };
        $item->closed_at = null;
        $item->closed_by = null;
        $item->updated_by = $user->id;
        $item->save();
    }

    private function create(PMSchedule $pm, ?int $machineChecklistId, User $user, array $data): PmPendingItem
    {
        $remark = $this->remarkFor($pm, $machineChecklistId);

        if ($remark === null) {
            throw ValidationException::withMessages(['remark' => 'This remark no longer exists on the PM.']);
        }

        $item = new PmPendingItem([
            'pm_schedule_id' => $pm->id,
            'machine_checklist_id' => $machineChecklistId,
            'source_key' => $machineChecklistId === null ? PmPendingItem::SOURCE_PM : PmPendingItem::checklistSourceKey($machineChecklistId),
            'machine_id' => $pm->machine_id,
            'machine_number' => $pm->machine_number,
            'area' => $pm->area,
            'remark_snapshot' => $remark,
            'description' => $remark,
            'created_by' => $user->id,
            'updated_by' => $user->id,
        ]);
        $item->fill($data);
        $this->stampTransition($item, $user);

        try {
            $item->save();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['remark' => 'This remark is already tracked or ignored.']);
        }

        return $item;
    }

    private function stampTransition(PmPendingItem $item, User $user): void
    {
        $now = now();

        if (in_array($item->status, [PmPendingItem::STATUS_PR_SUBMITTED, PmPendingItem::STATUS_PART_RECEIVED, PmPendingItem::STATUS_DONE], true)
            && $item->pr_number !== null && $item->pr_submitted_at === null) {
            $item->pr_submitted_at = $now;
        }

        if ($item->status === PmPendingItem::STATUS_PART_RECEIVED && $item->part_received_at === null) {
            $item->part_received_at = $now;
        }

        if ($item->isOpen()) {
            $item->closed_at = null;
            $item->closed_by = null;
        } elseif ($item->closed_at === null) {
            $item->closed_at = $now;
            $item->closed_by = $user->id;
        }
    }
}
