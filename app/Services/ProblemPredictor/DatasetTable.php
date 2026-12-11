<?php

namespace App\Services\ProblemPredictor;

use App\Models\GearboxRecord;
use App\Models\Greasing;
use App\Models\GreasingFinding;
use App\Models\Group;
use App\Models\OilAudit;
use App\Models\OilAuditFollowUp;
use App\Models\PMChecklist;
use App\Models\PMMeasurement;
use App\Models\PMSchedule;
use App\Models\PMSparepart;
use App\Models\PredictiveData;
use App\Models\PredictiveWorkOrder;
use App\Models\SmallPmFinding;
use App\Models\SmallPmRow;
use App\Models\SmallPmSchedule;
use App\Services\SparepartPlanningService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The flat table behind the Dataset tab and its CSV: one row per finished PM, the
 * machine number first, everything recorded about that machine in between, and the
 * PM result last.
 *
 * Each source is read once, not once per row. Sources dated "before" are limited to
 * days earlier than the PM's first working day. A blank cell means the machine has
 * no earlier record in that module; a 0 means it has records but none in the window.
 * People's names, order numbers and free-text remarks are deliberately left out.
 */
class DatasetTable
{
    public const TIMING_MASTER = 'master';

    public const TIMING_DURING = 'during';

    public const TIMING_BEFORE = 'before';

    public const TIMING_RESULT = 'result';

    /** The key and the answer: a dataset without them is not worth reading. */
    public const ALWAYS_SHOWN = ['machine', 'result'];

    private const OIL_WINDOW_SHORT = 30;

    private const OIL_WINDOW_LONG = 60;

    private const PREDICTIVE_WINDOW = 90;

    private const CONDITION_SEVERITY = ['KRITIS', 'PAS_GARIS', 'HAMPIR_GARIS', 'GLASS_BUREM', 'OLI_KERUH', 'PANTAU', 'OKE'];

    private const BELT_ITEMS = [
        'belt take up' => 'belt_take_up_hz',
        'belt level wind' => 'belt_level_wind_hz',
        'belt main motor' => 'belt_main_motor_hz',
        'belt head capstan' => 'belt_head_capstan_hz',
        'belt capstan 1-2-4' => 'belt_capstan_124_hz',
    ];

    /** Fill PM stores both clearances in one text, "first/second": capstan is radial/axial, spool holder is oblak/oleng. */
    private const CLEARANCE_ITEMS = [
        'capstan 1' => ['capstan_1', 'radial', 'axial'],
        'capstan 2' => ['capstan_2', 'radial', 'axial'],
        'capstan 3' => ['capstan_3', 'radial', 'axial'],
        'capstan 4' => ['capstan_4', 'radial', 'axial'],
        'spool holder' => ['spool_holder', 'oblak', 'oleng'],
    ];

    /** @return array<string, array{label: string, timing: string, note: string}> */
    public static function groups(): array
    {
        return [
            'machine' => ['label' => 'Machine', 'timing' => self::TIMING_MASTER, 'note' => 'From the machine master.'],
            'fill_pm' => ['label' => 'Fill PM', 'timing' => self::TIMING_DURING, 'note' => 'Entered while this PM is done.'],
            'measurements' => ['label' => 'Measurements', 'timing' => self::TIMING_DURING, 'note' => 'Entered while this PM is done, before the repair. Only the items of the machine type are filled.'],
            'checklist' => ['label' => 'PM checklist', 'timing' => self::TIMING_DURING, 'note' => 'Counts over the checklist of this PM.'],
            'oil' => ['label' => 'Oil audit', 'timing' => self::TIMING_BEFORE, 'note' => 'Weekly audits and follow-ups dated before this PM started.'],
            'pred_vibration' => ['label' => 'Predictive: Vibration', 'timing' => self::TIMING_BEFORE, 'note' => 'Predictive Data rows of the Vibration type, last 90 days.'],
            'pred_air' => ['label' => 'Predictive: Air Leaked', 'timing' => self::TIMING_BEFORE, 'note' => 'Predictive Data rows of the Air Leaked type, last 90 days.'],
            'pred_wo' => ['label' => 'Predictive work orders', 'timing' => self::TIMING_BEFORE, 'note' => 'Predictive work orders and the actions taken on them.'],
            'other' => ['label' => 'Greasing, Small PM, Gearbox', 'timing' => self::TIMING_BEFORE, 'note' => 'Greasing and Small PM follow the machine\'s group or row; Gearbox records follow the machine number.'],
            'result' => ['label' => 'Result', 'timing' => self::TIMING_RESULT, 'note' => 'What the PM recorded. This is what a model would learn to predict.'],
        ];
    }

    /** @return list<array{key: string, label: string, group: string, type: string}> */
    public static function columns(): array
    {
        $c = fn (string $group, string $key, string $label, string $type = 'number') => compact('group', 'key', 'label', 'type');

        $columns = [
            $c('machine', 'machine_number', 'Machine number', 'text'),
            $c('machine', 'machine_type', 'Machine type', 'text'),
            $c('machine', 'area', 'Area', 'text'),
            $c('machine', 'group', 'Group', 'text'),
            $c('machine', 'pm_cycle_weeks', 'PM cycle (weeks)'),
            $c('fill_pm', 'plan_date', 'Plan date', 'date'),
            $c('fill_pm', 'start_date', 'Start date', 'date'),
            $c('fill_pm', 'end_date', 'End date', 'date'),
            $c('fill_pm', 'work_days', 'Work days'),
            $c('fill_pm', 'duration_min', 'Duration (min)'),
            $c('fill_pm', 'oil_change', 'Oil change', 'text'),
            $c('fill_pm', 'greasing', 'Greasing', 'text'),
            $c('fill_pm', 'gearbox_problem', 'Gearbox problem', 'text'),
            $c('fill_pm', 'no_problem', 'No problem found', 'text'),
            $c('fill_pm', 'no_sparepart', 'No sparepart used', 'text'),
            $c('fill_pm', 'spareparts_count', 'Sparepart lines'),
            $c('fill_pm', 'spareparts_qty', 'Sparepart qty'),
            $c('fill_pm', 'spareparts', 'Spareparts', 'text'),
        ];

        foreach (self::BELT_ITEMS as $item => $key) {
            $columns[] = $c('measurements', $key, ucfirst($item).' (Hz)');
        }
        foreach (self::CLEARANCE_ITEMS as $item => [$key, $first, $second]) {
            $columns[] = $c('measurements', "{$key}_{$first}", ucfirst($item)." {$first} (mm)");
            $columns[] = $c('measurements', "{$key}_{$second}", ucfirst($item)." {$second} (mm)");
        }

        return [
            ...$columns,
            $c('checklist', 'items_total', 'Checklist items'),
            $c('checklist', 'check_yes', 'Check'),
            $c('checklist', 'clean_yes', 'Clean'),
            $c('checklist', 'lubrication_yes', 'Lubrication'),
            $c('checklist', 'replace_yes', 'Replace'),
            $c('checklist', 'items_with_remarks', 'Items with remarks'),
            $c('oil', 'oil_audits_30d', 'Audits, 30 days'),
            $c('oil', 'oil_audits_60d', 'Audits, 60 days'),
            $c('oil', 'oil_last_audit_date', 'Last audit', 'date'),
            $c('oil', 'oil_last_condition', 'Last condition', 'text'),
            $c('oil', 'oil_worst_condition_60d', 'Worst condition, 60 days', 'text'),
            $c('oil', 'oil_abnormal_60d', 'Not Oke, 60 days'),
            $c('oil', 'oil_followups_since_prev_pm', 'Follow-ups since previous PM'),
            $c('oil', 'oil_followup_findings', 'Follow-up findings', 'text'),
            $c('pred_vibration', 'vibration_records_90d', 'Records, 90 days'),
            $c('pred_vibration', 'vibration_last_grade', 'Last grade', 'text'),
            $c('pred_vibration', 'vibration_fault_count_90d', 'Faults, 90 days'),
            $c('pred_vibration', 'vibration_last_measure_date', 'Last measured', 'date'),
            $c('pred_air', 'air_records_90d', 'Records, 90 days'),
            $c('pred_air', 'air_last_grade', 'Last grade', 'text'),
            $c('pred_air', 'air_fault_count_90d', 'Faults, 90 days'),
            $c('pred_air', 'air_last_measure_date', 'Last measured', 'date'),
            $c('pred_wo', 'wo_open_at_start', 'Open at start'),
            $c('pred_wo', 'wo_total_before', 'Total before'),
            $c('pred_wo', 'wo_action_problems', 'Action problems', 'text'),
            $c('other', 'greasing_last_date', 'Greasing, last done', 'date'),
            $c('other', 'greasing_findings_before', 'Greasing findings'),
            $c('other', 'small_pm_cleaning_last_date', 'Motor cleaning, last done', 'date'),
            $c('other', 'small_pm_filter_last_date', 'Filter change, last done', 'date'),
            $c('other', 'small_pm_filter_findings_before', 'Dead filter findings'),
            $c('other', 'gearbox_records_before', 'Gearbox records'),
            $c('other', 'gearbox_last_problem', 'Last gearbox problem', 'text'),
            $c('result', 'pm_result', 'PM result', 'text'),
            $c('result', 'problem_count', 'Problems'),
        ];
    }

    /**
     * @param  array{area?: string, machine_type?: string, machine?: string, from?: string, to?: string}  $filters
     * @return list<array<string, mixed>> newest PM first; a value is null, a number, or a string
     */
    public function rows(array $filters = []): array
    {
        $pms = $this->finishedPms();
        $source = $this->load($pms);

        $rows = [];
        foreach ($pms as $pm) {
            $rows[] = $this->row($pm, $source);
        }

        $rows = array_values(array_filter($rows, fn (array $row) => $this->matches($row, $filters)));
        usort($rows, fn (array $a, array $b) => [$b['start_date'], $a['machine_number']] <=> [$a['start_date'], $b['machine_number']]);

        return $rows;
    }

    /**
     * Share of rows with at least one value, per group.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, array{rows_with_data: int, total: int}>
     */
    public static function completeness(array $rows): array
    {
        $keys = [];
        foreach (self::columns() as $column) {
            $keys[$column['group']][] = $column['key'];
        }

        $result = [];
        foreach (self::groups() as $group => $_) {
            $withData = 0;
            foreach ($rows as $row) {
                foreach ($keys[$group] as $key) {
                    if ($row[$key] !== null && $row[$key] !== '') {
                        $withData++;

                        break;
                    }
                }
            }
            $result[$group] = ['rows_with_data' => $withData, 'total' => count($rows)];
        }

        return $result;
    }

    /** What a cell shows and what the CSV writes. */
    public static function display(array $row, string $key): string
    {
        $value = $row[$key] ?? null;

        if ($value === null) {
            return '';
        }

        return is_float($value) ? rtrim(rtrim(number_format($value, 3, '.', ''), '0'), '.') : (string) $value;
    }

    /** @return Collection<int, PMSchedule> */
    private function finishedPms(): Collection
    {
        $pms = PMSchedule::query()
            ->whereIn('status', PMSchedule::DONE_STATUSES)
            ->select('pm_schedules.*')
            ->selectRaw(SparepartPlanningService::COMPLETION_DATE_SQL.' as completed_on')
            ->with([
                'machine:id,group_id,small_pm_row_id,pm_cycle_value,pm_cycle_unit',
                'workSessions:id,pm_schedule_id,actual_date,duration',
                'problems.machineProblem:id,problem',
                'problems.machineProblemFinding:id,finding',
            ])
            ->get()
            ->filter(fn (PMSchedule $pm) => $pm->completed_on !== null)
            ->values();

        foreach ($pms as $pm) {
            $dates = $pm->workSessions->pluck('actual_date')->filter()->map(fn ($d) => substr((string) $d, 0, 10));
            $pm->setAttribute('start_day', $dates->min() ?? substr((string) ($pm->actual_date ?: $pm->completed_on), 0, 10));
            $pm->setAttribute('end_day', substr((string) $pm->completed_on, 0, 10));
        }

        return $pms;
    }

    /** @return array<string, mixed> every source, read once for all PMs */
    private function load(Collection $pms): array
    {
        $machineIds = $pms->pluck('machine_id')->filter()->unique()->values()->all();
        $numbers = $pms->pluck('machine_number')->unique()->values()->all();
        $numberToId = $pms->pluck('machine_id', 'machine_number')->filter()->all();
        $groupIds = $pms->map(fn ($pm) => $pm->machine?->group_id)->filter()->unique()->values()->all();
        $rowIds = $pms->map(fn ($pm) => $pm->machine?->small_pm_row_id)->filter()->unique()->values()->all();
        $pmIds = $pms->pluck('id')->all();
        $grammar = DB::getQueryGrammar();
        $yes = fn (string $column) => 'SUM(CASE WHEN '.$grammar->wrap($column)." = 'YES' THEN 1 ELSE 0 END)";

        $byMachine = function (iterable $items, callable $machineOf) use ($numberToId) {
            $grouped = [];
            foreach ($items as $item) {
                $id = $machineOf($item) ?? ($numberToId[$item->machine_number ?? ''] ?? null);
                if ($id !== null) {
                    $grouped[$id][] = $item;
                }
            }

            return $grouped;
        };

        return [
            'groups' => Group::query()->whereIn('id', $groupIds)->pluck('name', 'id')->all(),
            'measurements' => PMMeasurement::query()->whereIn('pm_schedule_id', $pmIds)->get(['pm_schedule_id', 'measurement_item', 'measurement_value'])->groupBy('pm_schedule_id'),
            'spareparts' => PMSparepart::query()->whereIn('pm_schedule_id', $pmIds)->with('sparepart:id,description')->get(['pm_schedule_id', 'sparepart_id', 'qty'])->groupBy('pm_schedule_id'),
            'checklist' => PMChecklist::query()->whereIn('pm_schedule_id', $pmIds)
                ->selectRaw('pm_schedule_id, COUNT(*) as items, '.$yes('check').' as checks, '.$yes('clean').' as cleans, '.$yes('lubrication').' as lubes, '.$yes('replace').' as replaces, '
                    .'SUM(CASE WHEN remarks IS NOT NULL AND remarks <> \'\' THEN 1 ELSE 0 END) as remarked')
                ->groupBy('pm_schedule_id')->get()->keyBy('pm_schedule_id'),
            'audits' => $byMachine(OilAudit::query()->whereIn('machine_id', $machineIds)->orderBy('audited_at')->get(['machine_id', 'audited_at', 'condition']), fn ($a) => $a->machine_id),
            'followups' => $byMachine(
                OilAuditFollowUp::query()->whereHas('oilAudit', fn ($q) => $q->whereIn('machine_id', $machineIds))
                    ->with(['oilAudit:id,machine_id', 'problems.findings'])->orderBy('actioned_at')->get(),
                fn ($f) => $f->oilAudit->machine_id
            ),
            'predictive' => $byMachine(
                PredictiveData::query()->where(fn ($q) => $q->whereIn('machine_id', $machineIds)->orWhereIn('machine_number', $numbers))->get(['machine_id', 'machine_number', 'category', 'grade', 'date_measure']),
                fn ($r) => $r->machine_id
            ),
            'work_orders' => $byMachine(
                PredictiveWorkOrder::query()->where(fn ($q) => $q->whereIn('machine_id', $machineIds)->orWhereIn('machine_number', $numbers))
                    ->with('actions.problems.findings')->get(),
                fn ($w) => $w->machine_id
            ),
            'greasings' => Greasing::query()->whereIn('group_id', $groupIds)->get(['group_id', 'action_date', 'status'])->groupBy('group_id'),
            'greasing_findings' => GreasingFinding::query()->whereIn('machine_id', $machineIds)->get(['machine_id', 'created_at'])->groupBy('machine_id'),
            'small_pm' => SmallPmSchedule::query()->whereIn('small_pm_row_id', $rowIds)->get(['small_pm_row_id', 'task_type', 'action_date', 'status'])->groupBy('small_pm_row_id'),
            'small_pm_findings' => SmallPmFinding::query()->whereIn('machine_id', $machineIds)->get(['machine_id', 'created_at'])->groupBy('machine_id'),
            'gearbox' => $byMachine(
                GearboxRecord::query()->where(fn ($q) => $q->whereIn('machine_id', $machineIds)->orWhereIn('machine_number', $numbers))->orderBy('action_date')->get(['machine_id', 'machine_number', 'action_date', 'problem']),
                fn ($r) => $r->machine_id
            ),
            'previous_pm' => $this->previousCompletions($pms),
        ];
    }

    /** @return array<int, list<string>> machine id => completion days, ascending */
    private function previousCompletions(Collection $pms): array
    {
        $days = [];
        foreach ($pms->sortBy('end_day') as $pm) {
            $days[(int) $pm->machine_id][] = $pm->end_day;
        }

        return $days;
    }

    /** @param  array<string, mixed>  $s */
    private function row(PMSchedule $pm, array $s): array
    {
        $row = array_fill_keys(array_column(self::columns(), 'key'), null);
        $start = $pm->start_day;
        $machineId = (int) $pm->machine_id;

        $sessions = $pm->workSessions;
        $minutes = $sessions->whereNotNull('duration')->sum('duration');
        $previous = collect($s['previous_pm'][$machineId] ?? [])->filter(fn ($day) => $day < $start)->max();

        $row = array_merge($row, [
            'machine_number' => $pm->machine_number,
            'machine_type' => $pm->machine_type,
            'area' => $pm->area,
            'group' => $s['groups'][$pm->machine?->group_id] ?? null,
            'pm_cycle_weeks' => $this->cycleWeeks($pm->machine),
            'plan_date' => $pm->plan_date ? substr((string) $pm->plan_date, 0, 10) : null,
            'start_date' => $start,
            'end_date' => $pm->end_day,
            'work_days' => $sessions->pluck('actual_date')->filter()->unique()->count() ?: 1,
            'duration_min' => $minutes ?: ($pm->duration ?: null),
            'oil_change' => $pm->oil_change,
            'greasing' => $pm->greasing,
            'gearbox_problem' => $pm->gearbox_problem,
            'no_problem' => $pm->no_problem ? 'YES' : 'NO',
            'no_sparepart' => $pm->no_sparepart ? 'YES' : 'NO',
        ]);

        $parts = $s['spareparts'][$pm->id] ?? collect();
        $row['spareparts_count'] = $parts->count();
        $row['spareparts_qty'] = (int) $parts->sum('qty');
        $row['spareparts'] = $parts->map(fn ($p) => trim(($p->sparepart->description ?? 'Unknown').' x'.$p->qty))->implode('; ') ?: null;

        $row = array_merge($row, $this->measurementCells($s['measurements'][$pm->id] ?? collect()));

        if ($check = $s['checklist'][$pm->id] ?? null) {
            $row = array_merge($row, [
                'items_total' => (int) $check->items, 'check_yes' => (int) $check->checks, 'clean_yes' => (int) $check->cleans,
                'lubrication_yes' => (int) $check->lubes, 'replace_yes' => (int) $check->replaces, 'items_with_remarks' => (int) $check->remarked,
            ]);
        }

        $row = array_merge(
            $row,
            $this->oilCells($s['audits'][$machineId] ?? [], $s['followups'][$machineId] ?? [], $start, $previous),
            $this->predictiveCells($s['predictive'][$machineId] ?? [], $start),
            $this->workOrderCells($s['work_orders'][$machineId] ?? [], $start),
            $this->otherCells($pm, $s, $start),
        );

        $found = $pm->problems->map(fn ($p) => trim(($p->machineProblem->problem ?? '').': '.($p->machineProblemFinding->finding ?? '-')));
        $row['pm_result'] = $found->implode('; ') ?: null;
        $row['problem_count'] = $pm->problems->count();

        return $row;
    }

    private function cycleWeeks($machine): ?float
    {
        if (! $machine || ! $machine->pm_cycle_value) {
            return null;
        }

        return match ($machine->pm_cycle_unit) {
            'WEEK' => (float) $machine->pm_cycle_value,
            'DAY' => round($machine->pm_cycle_value / 7, 1),
            'MONTH' => round($machine->pm_cycle_value * 52 / 12, 1),
            default => null,
        };
    }

    /** @return array<string, float|string|null> */
    private function measurementCells(Collection $measurements): array
    {
        $cells = [];

        foreach ($measurements as $m) {
            $item = PredictorEngine::normalize($m->measurement_item);
            $raw = trim((string) $m->measurement_value);

            if ($raw === '') {
                continue;
            }

            if (isset(self::BELT_ITEMS[$item])) {
                $cells[self::BELT_ITEMS[$item]] = self::number($raw) ?? $raw;
            } elseif (isset(self::CLEARANCE_ITEMS[$item])) {
                [$key, $firstName, $secondName] = self::CLEARANCE_ITEMS[$item];
                $pair = preg_split('/\s*\/\s*/', $raw);
                $first = count($pair) === 2 ? self::number($pair[0]) : null;
                $second = count($pair) === 2 ? self::number($pair[1]) : null;

                if ($first !== null && $second !== null) {
                    $cells["{$key}_{$firstName}"] = $first;
                    $cells["{$key}_{$secondName}"] = $second;
                } else {
                    $cells["{$key}_{$firstName}"] = $raw;
                }
            }
        }

        return $cells;
    }

    /** Decimal comma or point, stray spaces ignored; anything else ("030", "5-6") is left to the caller as typed. */
    private static function number(string $text): ?float
    {
        $text = str_replace(',', '.', preg_replace('/\s+/', '', $text));

        return preg_match('/^\d+(\.\d+)?$/', $text) && ! preg_match('/^0\d/', $text) ? (float) $text : null;
    }

    /** @return array<string, mixed> */
    private function oilCells(array $audits, array $followUps, string $start, ?string $previous): array
    {
        $before = array_values(array_filter($audits, fn ($a) => substr((string) $a->audited_at, 0, 10) < $start));

        if ($before === []) {
            return [];
        }

        $age = fn ($a) => (int) round((strtotime($start) - strtotime(substr((string) $a->audited_at, 0, 10))) / 86400);
        $short = array_filter($before, fn ($a) => $age($a) <= self::OIL_WINDOW_SHORT);
        $long = array_filter($before, fn ($a) => $age($a) <= self::OIL_WINDOW_LONG);
        $last = end($before);
        $worst = null;
        foreach (self::CONDITION_SEVERITY as $condition) {
            if (array_filter($long, fn ($a) => $a->condition === $condition)) {
                $worst = $condition;

                break;
            }
        }

        $since = array_filter($followUps, function ($f) use ($start, $previous) {
            $day = substr((string) $f->actioned_at, 0, 10);

            return $day < $start && ($previous === null || $day > $previous);
        });
        $findings = [];
        foreach ($since as $f) {
            foreach ($f->problems as $problem) {
                foreach ($problem->findings as $where) {
                    $findings[] = $problem->problem.': '.$where->finding;
                }
            }
        }

        return [
            'oil_audits_30d' => count($short),
            'oil_audits_60d' => count($long),
            'oil_last_audit_date' => substr((string) $last->audited_at, 0, 10),
            'oil_last_condition' => OilAudit::CONDITION_LABELS[$last->condition] ?? $last->condition,
            'oil_worst_condition_60d' => $worst ? (OilAudit::CONDITION_LABELS[$worst] ?? $worst) : null,
            'oil_abnormal_60d' => count(array_filter($long, fn ($a) => $a->condition !== 'OKE')),
            'oil_followups_since_prev_pm' => count($since),
            'oil_followup_findings' => $findings ? implode('; ', array_unique($findings)) : null,
        ];
    }

    /** @return array<string, mixed> */
    private function predictiveCells(array $records, string $start): array
    {
        $cells = [];

        foreach (['vibration' => PredictiveWorkOrder::CATEGORY_VIBRATION, 'air' => PredictiveWorkOrder::CATEGORY_AIR_LEAKED] as $prefix => $category) {
            $earlier = array_values(array_filter($records, fn ($r) => $r->category === $category && substr((string) $r->date_measure, 0, 10) < $start));
            usort($earlier, fn ($a, $b) => strcmp((string) $a->date_measure, (string) $b->date_measure));

            if ($earlier === []) {
                continue;
            }

            $recent = array_filter($earlier, fn ($r) => (strtotime($start) - strtotime(substr((string) $r->date_measure, 0, 10))) / 86400 <= self::PREDICTIVE_WINDOW);
            $last = end($earlier);
            $cells[$prefix.'_records_90d'] = count($recent);
            $cells[$prefix.'_last_grade'] = $last->grade;
            $cells[$prefix.'_fault_count_90d'] = count(array_filter($recent, fn ($r) => $r->isFault()));
            $cells[$prefix.'_last_measure_date'] = substr((string) $last->date_measure, 0, 10);
        }

        return $cells;
    }

    /** @return array<string, mixed> */
    private function workOrderCells(array $orders, string $start): array
    {
        $earlier = array_values(array_filter($orders, fn ($w) => substr((string) $w->wo_date, 0, 10) < $start));

        if ($earlier === []) {
            return [];
        }

        $open = array_filter($earlier, fn ($w) => $w->closed_at === null || substr((string) $w->closed_at, 0, 10) >= $start);
        $problems = [];
        foreach ($earlier as $order) {
            foreach ($order->actions as $action) {
                if (substr((string) $action->actioned_at, 0, 10) >= $start) {
                    continue;
                }
                foreach ($action->problems as $problem) {
                    $where = $problem->findings->pluck('finding')->implode(', ');
                    $problems[] = $problem->problem.($where !== '' ? ': '.$where : '');
                }
            }
        }

        return [
            'wo_open_at_start' => count($open),
            'wo_total_before' => count($earlier),
            'wo_action_problems' => $problems ? implode('; ', array_unique($problems)) : null,
        ];
    }

    /** @return array<string, mixed> */
    private function otherCells(PMSchedule $pm, array $s, string $start): array
    {
        $cells = [];
        $machine = $pm->machine;
        $before = fn ($date) => $date !== null && substr((string) $date, 0, 10) < $start;

        if ($machine?->group_id && isset($s['greasings'][$machine->group_id])) {
            $done = $s['greasings'][$machine->group_id]->filter(fn ($g) => in_array($g->status, Greasing::DONE_STATUSES, true) && $before($g->action_date));
            $cells['greasing_last_date'] = $done->isEmpty() ? null : substr((string) $done->max('action_date'), 0, 10);
            $cells['greasing_findings_before'] = ($s['greasing_findings'][$pm->machine_id] ?? collect())->filter(fn ($f) => $before($f->created_at))->count();
        }

        if ($machine?->small_pm_row_id && isset($s['small_pm'][$machine->small_pm_row_id])) {
            $done = $s['small_pm'][$machine->small_pm_row_id]->filter(fn ($t) => in_array($t->status, SmallPmSchedule::DONE_STATUSES, true) && $before($t->action_date));
            $last = fn (string $task) => ($d = $done->where('task_type', $task)->max('action_date')) ? substr((string) $d, 0, 10) : null;
            $cells['small_pm_cleaning_last_date'] = $last(SmallPmRow::TASK_CLEANING_MOTOR);
            $cells['small_pm_filter_last_date'] = $last(SmallPmRow::TASK_FILTER_PANEL);
            $cells['small_pm_filter_findings_before'] = ($s['small_pm_findings'][$pm->machine_id] ?? collect())->filter(fn ($f) => $before($f->created_at))->count();
        }

        $gearbox = array_values(array_filter($s['gearbox'][(int) $pm->machine_id] ?? [], fn ($r) => $before($r->action_date)));
        if ($gearbox !== []) {
            $cells['gearbox_records_before'] = count($gearbox);
            $cells['gearbox_last_problem'] = str_replace("\n", '; ', trim((string) end($gearbox)->problem));
        }

        return $cells;
    }

    private function matches(array $row, array $filters): bool
    {
        return (($filters['area'] ?? '') === '' || $row['area'] === $filters['area'])
            && (($filters['machine_type'] ?? '') === '' || $row['machine_type'] === $filters['machine_type'])
            && (($filters['machine'] ?? '') === '' || str_contains(mb_strtolower($row['machine_number']), mb_strtolower($filters['machine'])))
            && (($filters['from'] ?? '') === '' || $row['start_date'] >= $filters['from'])
            && (($filters['to'] ?? '') === '' || $row['start_date'] <= $filters['to']);
    }
}
