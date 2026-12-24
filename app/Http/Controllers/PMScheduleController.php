<?php

namespace App\Http\Controllers;

use App\Exports\PMScheduleExport;
use App\Http\Controllers\Concerns\HandlesActivityConflict;
use App\Imports\PMScheduleImport;
use App\Models\Area;
use App\Models\Machine;
use App\Models\MachineChecklist;
use App\Models\MachineMeasurement;
use App\Models\MachineProblem;
use App\Models\MachineProblemFinding;
use App\Models\MandatorySparepart;
use App\Models\PMChecklist;
use App\Models\PMMeasurement;
use App\Models\PMProblem;
use App\Models\PMSchedule;
use App\Models\PMSparepart;
use App\Models\Sparepart;
use App\Models\User;
use App\Services\MachineOpenFindings;
use App\Services\PMChecklistSaveService;
use App\Services\PMScheduleSaveService;
use App\Services\PMStartService;
use App\Support\AreaAuthorizationScope;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Maatwebsite\Excel\Facades\Excel;
use Throwable;

class PMScheduleController extends Controller
{
    use HandlesActivityConflict;

    private const PIC_FILTER_UNASSIGNED = '__UNASSIGNED__';

    public function index(Request $request)
    {
        $user = auth()->user();

        // PIC filter — ADMIN / KOORDINATOR / SUPERVISOR only (a PIC is already
        // limited to their own rows). Options are the PICs actually assigned
        // within the user's area scope (and the selected Area filter).
        $canFilterPic = ! $user->isPic();
        $picFilterOptions = $canFilterPic
            ? (clone $this->filteredSchedulesQuery($request, $user))
                ->whereNotNull('pic')->where('pic', '!=', '')
                ->distinct()->orderBy('pic')->pluck('pic')
            : collect();

        $picsByArea = Area::active()->orderBy('name')->get()
            ->mapWithKeys(fn (Area $area) => [
                $area->name => User::where('role', User::ROLE_PIC)
                    ->where('area_id', $area->id)
                    ->orderBy('name')
                    ->get(),
            ]);

        $schedules = $this->applyListOrder($this->filteredSchedulesQuery($request, $user), $user)
            ->paginate(20)
            ->withQueryString();

        // Month
        $months = [
            'January', 'February', 'March', 'April', 'May', 'June',
            'July', 'August', 'September', 'October', 'November', 'December',
        ];

        // ambil year unique + sort DESC (smart)
        $years = PMSchedule::select('plan_year')
            ->distinct()
            ->orderBy('plan_year', 'desc')
            ->pluck('plan_year');

        // GET UNIQUE AREAS
        $areas = PMSchedule::select('area')
            ->whereNotNull('area')
            ->when($user->restrictedAreaNames(), fn ($q, $names) => $q->whereIn('area', $names))
            ->distinct()
            ->orderBy('area')
            ->pluck('area');

        // GET UNIQUE MACHINE TYPES
        $machineTypes = PMSchedule::select('machine_type')
            ->whereNotNull('machine_type')
            ->distinct()
            ->orderBy('machine_type')
            ->pluck('machine_type');

        return view('pm-schedules.index', compact(
            'schedules',
            'months',
            'years',
            'machineTypes',
            'areas',
            'picsByArea',
            'canFilterPic',
            'picFilterOptions'
        ));
    }

    /**
     * List order. A PIC works from the top: In Progress first, then Open /
     * Missed by distance of plan date to today (overdue and upcoming alike),
     * then finished PMs newest first. Other roles keep plan date ascending.
     */
    private function applyListOrder($query, User $user)
    {
        if (! $user->isPic()) {
            return $query->orderBy('plan_date')->orderBy('machine_number');
        }

        $done = PMSchedule::DONE_STATUSES;
        $doneIn = implode(', ', array_fill(0, count($done), '?'));
        $today = today()->toDateString();
        $distance = $query->getConnection()->getDriverName() === 'sqlite'
            ? 'ABS(julianday(plan_date) - julianday(?))'
            : 'ABS(DATEDIFF(plan_date, ?))';

        return $query
            ->orderByRaw("CASE WHEN status = 'IN_PROGRESS' THEN 0 WHEN status IN ({$doneIn}) THEN 2 ELSE 1 END", $done)
            ->orderByRaw("CASE WHEN status IN ({$doneIn}) THEN NULL ELSE {$distance} END ASC", [...$done, $today])
            ->orderByRaw("CASE WHEN status IN ({$doneIn}) THEN plan_date END DESC", $done)
            ->orderBy('machine_number')
            ->orderBy('id');
    }

    /**
     * Filtered PM Schedule query shared by index() and export(), so both
     * stay on the same set of rows for a given set of query params.
     */
    private function filteredSchedulesQuery(Request $request, User $user)
    {
        $query = PMSchedule::query();

        // FILTER AREA — ADMIN may pass an explicit ?area=, everyone else is
        // scoped to their own area/pic by AreaAuthorizationScope (ADMIN,
        // KOORDINATOR, PIC — see App\Support\AreaAuthorizationScope).
        $adminAreaFilter = $user->seesAllAreas() && $request->filled('area')
            ? $request->area
            : null;

        AreaAuthorizationScope::apply($query, $user, 'area', 'pic', $adminAreaFilter);

        // SEARCH
        if ($request->filled('search')) {
            $query->where(function ($q) use ($request) {
                $q->where('machine_number', 'like', '%'.$request->search.'%')
                    ->orWhere('machine_type', 'like', '%'.$request->search.'%')
                    ->orWhere('order_number', 'like', '%'.$request->search.'%');
            });
        }

        // FILTER MACHINE TYPE — machine_type[] arrives as an array from the
        // checkbox-dropdown filter (multi-select), but a plain single value
        // (e.g. an old bookmarked link) still works via the (array) cast.
        if ($request->filled('machine_type')) {
            $query->whereIn('machine_type', (array) $request->machine_type);
        }

        // FILTER PIC — a specific PIC name, or UNASSIGNED for schedules that
        // have no PIC yet. Ignored for the PIC role.
        if (! $user->isPic() && $request->filled('pic') && is_string($request->pic)) {
            $request->pic === self::PIC_FILTER_UNASSIGNED
                ? $query->where(fn ($q) => $q->whereNull('pic')->orWhere('pic', ''))
                : $query->where('pic', $request->pic);
        }

        // FILTER STATUS — status[] / plan_month[] arrive as arrays from the
        // checkbox-dropdown filter (multi-select), but a plain single value
        // (e.g. an old bookmarked link) still works via the (array) cast.
        if ($request->filled('status')) {
            $query->whereIn('status', (array) $request->status);
        }

        // FILTER MONTH
        if ($request->filled('plan_month')) {
            $query->whereIn('plan_month', (array) $request->plan_month);
        }

        // FILTER YEAR
        if ($request->filled('plan_year')) {
            $query->where('plan_year', $request->plan_year);
        }

        return $query;
    }

    public function export(Request $request)
    {
        $user = auth()->user();

        abort_unless($user->isAdmin() || $user->isKoordinator(), 403);

        $schedules = $this->filteredSchedulesQuery($request, $user)
            ->orderBy('plan_date', 'asc')
            ->orderBy('machine_number', 'asc')
            ->get();

        return Excel::download(
            new PMScheduleExport($schedules),
            'pm-schedules-'.now()->format('Y-m-d_His').'.xlsx'
        );
    }

    public function import(Request $request)
    {
        $request->validate([
            'file' => 'required|file|mimes:csv,txt,xlsx,xls',
        ]);

        $import = new PMScheduleImport;

        try {
            Excel::import($import, $request->file('file'));
        } catch (\Throwable $e) {
            report($e);

            return back()->with('error', 'The import could not be read. Check the file format (.csv, .xlsx, or .xls) and the column order.');
        }

        return back()->with('pm_schedules_import_result', [
            'imported' => $import->imported,
            'duplicate' => $import->duplicate,
            'failed' => $import->failed,
            'details' => $import->details,
            'hidden' => $import->hiddenDetails,
        ]);
    }

    public function create()
    {
        $machines = Machine::orderBy('machine_number')->get();

        return view('pm-schedules.create', compact('machines'));
    }

    public function store(Request $request)
    {

        $dueDate = Carbon::parse($request->plan_date)->addDays(14);
        $request->validate([
            'machine_id' => 'required|exists:machines,id',
            'order_number' => 'required|unique:pm_schedules',
            'plan_month' => 'required',
            'plan_year' => 'required',
            'plan_date' => 'required|date',
        ]);

        $machine = Machine::findOrFail($request->machine_id);
        $lastPm = PMSchedule::where('machine_id', $request->machine_id)
            ->where('status', 'DONE')
            ->latest('actual_date')
            ->value('actual_date');

        PMSchedule::create([
            'machine_id' => $machine->id,
            'machine_number' => $machine->machine_number,
            'machine_type' => $machine->machine_type,
            'area' => $machine->area,

            'order_number' => $request->order_number,
            'plan_month' => $request->plan_month,
            'plan_year' => $request->plan_year,
            'plan_date' => $request->plan_date,
            'due_date' => $dueDate,
            'last_pm' => $lastPm,

            'status' => 'OPEN',
        ]);

        return redirect()
            ->route('pm-schedules.index')
            ->with('success', 'PM Schedule created successfully');
    }

    public function scan()
    {
        abort_unless(auth()->user()->isPic(), 403, 'Scan QR untuk Isi PM hanya tersedia untuk role PIC.');

        return view('pm-schedules.scan');
    }

    public function scanResolve(string $machineNumber)
    {
        abort_unless(auth()->user()->isPic(), 403, 'Scan QR untuk Isi PM hanya tersedia untuk role PIC.');

        $number = $this->normalizeScannedMachineNumber($machineNumber);
        $machine = Machine::where('machine_number', $number)->first();

        if (! $machine) {
            return redirect()->route('pm-schedules.scan')
                ->with('error', "Mesin dengan nomor \"{$number}\" tidak ditemukan.");
        }

        $user = auth()->user();

        $pmSchedule = PMSchedule::where('machine_number', $machine->machine_number)
            ->whereIn('status', ['OPEN', 'MISSED', 'IN_PROGRESS'])
            ->orderByRaw("CASE WHEN status = 'IN_PROGRESS' THEN 0 ELSE 1 END")
            ->orderBy('due_date')
            ->orderBy('id')
            ->get()
            ->first(fn (PMSchedule $pm) => $pm->isAccessibleBy($user));

        if (! $pmSchedule) {
            return redirect()->route('pm-schedules.scan')
                ->with('error', "Tidak ada PM Schedule aktif untuk mesin \"{$machine->machine_number}\" yang bisa diakses akun Anda.");
        }

        return redirect()->route('pm-schedules.edit', ['pm_schedule' => $pmSchedule->id]);
    }

    /**
     * QR codes printed via MachineQrDocx encode a full URL
     * (url('/m/'.$machine->machine_number)), not a bare number. Accept
     * either form here so manual entry or a bookmarked link still works.
     */
    private function normalizeScannedMachineNumber(string $raw): string
    {
        $value = trim($raw);

        if (filter_var($value, FILTER_VALIDATE_URL)) {
            $segments = array_values(array_filter(explode('/', rtrim(parse_url($value, PHP_URL_PATH) ?? '', '/'))));
            $value = $segments ? rawurldecode(end($segments)) : $value;
        }

        return $value;
    }

    public function edit(PMSchedule $pmSchedule)
    {
        $this->authorizeScheduleAccess($pmSchedule);
        $user = auth()->user();

        if ($user->isPic() && $pmSchedule->pic !== $user->name) {
            abort(403);
        }
        $bigProblems = MachineProblem::where(
            'machine_type',
            $pmSchedule->machine_type
        )
            ->orderBy('problem')
            ->get();

        $problemFindings = MachineProblemFinding::all()
            ->groupBy(function ($item) {
                return strtolower(trim($item->category));
            });

        $measurements = MachineMeasurement::where('machine_type', $pmSchedule->machine_type)
            ->orderBy('measurement_item')
            ->get();

        $spareparts = Sparepart::select(
            'id',
            'material_number',
            'description',
            'location',
            'remarks',
            'unit'
        )
            ->orderBy('description')
            ->get();

        // ambil data PM yang sudah ada untuk schedule ini
        $pmMeasurements = PMMeasurement::where(
            'pm_schedule_id',
            $pmSchedule->id
        )->get();

        $pmProblems = PMProblem::with([
            'machineProblem',
            'machineProblemFinding',
        ])
            ->where(
                'pm_schedule_id',
                $pmSchedule->id
            )
            ->get();

        $pmSpareparts = PMSparepart::with('sparepart')
            ->where(
                'pm_schedule_id',
                $pmSchedule->id
            )
            ->get();

        // Sparepart Planning: suggest the mandatory spareparts of this
        // machine type as UNSAVED rows. Nothing is written here — they only
        // become pm_spareparts when the PIC saves, via the normal save path.
        $mandatoryPrefilled = false;

        if ($pmSpareparts->isEmpty()
            && ! $pmSchedule->no_sparepart
            && ! in_array($pmSchedule->status, PMSchedule::DONE_STATUSES, true)) {
            $pmSpareparts = MandatorySparepart::with('sparepart')
                ->where('machine_type', $pmSchedule->machine_type)
                ->get()
                ->sortBy(fn ($m) => $m->sparepart->material_number, SORT_NATURAL)
                ->map(fn ($m) => (new PMSparepart([
                    'sparepart_id' => $m->sparepart_id,
                    'qty' => $m->qty,
                ]))->setRelation('sparepart', $m->sparepart))
                ->values();

            $mandatoryPrefilled = $pmSpareparts->isNotEmpty();
        }

        $lastPm = PMSchedule::where('machine_number', $pmSchedule->machine_number)
            ->whereNotNull('actual_date')
            ->where('id', '!=', $pmSchedule->id)
            ->latest('actual_date')
            ->value('actual_date');

        $lastPm = $lastPm ? Carbon::parse($lastPm) : null;

        $scheduleArea = Area::where('name', $pmSchedule->area)->first();

        $pics = User::query()
            ->when($scheduleArea, fn ($q) => $q->where('role', User::ROLE_PIC)->where('area_id', $scheduleArea->id))
            ->orderBy('name')
            ->get();

        $openFindings = app(MachineOpenFindings::class)->forSchedule($pmSchedule, $user);

        return view('pm-schedules.edit', compact(
            'pmSchedule',
            'bigProblems',
            'problemFindings',
            'measurements',
            'spareparts',
            'pmMeasurements',
            'pmProblems',
            'pmSpareparts',
            'mandatoryPrefilled',
            'lastPm',
            'pics',
            'openFindings'
        ));
    }

    public function update(Request $request, PMSchedule $pmSchedule)
    {
        $this->authorizeScheduleAccess($pmSchedule);
        $user = auth()->user();

        if ($user->isPic() && $pmSchedule->pic !== $user->name) {
            abort(403);
        }

        if ($pmSchedule->isLocked()) {
            return redirect()
                ->route('pm-schedules.edit', ['pm_schedule' => $pmSchedule->id, 'page' => $request->input('return_page')])
                ->with('warning', 'This PM is finished and locked. Ask a koordinator to reopen edit.');
        }

        if (! $user->isAdmin() && ! $user->isKoordinator()) {
            $request->merge([
                'pic' => $pmSchedule->pic,
            ]);
        }

        // VALIDASI INPUT — rule set lives in PMScheduleSaveService::rules()
        // so the online request and the offline sync handler never drift.
        $request->validate(PMScheduleSaveService::rules($request->has('sessions')), PMScheduleSaveService::messages());

        // Server-side duration and persistence — PM_SAVE business logic
        // lives in PMScheduleSaveService so it can later be reused by an
        // offline sync replay without duplicating the rule.
        $data = $request->only([
            'order_number', 'pic', 'oil_change', 'greasing', 'wo_zsbp', 'remarks',
            'sessions', 'actual_date', 'start_time', 'end_time',
            'measurements', 'problems', 'spareparts', 'no_problem', 'no_sparepart',
        ]);

        app(PMScheduleSaveService::class)->save($pmSchedule, $data);

        return redirect()
            ->route('pm-schedules.checklist', ['pmSchedule' => $pmSchedule->id, 'page' => $request->input('return_page')])
            ->with('success', 'PM Progress Saved');

    }

    public function checklist(PMSchedule $pmSchedule)
    {
        $this->authorizeScheduleAccess($pmSchedule);
        // Load work sessions to decide which execution date to display (avoid N+1 in view)
        $pmSchedule->load('workSessions');

        $checklists = MachineChecklist::where(
            'machine_type',
            $pmSchedule->machine_type
        )
            ->orderBy('section_order')
            ->orderBy('item_order')
            ->get();

        $pmChecklists = PMChecklist::where(
            'pm_schedule_id',
            $pmSchedule->id
        )->get()
            ->keyBy('machine_checklist_id');

        // Server state as stored right now (before any session draft below
        // overrides it) — the offline device sends this back as
        // expected_state so PM_CHECKLIST_SAVE can detect checklist edits made
        // elsewhere in the meantime.
        $checklistBaseline = (object) PMChecklistSaveService::normalizeState($pmChecklists);

        // Temporary draft (Save Checklist rejected by Fill PM validation) overrides DB values per item
        foreach ((array) session('pm_checklist_draft.'.$pmSchedule->id, []) as $row) {
            if (! empty($row['machine_checklist_id'])) {
                $pmChecklists[(int) $row['machine_checklist_id']] = (object) $row;
            }
        }

        // Decide execution / actual date for display on checklist page
        $executionDate = null;

        if ($pmSchedule->relationLoaded('workSessions') && $pmSchedule->workSessions->isNotEmpty()) {
            // Sort by actual_date and start_time to deterministically pick the last session
            $lastSession = $pmSchedule->workSessions->sortBy(function ($ws) {
                return ($ws->actual_date ?? '').' '.($ws->start_time ?? '00:00');
            })->last();

            if ($lastSession && $lastSession->actual_date) {
                $executionDate = Carbon::parse($lastSession->actual_date);
            }
        }

        // Fallback to legacy single-day actual_date when no work sessions exist
        if (! $executionDate && $pmSchedule->actual_date) {
            $executionDate = Carbon::parse($pmSchedule->actual_date);
        }

        $nextPm = $executionDate
            ? $executionDate->copy()
            : null;

        if ($nextPm) {

            $unit = strtolower(trim($pmSchedule->machine->pm_cycle_unit));
            $value = (int) $pmSchedule->machine->pm_cycle_value;

            match ($unit) {
                'day' => $nextPm->addDays($value),
                'week' => $nextPm->addWeeks($value),
                'month' => $nextPm->addMonths($value),
                'hour' => $nextPm->addHours($value),
                default => null,
            };
        }

        $spareCost = PMSparepart::with('sparepart')
            ->where('pm_schedule_id', $pmSchedule->id)
            ->get()
            ->sum(function ($item) {
                return ($item->qty ?? 0) * ($item->sparepart->price ?? 0);
            });

        return view(
            'pm-schedules.checklist',
            compact(
                'pmSchedule',
                'checklists',
                'pmChecklists',
                'checklistBaseline',
                'nextPm',
                'spareCost',
                'executionDate'
            )
        );
    }

    public function saveChecklist(Request $request, PMSchedule $pmSchedule)
    {
        $this->authorizeScheduleAccess($pmSchedule);

        if ($pmSchedule->isLocked()) {
            return redirect()
                ->route('pm-schedules.checklist', ['pmSchedule' => $pmSchedule->id])
                ->with('warning', 'This PM is finished and locked. Ask a koordinator to reopen edit.');
        }

        $checklistService = app(PMChecklistSaveService::class);
        $completionErrors = $checklistService->completionErrors($pmSchedule);
        $checklistErrors = $checklistService->checklistErrors($pmSchedule, (array) $request->checklists);

        if (! empty($completionErrors) || ! empty($checklistErrors)) {

            // Keep the user's unsaved checklist input (session only, never persisted to DB)
            session()->put(
                'pm_checklist_draft.'.$pmSchedule->id,
                collect((array) $request->checklists)
                    ->map(fn ($row) => Arr::only((array) $row, [
                        'machine_checklist_id', 'clean', 'check', 'lubrication', 'replace', 'remarks',
                    ]))
                    ->values()
                    ->all()
            );

            // Fill PM prerequisites (oil change/greasing/problem/measurement/
            // sparepart/...) are only editable on the Fill PM page, so send
            // the user there to fix them.
            if (! empty($completionErrors)) {
                return redirect()
                    ->route('pm-schedules.edit', ['pm_schedule' => $pmSchedule->id, 'page' => $request->input('return_page')])
                    ->with(
                        'warning',
                        'Fill PM is incomplete: '.implode(', ', $completionErrors)
                    );
            }

            // Checklist-only errors are fixed right here, so stay on the
            // checklist page instead of bouncing to Fill PM.
            return redirect()
                ->route('pm-schedules.checklist', ['pmSchedule' => $pmSchedule->id, 'page' => $request->input('return_page')])
                ->with('warning', implode(', ', $checklistErrors));

        }

        $checklistService->save($pmSchedule, (array) $request->checklists);
        session()->forget('pm_checklist_draft.'.$pmSchedule->id);

        return redirect()
            ->route('pm-schedules.index', ['page' => $request->input('return_page')])
            ->with('success', 'PM Checklist saved successfully');

    }

    public function exportPdf(PMSchedule $pmSchedule)
    {
        $this->authorizeScheduleAccess($pmSchedule);

        $pmSchedule->load([
            'measurements',
            'problems.machineProblem',
            'problems.machineProblemFinding',
            'spareparts.sparepart',
            'checklists.machineChecklist',
        ]);

        $totalCost = $pmSchedule->spareparts->sum(
            fn ($item) => ($item->qty ?? 0) * ($item->sparepart->price ?? 0)
        );

        // Same box layout as the checklist export: every item of this machine
        // type, plus any saved item whose master row has since moved to
        // another type, so no recorded result drops out of the record.
        $checklistResults = $pmSchedule->checklists->keyBy('machine_checklist_id');
        $checklistItems = MachineChecklist::query()
            ->where('machine_type', $pmSchedule->machine_type)
            ->orWhereIn('id', $checklistResults->keys())
            ->orderBy('section_order')
            ->orderBy('item_order')
            ->get();

        $statusLabel = $pmSchedule->status
            ? ucwords(strtolower(str_replace('_', ' ', $pmSchedule->status)))
            : '-';

        $formatDate = fn ($date) => $date ? Carbon::parse($date)->format('d-m-Y') : '-';

        try {
            $pdf = Pdf::loadView('pm-schedules.pdf', [
                'pmSchedule' => $pmSchedule,
                'totalCost' => $totalCost,
                'checklistItems' => $checklistItems,
                'checklistResults' => $checklistResults,
                'statusLabel' => $statusLabel,
                'planDate' => $formatDate($pmSchedule->plan_date),
                'dueDate' => $formatDate($pmSchedule->due_date),
                'actionDate' => $formatDate($pmSchedule->actual_date),
                'generatedAt' => Carbon::now()->format('d-m-Y H:i'),
            ])->setPaper('a4', 'portrait');

            // Returned as base64 inside a JSON payload (not a raw
            // application/pdf/attachment response) so that download
            // managers with aggressive browser integration (e.g. IDM),
            // which hook network responses by content-type/extension
            // rather than only link clicks, never recognize this as a
            // downloadable file and hijack it. The real PDF Blob is
            // reconstructed client-side with no further network request.
            return response()->json([
                'filename' => $this->pdfFilename($pmSchedule),
                'content' => base64_encode($pdf->output()),
            ]);
        } catch (Throwable $e) {
            Log::error('Failed to generate PM Schedule PDF', [
                'pm_schedule_id' => $pmSchedule->id,
                'error' => $e->getMessage(),
            ]);

            abort(500, 'Failed to generate PDF. Please try again later.');
        }
    }

    private function pdfFilename(PMSchedule $pmSchedule): string
    {
        $machine = $pmSchedule->machine_number
            ? preg_replace('/[^A-Za-z0-9_-]/', '', $pmSchedule->machine_number)
            : 'machine';

        $order = $pmSchedule->order_number
            ? preg_replace('/[^A-Za-z0-9_-]/', '', $pmSchedule->order_number)
            : 'NA';

        $date = $pmSchedule->plan_date
            ? Carbon::parse($pmSchedule->plan_date)->format('Y-m-d')
            : Carbon::now()->format('Y-m-d');

        return "PM_{$machine}_{$order}_{$date}.pdf";
    }

    public function assignPic(Request $request, PMSchedule $pmSchedule)
    {
        $user = auth()->user();

        // ADMIN boleh assign ke semua area
        if (! $user->isAdmin()) {
            $this->authorizeScheduleAccess($pmSchedule);
        }

        abort_unless(! $pmSchedule->isLocked(), 403);

        $scheduleArea = Area::where('name', $pmSchedule->area)->first();

        abort_unless($scheduleArea, 403);

        $request->validate([
            'pic' => [
                'nullable',
                'string',
                'max:255',
                Rule::exists('users', 'name')
                    ->where(fn ($query) => $query->where('role', User::ROLE_PIC)->where('area_id', $scheduleArea->id)),
            ],
        ]);

        $pmSchedule->update([
            'pic' => $request->pic,
        ]);

        return response()->json([
            'success' => true,
        ]);
    }

    /**
     * Start PM Activity — records the moment the PIC begins work on this
     * schedule, using the EXISTING pm_schedules.start_time (time-of-day)
     * and pm_schedules.actual_date (date) columns. No new column, no new
     * table: "started" simply means start_time is populated while the PM is
     * not yet finished (see PMSchedule::isActiveActivity()).
     *
     * This deliberately does NOT change the Fill PM workflow. The only
     * status effect is the same forward OPEN -> IN_PROGRESS transition that
     * Fill PM's update() already performs; MISSED / IN_PROGRESS / finished
     * schedules keep their status.
     */
    public function start(Request $request, PMSchedule $pmSchedule)
    {
        $this->authorizeScheduleAccess($pmSchedule);

        $result = app(PMStartService::class)->start(
            $pmSchedule,
            $request->user(),
            $request->input('started_at'),
            $request->boolean('confirm_end_start')
        );

        return match ($result['outcome']) {
            PMStartService::OUTCOME_ALREADY_FINISHED => back()->with('warning', 'This PM is already finished.'),
            PMStartService::OUTCOME_ALREADY_STARTED => back()->with('warning', 'This PM activity has already been started.'),
            PMStartService::OUTCOME_ACTIVITY_CONFLICT => back()->with('activity_conflict', $this->activityConflictPayload(
                $result['conflict'],
                route('pm-schedules.start', $pmSchedule),
                $result['requested_started_at'],
            )),
            PMStartService::OUTCOME_STARTED => back()->with('success', 'PM activity started at '.$result['started_at']->format('d M Y H:i').'.'),
        };
    }

    /**
     * Revert to Open — undoes the OPEN -> IN_PROGRESS transition made by
     * Start/Fill PM, for the case where a PM was started or filled by
     * mistake and isn't actually going to happen (yet). ADMIN/KOORDINATOR
     * only (enforced by the route's role middleware + area scoping below).
     *
     * Clears the same start markers PMStartService/PMScheduleSaveService set
     * (start_time, actual_date, end_time, duration) and any work sessions,
     * so the schedule looks exactly like a fresh OPEN one — it does NOT
     * touch order_number/pic/remarks/measurements/problems/spareparts,
     * which the PIC may still want when they fill it again.
     */
    public function revertToOpen(PMSchedule $pmSchedule)
    {
        $this->authorizeScheduleAccess($pmSchedule);

        if ($pmSchedule->status !== 'IN_PROGRESS') {
            return back()->with('warning', 'Only a PM that is In Progress can be reverted to Open.');
        }

        DB::transaction(function () use ($pmSchedule) {
            $pmSchedule->workSessions()->delete();

            $pmSchedule->update([
                'status' => 'OPEN',
                'start_time' => null,
                'actual_date' => null,
                'end_time' => null,
                'duration' => null,
            ]);
        });

        return back()->with('success', 'PM Schedule reverted to Open.');
    }

    /**
     * Reopen Edit — unlocks a finished PM (FINISHED / FINISHED_ON_TIME) so
     * it can be edited again. Unlike revertToOpen() above, this does NOT
     * wipe start_time/actual_date/work sessions or any checklist/
     * measurement/problem/sparepart data: it only moves the status back to
     * IN_PROGRESS so Fill PM / Save Checklist accept writes again. ADMIN/
     * KOORDINATOR only (enforced by the route's role middleware too).
     */
    public function reopenEdit(PMSchedule $pmSchedule)
    {
        $this->authorizeScheduleAccess($pmSchedule);
        $user = auth()->user();

        abort_unless($user->isAdmin() || $user->isKoordinator(), 403);

        if (! $pmSchedule->isLocked()) {
            return back()->with('warning', 'This PM is not finished yet, no need to reopen it.');
        }

        $pmSchedule->update(['status' => 'IN_PROGRESS']);

        return redirect()
            ->route('pm-schedules.edit', ['pm_schedule' => $pmSchedule->id])
            ->with('success', 'PM edit reopened.');
    }

    private function authorizeScheduleAccess(PMSchedule $pmSchedule): void
    {
        abort_unless($pmSchedule->isAccessibleBy(auth()->user()), 403);
    }

    public function destroy(PMSchedule $pmSchedule)
    {
        $this->authorizeScheduleAccess($pmSchedule);
        $pmSchedule->delete();

        return back()->with('success', 'PM Schedule deleted');
    }
}
