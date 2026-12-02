<?php

namespace App\Imports;

use App\Imports\Concerns\ParsesImportDates;
use App\Models\Machine;
use App\Models\PredictiveData;
use App\Models\User;
use App\Services\Predictive\PredictiveDataService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithCalculatedFormulas;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

/**
 * Imports Data Predictive rows, matched on Machine Number + Date measure.
 * A match is updated with the filled cells only: an empty cell never erases a
 * stored value. Rows are independent, so a failed row does not stop the rest.
 * Only the first sheet is read.
 */
class PredictiveDataImport implements ToCollection, WithCalculatedFormulas, WithHeadingRow
{
    use ParsesImportDates;

    public const MAX_DETAIL_ROWS = 200;

    public int $created = 0;

    public int $updated = 0;

    public int $unchanged = 0;

    public int $failed = 0;

    public int $workOrders = 0;

    /** @var list<array{row: int, label: string, result: string, reason: string}> */
    public array $details = [];

    public int $hiddenDetails = 0;

    public ?string $fatalError = null;

    private bool $sheetRead = false;

    /** @var array<string, ?Machine> */
    private array $machines = [];

    /** @var array<string, int> row key => spreadsheet line that used it */
    private array $seenKeys = [];

    public function __construct(
        private readonly User $user,
        private readonly PredictiveDataService $service,
    ) {}

    public function collection(Collection $rows): void
    {
        if ($this->sheetRead) {
            return;
        }
        $this->sheetRead = true;

        $first = $rows->first();

        if (! $first) {
            $this->fatalError = 'The file has no data rows.';

            return;
        }

        if (! $this->headingsMatch(array_keys($first->toArray()))) {
            $this->fatalError = 'The column headers do not match. Use these headers in this order: '
                .implode(', ', PredictiveData::COLUMNS).'.';

            return;
        }

        foreach ($rows as $index => $row) {
            $values = array_map(fn ($v) => is_string($v) ? trim($v) : $v, $row->toArray());

            if (array_filter($values, fn ($v) => (string) $v !== '') === []) {
                continue;
            }

            // +2: heading row is row 1 in the spreadsheet.
            $this->processRow($index + 2, $values);
        }
    }

    /**
     * Same 12 headers in the same order. Unnamed columns after them (Excel
     * often keeps some) arrive with numeric keys and are ignored.
     *
     * @param  list<int|string>  $headings
     */
    private function headingsMatch(array $headings): bool
    {
        $expected = array_map(
            fn (string $label) => str_replace(' ', '_', mb_strtolower($label)),
            array_values(PredictiveData::COLUMNS),
        );

        $extra = array_slice($headings, count($expected));

        return array_slice($headings, 0, count($expected)) === $expected
            && array_filter($extra, fn ($key) => ! is_numeric($key) && $key !== '') === [];
    }

    /** @param  array<string, mixed>  $values */
    private function processRow(int $line, array $values): void
    {
        $machineNumber = (string) ($values['machine_number'] ?? '');
        $rawDate = $values['date_measure'] ?? null;
        $date = $this->parseDate($rawDate);
        $typeText = (string) ($values['predictive_type'] ?? '');
        $label = trim($machineNumber.' '.($date ?? (string) $rawDate));

        // Machine Type is not read: it always comes from the Machine master.
        $input = [
            'machine_number' => $machineNumber,
            'date_measure' => $date,
        ];
        foreach (['periode', 'year', 'failure_description', 'grade', 'fault_id', 'recommendation', 'pic_analyze', 'order_number'] as $field) {
            $cell = (string) ($values[$field] ?? '');
            if ($cell !== '') {
                $input[$field] = $cell;
            }
        }

        $rules = PredictiveDataService::fieldRules();
        if ((string) $rawDate !== '' && $date === null) {
            $rules['date_measure'] = [];
        }

        $errors = Validator::make($input, $rules, [], PredictiveData::COLUMNS)->errors()->all();

        if ((string) $rawDate !== '' && $date === null) {
            $errors[] = 'Date measure format not recognised (use DD-MM-YY, DD-MM-YYYY, or YYYY-MM-DD).';
        }

        $category = PredictiveData::categoryFromText($typeText);
        if ($typeText !== '' && $category === null) {
            $errors[] = "Predictive Type \"{$typeText}\" is not recognised (use Vibration or Air Leaked).";
        }

        if ($errors !== []) {
            $this->fail($line, $label, implode(' ', $errors));

            return;
        }

        $machine = $this->machine($machineNumber);
        if (! $machine) {
            $this->fail($line, $label, "Machine Number {$machineNumber} is not in Machine Master.");

            return;
        }

        if (! $this->canManageArea($machine->area)) {
            $this->fail($line, $label, "Machine {$machineNumber} is in area {$machine->area}, outside your area.");

            return;
        }

        $input['machine_number'] = $machine->machine_number;
        $key = mb_strtolower($machine->machine_number).'|'.$date;

        if (isset($this->seenKeys[$key])) {
            $this->fail($line, $label, "Same Machine Number and Date measure as row {$this->seenKeys[$key]}.");

            return;
        }
        $this->seenKeys[$key] = $line;

        $existing = $this->service->findByKey($machine->machine_number, $date);
        $ignored = null;

        if ($existing) {
            if (! $existing->isManageableBy($this->user)) {
                $this->fail($line, $label, "The stored row belongs to area {$existing->area}, outside your area.");

                return;
            }

            if ($category !== null && $category !== $existing->category) {
                $this->fail($line, $label, "A {$existing->categoryLabel()} row already exists for this Machine Number and Date measure. It was left unchanged.");

                return;
            }

            // The key already matches; keep the stored spelling and date.
            unset($input['machine_number'], $input['date_measure']);

            if ($existing->hasProducedWorkOrder() && isset($input['order_number'])) {
                if ($input['order_number'] !== $existing->order_number) {
                    $ignored = "Order Number is locked after the WO was created, so {$existing->order_number} was kept.";
                }
                unset($input['order_number']);
            }
        } elseif ($category === null) {
            $this->fail($line, $label, 'Predictive Type is required for a new row.');

            return;
        } else {
            $input['category'] = $category;
        }

        $orderNumber = $input['order_number'] ?? null;
        if ($orderNumber !== null && $this->service->orderNumberUsedByAnotherRow($orderNumber, $existing?->id)) {
            $this->fail($line, $label, "Order Number {$orderNumber} is already used by another Data Predictive row.");

            return;
        }

        try {
            $result = $this->service->save($existing, $input, $machine, $this->user);
        } catch (UniqueConstraintViolationException) {
            $this->fail($line, $label, 'Another save used the same key or Order Number at the same time. Import this row again.');

            return;
        }

        if (! $existing) {
            $this->created++;
        } elseif ($result['changed']) {
            $this->updated++;
        } else {
            $this->unchanged++;
        }

        if ($result['wo_created']) {
            $this->workOrders++;
        }

        if ($ignored !== null) {
            $this->detail($line, $label, 'note', $ignored);
        }

        if (! $result['wo_created']) {
            $this->noteBlockedWorkOrder($line, $label, $result['row']);
        }
    }

    /** Reports a Fault row with an Order Number that still produced no WO. */
    private function noteBlockedWorkOrder(int $line, string $label, PredictiveData $row): void
    {
        $row = PredictiveData::query()->withOrderUsage()->findOrFail($row->id);

        $reason = match ($row->woState()) {
            PredictiveData::WO_ORDER_TAKEN => "No WO created: Order Number {$row->order_number} already belongs to another WO.",
            PredictiveData::WO_NO_DESCRIPTION => 'No WO created: Failure Description is empty.',
            default => null,
        };

        if ($reason !== null) {
            $this->detail($line, $label, 'note', $reason);
        }
    }

    private function canManageArea(string $area): bool
    {
        return $this->user->isAdmin() || $this->user->area?->name === $area;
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

    private function machine(string $number): ?Machine
    {
        return $this->machines[$number] ??= Machine::where('machine_number', $number)->first();
    }
}
