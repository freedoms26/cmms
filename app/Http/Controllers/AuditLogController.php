<?php

namespace App\Http\Controllers;

use App\Models\Area;
use App\Models\AuditLog;
use App\Models\GearboxRecord;
use App\Models\Greasing;
use App\Models\GreasingPoint;
use App\Models\Group;
use App\Models\Machine;
use App\Models\MachineChecklist;
use App\Models\MachineMeasurement;
use App\Models\MachineProblem;
use App\Models\MachineProblemFinding;
use App\Models\PMSchedule;
use App\Models\PredictiveWorkOrder;
use App\Models\SmallPmRow;
use App\Models\Sparepart;
use App\Models\SparepartInjectionImport;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Read-only view of the audit trail (ADMIN). There is deliberately no edit
 * or delete action: entries leave only through the retention job.
 */
class AuditLogController extends Controller
{
    private const DEFAULT_DAYS = 7;

    /** Hard cap on one CSV export, so a wide filter cannot exhaust the server. */
    private const EXPORT_LIMIT = 50000;

    /** Subjects that have a page of their own, keyed by model class. */
    private const SUBJECT_ROUTES = [
        Machine::class => 'machines.show',
        PMSchedule::class => 'pm-schedules.show',
        Greasing::class => 'greasings.show',
        GreasingPoint::class => 'greasing-points.edit',
        Group::class => 'groups.show',
        MachineChecklist::class => 'machine-checklists.show',
        MachineMeasurement::class => 'machine-measurements.show',
        MachineProblem::class => 'machine-problems.show',
        MachineProblemFinding::class => 'machine-problem-findings.show',
        SmallPmRow::class => 'small-pm-rows.show',
        Sparepart::class => 'spareparts.show',
        SparepartInjectionImport::class => 'sparepart-injection.show',
        GearboxRecord::class => 'gearbox-records.edit',
        PredictiveWorkOrder::class => 'predictive.show',
        Area::class => 'areas.edit',
        User::class => 'users.edit',
    ];

    public function index(Request $request): View
    {
        $filters = $this->filters($request);

        $logs = $this->query($filters)
            ->with(['causer', 'subject'])
            ->paginate(50)
            ->withQueryString();

        return view('audit-logs.index', [
            'logs' => $logs,
            'filters' => $filters,
            'users' => User::query()->orderBy('name')->get(['id', 'name', 'role']),
            'categories' => AuditLog::CATEGORIES,
            'events' => AuditLog::query()->whereNotNull('event')->distinct()->orderBy('event')->pluck('event'),
            'modules' => AuditLog::query()->whereNotNull('subject_type')->distinct()->pluck('subject_type')
                ->mapWithKeys(fn ($type) => [$type => AuditLog::moduleLabel($type)])
                ->sort(),
            'subjectUrl' => fn (AuditLog $log) => $this->subjectUrl($log),
        ]);
    }

    public function show(AuditLog $auditLog): View
    {
        $auditLog->load(['causer', 'subject']);

        $batch = $auditLog->batch_uuid === null
            ? collect()
            : AuditLog::query()
                ->where('batch_uuid', $auditLog->batch_uuid)
                ->whereKeyNot($auditLog->getKey())
                ->orderBy('id')
                ->limit(100)
                ->get();

        $history = $auditLog->subject_type === null
            ? collect()
            : AuditLog::query()
                ->where('subject_type', $auditLog->subject_type)
                ->where('subject_id', $auditLog->subject_id)
                ->whereKeyNot($auditLog->getKey())
                ->latest('id')
                ->limit(20)
                ->get();

        return view('audit-logs.show', [
            'log' => $auditLog,
            'batch' => $batch,
            'history' => $history,
            'subjectUrl' => $this->subjectUrl($auditLog),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $filters = $this->filters($request);
        $query = $this->query($filters)->reorder();
        $filename = sprintf('audit-log_%s_%s.csv', $filters['from']->format('Ymd'), $filters['to']->format('Ymd'));

        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');

            if ($out === false) {
                return;
            }

            fwrite($out, "\xEF\xBB\xBF"); // BOM so Excel opens UTF-8 correctly.
            fputcsv($out, ['ID', 'Time', 'User', 'Role', 'Category', 'Event', 'Description', 'Module', 'Record ID', 'IP', 'Method', 'URL', 'Batch', 'Changes']);

            foreach ($query->lazyByIdDesc(500, 'id') as $i => $log) {
                if ($i >= self::EXPORT_LIMIT) {
                    break;
                }

                fputcsv($out, [
                    $log->id,
                    $log->created_at?->format('Y-m-d H:i:s'),
                    $log->causer_name ?? 'System',
                    $log->causer_role,
                    $log->categoryLabel(),
                    $log->event,
                    $log->description,
                    AuditLog::moduleLabel($log->subject_type),
                    $log->subject_id,
                    $log->ip_address,
                    $log->method,
                    $log->url,
                    $log->batch_uuid,
                    json_encode($log->properties, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                ]);
            }

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @return array{from: CarbonImmutable, to: CarbonImmutable, user: ?int, category: ?string, event: ?string, module: ?string, q: ?string}
     */
    private function filters(Request $request): array
    {
        $validated = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'user' => ['nullable', 'integer'],
            'category' => ['nullable', 'string', 'max:50'],
            'event' => ['nullable', 'string', 'max:50'],
            'module' => ['nullable', 'string', 'max:255'],
            'q' => ['nullable', 'string', 'max:100'],
        ]);

        $to = isset($validated['to']) ? CarbonImmutable::parse($validated['to']) : CarbonImmutable::today();
        $from = isset($validated['from']) ? CarbonImmutable::parse($validated['from']) : $to->subDays(self::DEFAULT_DAYS - 1);

        return [
            'from' => $from->startOfDay(),
            'to' => $to->endOfDay(),
            'user' => isset($validated['user']) ? (int) $validated['user'] : null,
            'category' => $validated['category'] ?? null,
            'event' => $validated['event'] ?? null,
            'module' => $validated['module'] ?? null,
            'q' => isset($validated['q']) ? trim($validated['q']) : null,
        ];
    }

    /**
     * @param  array{from: CarbonImmutable, to: CarbonImmutable, user: ?int, category: ?string, event: ?string, module: ?string, q: ?string}  $filters
     * @return Builder<AuditLog>
     */
    private function query(array $filters): Builder
    {
        return AuditLog::query()
            ->whereBetween('created_at', [$filters['from'], $filters['to']])
            ->when($filters['user'], fn ($q, $id) => $q->where('causer_type', (new User)->getMorphClass())->where('causer_id', $id))
            ->when($filters['category'], fn ($q, $v) => $q->where('log_name', $v))
            ->when($filters['event'], fn ($q, $v) => $q->where('event', $v))
            ->when($filters['module'], fn ($q, $v) => $q->where('subject_type', $v))
            ->when($filters['q'], function ($q, $term) {
                $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term).'%';

                $q->where(function ($q) use ($term, $like) {
                    $q->where('description', 'like', $like)
                        ->orWhere('causer_name', 'like', $like)
                        ->orWhere('ip_address', 'like', $like)
                        ->orWhere('properties', 'like', $like);

                    if (ctype_digit($term)) {
                        $q->orWhere('subject_id', (int) $term)->orWhere('id', (int) $term);
                    }
                });
            })
            ->orderByDesc('id');
    }

    private function subjectUrl(AuditLog $log): ?string
    {
        $route = self::SUBJECT_ROUTES[$log->subject_type] ?? null;

        if ($route === null || $log->subject === null || ! Route::has($route)) {
            return null;
        }

        return route($route, $log->subject);
    }
}
