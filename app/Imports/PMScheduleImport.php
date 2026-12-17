<?php

namespace App\Imports;

use App\Models\Machine;
use App\Models\PMSchedule;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\ToCollection;

/**
 * Inserts new PM schedules only. A row matching an existing schedule on
 * Machine Number + Plan Date + Order Number is reported as a duplicate and
 * left alone. Rows are independent, so a failed row does not stop the rest.
 */
class PMScheduleImport implements ToCollection
{
    public const MAX_DETAIL_ROWS = 200;

    public int $imported = 0;

    public int $duplicate = 0;

    public int $failed = 0;

    /** @var list<array{row: int, label: string, result: string, reason: string}> */
    public array $details = [];

    public int $hiddenDetails = 0;

    public function collection(Collection $rows)
    {
        foreach ($rows->skip(1) as $index => $row) {
            $values = array_map(fn ($v) => is_string($v) ? trim($v) : $v, $row->toArray());

            if (array_filter($values, fn ($v) => (string) $v !== '') === []) {
                continue;
            }

            // +1: index 0 is the heading row, which is row 1 in the spreadsheet.
            $this->processRow($index + 1, $values);
        }
    }

    /** @param  array<int, mixed>  $row */
    private function processRow(int $line, array $row): void
    {
        $machineNumber = trim((string) ($row[0] ?? ''));
        $rawDate = trim((string) ($row[4] ?? ''));
        $orderNumber = trim((string) ($row[5] ?? ''));
        $label = trim($machineNumber.' '.$rawDate);

        if ($machineNumber === '') {
            $this->fail($line, $label, 'Machine Number is empty.');

            return;
        }

        if ($orderNumber === '') {
            $this->fail($line, $label, 'Order Number is empty.');

            return;
        }

        $machine = Machine::where('machine_number', $machineNumber)->first();

        if (! $machine) {
            $this->fail($line, $label, "Machine Number {$machineNumber} is not in Machine Master.");

            return;
        }

        try {
            $planDate = Carbon::createFromFormat('d-m-y', $rawDate)->startOfDay();
        } catch (\Exception) {
            $this->fail($line, $label, "Plan Date \"{$rawDate}\" not recognised (use DD-MM-YY).");

            return;
        }

        $exists = PMSchedule::where('machine_number', $machineNumber)
            ->whereDate('plan_date', $planDate)
            ->where('order_number', $orderNumber)
            ->exists();

        if ($exists) {
            $this->duplicate++;
            $this->detail($line, $label, 'duplicate', "Already in PM Schedule with Order Number {$orderNumber} on this Plan Date.");

            return;
        }

        PMSchedule::create([
            'machine_id' => $machine->id,
            'machine_number' => $machineNumber,
            'machine_type' => $row[1],
            'area' => $machine->area,
            'plan_year' => $row[2],
            'plan_month' => $row[3],
            'plan_date' => $planDate->format('Y-m-d'),
            'due_date' => $planDate->copy()->addDays(14)->format('Y-m-d'),
            'order_number' => $orderNumber,
            'status' => $row[6] ?? 'OPEN',
        ]);
        $this->imported++;
    }

    private function fail(int $line, string $label, string $reason): void
    {
        $this->failed++;
        $this->detail($line, $label, 'failed', $reason);
    }

    private function detail(int $line, string $label, string $result, string $reason): void
    {
        if (count($this->details) >= self::MAX_DETAIL_ROWS) {
            $this->hiddenDetails++;

            return;
        }

        $this->details[] = ['row' => $line, 'label' => $label, 'result' => $result, 'reason' => $reason];
    }
}
