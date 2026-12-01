<?php

namespace App\Http\Controllers;

use App\Imports\PredictiveDataImport;
use App\Models\Machine;
use App\Models\PredictiveData;
use App\Models\PredictiveWorkOrder;
use App\Models\User;
use App\Services\Predictive\PredictiveDataService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Writes for the Data Predictive tab (the list itself is part of
 * PredictiveController::index). ADMIN manages every area, a KOORDINATOR only
 * their own.
 */
class PredictiveDataController extends Controller
{
    public function __construct(private readonly PredictiveDataService $service) {}

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->canManage($user), 403, 'Unauthorized');

        $row = $this->persist($request, $user, null);

        return redirect()
            ->route('predictive.index', ['tab' => 'data'])
            ->with('success', "Data for {$row['row']->machine_number} saved.".$this->workOrderNote($row));
    }

    public function update(Request $request, PredictiveData $data): RedirectResponse
    {
        $user = $request->user();
        $this->authorizeManage($data, $user);

        $row = $this->persist($request, $user, $data);

        return back()->with('success', "Data for {$row['row']->machine_number} updated.".$this->workOrderNote($row));
    }

    public function destroy(Request $request, PredictiveData $data): RedirectResponse
    {
        $this->authorizeManage($data, $request->user());

        $machine = $data->machine_number;
        // A WO created from this row stays in its tab.
        $data->delete();

        return back()->with('success', "Data for {$machine} deleted.");
    }

    public function import(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->canManage($user), 403, 'Unauthorized');

        $request->validateWithBag('dataImport', [
            'file' => ['required', 'file', 'max:5120', 'mimes:xlsx,xls,csv,txt'],
        ]);

        $import = new PredictiveDataImport($user, $this->service);
        $redirect = redirect()->route('predictive.index', ['tab' => 'data']);

        try {
            Excel::import($import, $request->file('file'));
        } catch (\Throwable $e) {
            report($e);

            return $redirect->with('error', 'The import could not be read. Check the file format (.xlsx, .xls, or .csv) and the column headers.');
        }

        return $redirect->with('predictive_data_import_result', [
            'created' => $import->created,
            'updated' => $import->updated,
            'unchanged' => $import->unchanged,
            'failed' => $import->failed,
            'workOrders' => $import->workOrders,
            'details' => $import->details,
            'hidden' => $import->hiddenDetails,
            'fatal' => $import->fatalError,
        ]);
    }

    /** @return array{row: PredictiveData, changed: bool, wo_created: bool} */
    private function persist(Request $request, User $user, ?PredictiveData $existing): array
    {
        $input = $request->validate(
            PredictiveDataService::fieldRules() + [
                'category' => ['required', Rule::in(array_keys(PredictiveWorkOrder::CATEGORIES))],
            ],
            [],
            PredictiveData::COLUMNS,
        );

        // The form sends every field, so an emptied one really is cleared.
        foreach (array_keys(PredictiveDataService::fieldRules()) as $field) {
            $input[$field] ??= null;
        }

        if ($existing?->hasProducedWorkOrder()) {
            $stored = [
                'machine_number' => $existing->machine_number,
                'date_measure' => $existing->date_measure->toDateString(),
                'order_number' => $existing->order_number,
                'category' => $existing->category,
            ];

            foreach (PredictiveData::LOCKED_AFTER_WO as $field) {
                if ($input[$field] !== $stored[$field]) {
                    $this->reject($field, PredictiveData::COLUMNS[$field].' is locked because this row already created a WO.');
                }
                unset($input[$field]);
            }
        }

        $machineNumber = $input['machine_number'] ?? $existing->machine_number;
        $machine = Machine::where('machine_number', $machineNumber)->first();

        if (! $machine) {
            $this->reject('machine_number', 'Machine Number not found in Machine Master.');
        }

        if (! $user->isAdmin() && $user->area?->name !== $machine->area) {
            $this->reject('machine_number', 'This machine is outside your area.');
        }

        $dateMeasure = $input['date_measure'] ?? $existing->date_measure->toDateString();
        $sameKey = $this->service->findByKey($machine->machine_number, $dateMeasure);

        if ($sameKey && $sameKey->id !== $existing?->id) {
            $this->reject('date_measure', 'This machine already has a row for that Date measure.');
        }

        $orderNumber = $input['order_number'] ?? null;
        if ($orderNumber !== null && $this->service->orderNumberUsedByAnotherRow($orderNumber, $existing?->id)) {
            $this->reject('order_number', 'That Order Number is already used by another Data Predictive row.');
        }

        if (isset($input['machine_number'])) {
            $input['machine_number'] = $machine->machine_number;
        }

        try {
            return $this->service->save($existing, $input, $machine, $user);
        } catch (UniqueConstraintViolationException) {
            $this->reject('order_number', 'Another save used the same key or Order Number at the same time. Try again.');
        }
    }

    private function reject(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }

    /** @param  array{row: PredictiveData, wo_created: bool}  $result */
    private function workOrderNote(array $result): string
    {
        if ($result['wo_created']) {
            return " WO {$result['row']->order_number} created in the {$result['row']->categoryLabel()} tab.";
        }

        $row = PredictiveData::query()->withOrderUsage()->findOrFail($result['row']->id);

        return match ($row->woState()) {
            PredictiveData::WO_ORDER_TAKEN => " No WO created: Order Number {$row->order_number} already belongs to another WO.",
            PredictiveData::WO_NO_DESCRIPTION => ' No WO created: Failure Description is empty.',
            default => '',
        };
    }

    private function canManage(User $user): bool
    {
        return $user->isAdmin() || ($user->isKoordinator() && $user->area !== null);
    }

    private function authorizeManage(PredictiveData $data, User $user): void
    {
        abort_unless($this->canManage($user) && $data->isManageableBy($user), 403, 'Unauthorized');
    }
}
