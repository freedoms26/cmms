@extends('layouts.app')

@php
    $hideSidebar = true;
    $hideTopbar = true;
    $fullWidth = true;
    $contentMaxWidth = 'max-w-[110rem]';

    $date = fn ($v) => $v ? \Illuminate\Support\Carbon::parse($v)->format('d-m-Y') : null;
    $timing = [
        'master' => ['neutral', 'Machine master'],
        'during' => ['warning', 'Recorded during this PM'],
        'before' => ['success', 'Known before this PM'],
        'result' => ['primary', 'Result'],
    ];
    $visibleGroups = collect($columns)->groupBy('group');
    $downloadQuery = array_filter($filters, fn ($v) => $v !== '');
@endphp

@section('content')
<div class="space-y-6">

    <div class="card p-5 sm:p-6">
        <a href="{{ route('maintenance-intelligence.index') }}" class="btn btn-ghost -ml-2 mb-3 min-h-11">Maintenance Intelligence Center</a>

        <x-ui.page-header title="AI Machine Problem Predictor" class="!mb-0"
            description="The data a model would learn from: one row per finished PM, with what the system recorded about that machine and, in the last column, what the PM found.">
            <x-slot:actions>
                <x-ui.button variant="outline" href="{{ route('maintenance-intelligence.problem-predictor.dataset.download', $downloadQuery) }}">Download CSV</x-ui.button>
            </x-slot:actions>
        </x-ui.page-header>

        @include('maintenance-intelligence._predictor-tabs', ['tab' => 'dataset'])
    </div>

    <section class="card p-5 sm:p-6" aria-labelledby="summary-title">
        <h2 id="summary-title" class="text-lg font-semibold text-text">Dataset at a glance</h2>
        <p class="mt-1 text-sm text-text-muted">
            <span class="font-semibold text-text tabular-nums">{{ $total }}</span> finished PMs,
            <span class="font-semibold text-text tabular-nums">{{ $allColumnCount }}</span> columns,
            @if ($range)
                PMs started {{ $date($range[0]) }} to {{ $date($range[1]) }},
            @endif
            <span class="font-semibold text-text tabular-nums">{{ $types }}</span> machine types.
            A blank cell means the machine has no earlier record in that module. A 0 means it has records, but none in the window.
            Names of people, order numbers and free-text remarks are not part of the dataset.
            @if ($emptyGroups !== [])
                <span class="font-semibold text-warning-text">No records yet: {{ implode(', ', $emptyGroups) }}.</span>
            @endif
        </p>

        <form method="GET" class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-6">
            <x-ui.field label="Area" for="area">
                <select id="area" name="area" class="select">
                    <option value="">All areas</option>
                    @foreach ($areas as $area)<option @selected($filters['area'] === $area)>{{ $area }}</option>@endforeach
                </select>
            </x-ui.field>
            <x-ui.field label="Machine type" for="machine_type">
                <select id="machine_type" name="machine_type" class="select">
                    <option value="">All types</option>
                    @foreach ($machineTypes as $type)<option @selected($filters['machine_type'] === $type)>{{ $type }}</option>@endforeach
                </select>
            </x-ui.field>
            <x-ui.field label="Machine number" for="machine">
                <input id="machine" name="machine" value="{{ $filters['machine'] }}" class="input">
            </x-ui.field>
            <x-ui.field label="PM started from" for="from" error="from">
                <input id="from" type="date" name="from" value="{{ $filters['from'] }}" class="input">
            </x-ui.field>
            <x-ui.field label="PM started until" for="to" error="to">
                <input id="to" type="date" name="to" value="{{ $filters['to'] }}" class="input">
            </x-ui.field>
            <div class="flex items-end gap-2">
                <x-ui.button type="submit" class="flex-1">Filter</x-ui.button>
                <x-ui.button variant="outline" href="{{ route('maintenance-intelligence.problem-predictor.dataset') }}">Reset</x-ui.button>
            </div>

            <details class="sm:col-span-2 lg:col-span-6" @if ($hide !== []) open @endif>
                <summary class="inline-flex min-h-11 items-center text-sm font-semibold text-primary">Column groups: how complete, and which to show</summary>

                <dl class="mt-3 grid gap-x-8 gap-y-4 sm:grid-cols-2 xl:grid-cols-3">
                    @foreach ($groups as $key => $group)
                        @php
                            $c = $completeness[$key];
                            $percent = $c['total'] > 0 ? (int) round($c['rows_with_data'] / $c['total'] * 100) : 0;
                            [$tone, $timingLabel] = $timing[$group['timing']];
                        @endphp
                        <div class="min-w-0">
                            <dt class="flex flex-wrap items-center gap-2 text-sm font-semibold text-text">
                                {{ $group['label'] }}
                                <x-ui.badge :tone="$tone">{{ $timingLabel }}</x-ui.badge>
                            </dt>
                            <dd class="mt-1.5">
                                <div class="flex items-baseline justify-between gap-3 text-sm">
                                    <span class="text-text-muted">{{ $c['rows_with_data'] }} of {{ $c['total'] }} rows have data</span>
                                    <span class="font-signage text-base font-semibold tabular-nums text-text">{{ $percent }}%</span>
                                </div>
                                <div class="mt-1 h-2 overflow-hidden rounded-full bg-surface-muted" role="progressbar"
                                     aria-label="{{ $group['label'] }}: rows with data" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $percent }}">
                                    <div class="h-full rounded-full bg-primary" style="width: {{ $percent }}%"></div>
                                </div>
                                <p class="mt-1 text-xs text-text-muted">{{ $group['note'] }}</p>
                                @unless (in_array($key, \App\Services\ProblemPredictor\DatasetTable::ALWAYS_SHOWN, true))
                                    <label class="mt-1 inline-flex min-h-11 items-center gap-2 text-sm text-text">
                                        <input type="checkbox" class="checkbox" name="show[]" value="{{ $key }}" @checked(! in_array($key, $hide, true))>
                                        Show in the table
                                    </label>
                                @endunless
                            </dd>
                        </div>
                    @endforeach
                </dl>
                <p class="form-hint mt-2">Hiding a group only narrows the table. The CSV always has every column. Press Filter to apply.</p>
            </details>
            <input type="hidden" name="groups_set" value="1">
        </form>
    </section>

    <section aria-labelledby="table-title">
        <h2 id="table-title" class="text-lg font-semibold text-text">Rows</h2>

        @if ($rows->isEmpty())
            <x-ui.empty-state class="mt-3"
                title="{{ $total === 0 && array_filter($filters) === [] ? 'No finished PM yet' : 'No row matches these filters' }}"
                description="{{ $total === 0 && array_filter($filters) === [] ? 'A row appears here once a PM is finished from the PM Schedule menu.' : 'Change the filters or reset them.' }}">
                @if (array_filter($filters) !== [])
                    <x-ui.button variant="outline" href="{{ route('maintenance-intelligence.problem-predictor.dataset') }}">Reset filters</x-ui.button>
                @endif
            </x-ui.empty-state>
        @else
            <div class="relative mt-3 max-h-[75vh] overflow-auto rounded-card border border-border bg-surface">
                <table class="data-table min-w-full">
                    <thead>
                        <tr>
                            @foreach ($visibleGroups as $key => $cols)
                                @if ($key === 'machine')
                                    <th scope="col" rowspan="2" title="machine_number" class="sticky left-0 top-0 z-30 whitespace-nowrap">Machine number</th>
                                    @if ($cols->count() > 1)
                                        <th scope="colgroup" colspan="{{ $cols->count() - 1 }}" class="sticky top-0 z-20 h-11 whitespace-nowrap">
                                            {{ $groups[$key]['label'] }}
                                            <span class="ml-1 font-normal text-text-muted">{{ $timing[$groups[$key]['timing']][1] }}</span>
                                        </th>
                                    @endif
                                @else
                                    <th scope="colgroup" colspan="{{ $cols->count() }}" class="sticky top-0 z-20 h-11 whitespace-nowrap border-l border-border-strong">
                                        {{ $groups[$key]['label'] }}
                                        <span class="ml-1 font-normal text-text-muted">{{ $timing[$groups[$key]['timing']][1] }}</span>
                                    </th>
                                @endif
                            @endforeach
                        </tr>
                        <tr>
                            @foreach ($columns as $i => $column)
                                @continue($i === 0)
                                <th scope="col" title="{{ $column['key'] }}"
                                    @class([
                                        'sticky top-11 z-20 whitespace-nowrap',
                                        'text-right' => $column['type'] === 'number',
                                        'border-l border-border-strong' => $columns[$i - 1]['group'] !== $column['group'],
                                    ])>{{ $column['label'] }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody data-infinite-list="rows">
                        @foreach ($rows as $row)
                            <tr>
                                @foreach ($columns as $i => $column)
                                    @php
                                        $text = \App\Services\ProblemPredictor\DatasetTable::display($row, $column['key']);
                                        $unreadable = $column['type'] === 'number' && is_string($row[$column['key']] ?? null);
                                        $long = in_array($column['key'], ['spareparts', 'oil_followup_findings', 'wo_action_problems', 'gearbox_last_problem', 'pm_result'], true);
                                    @endphp
                                    <td @class([
                                            'sticky left-0 z-10 bg-surface font-medium' => $i === 0,
                                            'text-right tabular-nums' => $column['type'] === 'number',
                                            'whitespace-nowrap' => ! $long,
                                            'max-w-xs truncate' => $long,
                                            'border-l border-border' => $i > 0 && $columns[$i - 1]['group'] !== $column['group'],
                                        ])
                                        @if ($unreadable) title="Typed as {{ $text }}; not readable as a number"
                                        @elseif ($long && $text !== '') title="{{ $text }}" @endif>
                                        @if ($unreadable)<span class="italic text-warning-text">{{ $text }}</span>@else{{ $text }}@endif
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <x-infinite-scroll :paginator="$rows" key="rows" class="mt-4" />
        @endif
    </section>
</div>

@endsection
