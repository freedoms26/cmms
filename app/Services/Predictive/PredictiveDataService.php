<?php

namespace App\Services\Predictive;

use App\Models\Machine;
use App\Models\PredictiveData;
use App\Models\PredictiveWorkOrder;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/** The one write path for Data Predictive rows, used by the form and the import. */
class PredictiveDataService
{
    public function __construct(private readonly PredictiveWorkOrderService $workOrders) {}

    /**
     * Field rules shared by the form and the import. `category` is checked
     * separately because the two accept it in different shapes.
     *
     * @return array<string, list<string>>
     */
    public static function fieldRules(): array
    {
        return [
            'machine_number' => ['required', 'string', 'max:255'],
            'periode' => ['nullable', 'string', 'max:50'],
            'year' => ['nullable', 'integer', 'between:2000,2100'],
            'failure_description' => ['nullable', 'string', 'max:2000'],
            'grade' => ['nullable', 'string', 'max:50'],
            'fault_id' => ['nullable', 'string', 'max:100'],
            'recommendation' => ['nullable', 'string', 'max:2000'],
            'pic_analyze' => ['nullable', 'string', 'max:255'],
            'date_measure' => ['required', 'date_format:Y-m-d'],
            'order_number' => ['nullable', 'string', 'max:100'],
        ];
    }

    public function findByKey(string $machineNumber, string $dateMeasure): ?PredictiveData
    {
        return PredictiveData::query()
            ->where('machine_number', $machineNumber)
            ->whereDate('date_measure', $dateMeasure)
            ->first();
    }

    public function orderNumberUsedByAnotherRow(string $orderNumber, ?int $ignoreId = null): bool
    {
        return PredictiveData::query()
            ->where('order_number', $orderNumber)
            ->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))
            ->exists();
    }

    /**
     * Saves the row, then creates its WO if it now qualifies. The caller has
     * already validated the attributes, the permissions and the locked fields.
     * Area and machine type come from the Machine master, never from input.
     *
     * @param  array<string, mixed>  $attributes
     * @return array{row: PredictiveData, changed: bool, wo_created: bool}
     */
    public function save(?PredictiveData $row, array $attributes, Machine $machine, User $user): array
    {
        return DB::transaction(function () use ($row, $attributes, $machine, $user) {
            $row = $row
                ? PredictiveData::query()->lockForUpdate()->findOrFail($row->id)
                : new PredictiveData(['created_by' => $user->id]);

            $row->fill($attributes);

            if (! $row->exists || $row->isDirty('machine_number')) {
                $row->fill([
                    'machine_id' => $machine->id,
                    'machine_number' => $machine->machine_number,
                    'area' => $machine->area,
                    'machine_type' => $machine->machine_type,
                ]);
            }

            $changed = ! $row->exists || $row->isDirty();
            $row->save();

            return [
                'row' => $row,
                'changed' => $changed,
                'wo_created' => $this->createWorkOrderIfQualified($row, $machine, $user),
            ];
        });
    }

    /** An existing WO is never updated from here. */
    private function createWorkOrderIfQualified(PredictiveData $row, Machine $machine, User $user): bool
    {
        if ($row->woState() !== PredictiveData::WO_PENDING) {
            return false;
        }

        if (PredictiveWorkOrder::where('order_number', $row->order_number)->exists()) {
            return false;
        }

        $date = $row->date_measure->toDateString();

        try {
            // Nested transaction (savepoint): a lost race on order_number must
            // not poison the transaction that saved the row.
            $workOrder = DB::transaction(fn () => $this->workOrders->create($row->category, $machine, [
                'order_number' => $row->order_number,
                'wo_date' => $date,
                'problem_description' => trim($row->failure_description),
                'due_date' => PredictiveWorkOrder::defaultDueDate($date),
            ], $user));
        } catch (UniqueConstraintViolationException) {
            return false;
        }

        $row->update(['work_order_id' => $workOrder->id, 'wo_created_at' => now()]);

        return true;
    }
}
