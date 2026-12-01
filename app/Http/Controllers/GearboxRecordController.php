<?php

namespace App\Http\Controllers;

use App\Models\GearboxRecord;
use App\Models\Machine;
use App\Models\User;
use App\Services\GearboxReportQuery;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Create, edit and delete the manual rows of Gearbox Report Data. */
class GearboxRecordController extends Controller
{
    public function create(Request $request)
    {
        abort_unless(GearboxRecord::canBeCreatedBy($request->user()), 403);

        return view('gearbox-records.create', $this->formData($request->user()));
    }

    public function store(Request $request, GearboxReportQuery $report)
    {
        $user = $request->user();
        abort_unless(GearboxRecord::canBeCreatedBy($user), 403);

        GearboxRecord::create($this->validated($request, $report) + ['created_by' => $user->id]);

        return redirect()->route('reports.gearbox')->with('success', 'Gearbox record added.');
    }

    public function edit(Request $request, GearboxRecord $gearboxRecord)
    {
        abort_unless($gearboxRecord->canBeManagedBy($request->user()), 403);

        return view('gearbox-records.edit', $this->formData($request->user(), $gearboxRecord));
    }

    public function update(Request $request, GearboxRecord $gearboxRecord, GearboxReportQuery $report)
    {
        abort_unless($gearboxRecord->canBeManagedBy($request->user()), 403);

        $gearboxRecord->update($this->validated($request, $report, $gearboxRecord));

        return redirect()->route('reports.gearbox')->with('success', 'Gearbox record updated.');
    }

    public function destroy(Request $request, GearboxRecord $gearboxRecord)
    {
        abort_unless($gearboxRecord->canBeManagedBy($request->user()), 403);

        $gearboxRecord->delete();

        return redirect()->route('reports.gearbox')->with('success', 'Gearbox record deleted.');
    }

    private function validated(Request $request, GearboxReportQuery $report, ?GearboxRecord $record = null): array
    {
        $user = $request->user();

        $rules = [
            'order_number' => [
                'nullable',
                'string',
                'max:100',
                Rule::unique('gearbox_records', 'order_number')->ignore($record?->id),
                function (string $attribute, mixed $value, Closure $fail) use ($report) {
                    if ($report->pmHasOrderNumber((string) $value)) {
                        $fail('This order number is already in the report from Fill PM. Edit it there instead.');
                    }
                },
            ],
            'machine_number' => [
                'required',
                'string',
                Rule::exists('machines', 'machine_number')->where('area', GearboxRecord::AREA),
            ],
            'action_date' => ['required', 'date', 'before_or_equal:today'],
            'breakdown_type' => ['required', 'string', Rule::in(GearboxRecord::BREAKDOWN_TYPES)],
            'problems' => ['required', 'array', 'max:10'],
            'problems.*.problem' => ['required', 'string', Rule::in(array_keys(GearboxRecord::PROBLEM_CATEGORIES))],
            'problems.*.finding' => ['required', 'string', $this->findingMatchesProblem($request)],
            'remarks' => ['nullable', 'string', 'max:2000'],
        ];

        if (! $user->isPic()) {
            $rules['pic'] = ['required', 'string', Rule::in($this->picOptions($record))];
        }

        $data = $request->validate($rules, [
            'problems.required' => 'Add at least one gearbox problem.',
            'problems.*.problem.required' => 'Select a problem on every row.',
            'problems.*.problem.in' => 'Select a problem from the list.',
            'problems.*.finding.required' => 'Select a finding on every row.',
            'order_number.unique' => 'Another manual record already uses this order number.',
            'machine_number.exists' => 'Pick a machine number from the WWD machine list.',
        ]);

        $items = array_values($data['problems']);
        unset($data['problems']);

        if (count($items) !== count(array_unique(array_map(fn (array $item) => $item['problem'].'|'.$item['finding'], $items)))) {
            throw ValidationException::withMessages(['problems' => 'The same problem and finding is listed twice.']);
        }

        $data['problem'] = GearboxRecord::composeProblem($items);

        // A PIC records under their own name, whatever the request says.
        if ($user->isPic()) {
            $data['pic'] = $user->name;
        }

        $machine = Machine::where('machine_number', $data['machine_number'])->firstOrFail();

        return array_merge($data, [
            'machine_id' => $machine->id,
            'machine_type' => $machine->machine_type,
        ]);
    }

    /** Each finding must belong to the problem picked on the same row. */
    private function findingMatchesProblem(Request $request): Closure
    {
        $options = GearboxRecord::findingOptions();

        return function (string $attribute, mixed $value, Closure $fail) use ($request, $options) {
            $problem = $request->input(str_replace('.finding', '.problem', $attribute));

            if (is_string($problem) && isset($options[$problem]) && ! in_array($value, $options[$problem], true)) {
                $fail("Select a finding that belongs to {$problem}.");
            }
        };
    }

    private function formData(User $user, ?GearboxRecord $record = null): array
    {
        return [
            'record' => $record,
            'findingOptions' => GearboxRecord::findingOptions(),
            'machineTypesByNumber' => Machine::where('area', GearboxRecord::AREA)
                ->orderBy('machine_number')
                ->pluck('machine_type', 'machine_number'),
            'picOptions' => $user->isPic() ? collect() : $this->picOptions($record),
        ];
    }

    /** Active WWD PICs, plus the saved name so an old record stays editable. */
    private function picOptions(?GearboxRecord $record): Collection
    {
        return User::where('role', User::ROLE_PIC)
            ->where('is_active', true)
            ->whereHas('area', fn ($q) => $q->where('name', GearboxRecord::AREA))
            ->orderBy('name')
            ->pluck('name')
            ->push($record?->pic)
            ->filter()
            ->unique()
            ->values();
    }
}
