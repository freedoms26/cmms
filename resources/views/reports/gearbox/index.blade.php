@extends('layouts.app')

@section('title', 'Gearbox Report Data')

@section('content')
    @php
        $fullWidth = true;
        $label = 'text-xs font-medium text-text-muted';
        $pic = fn ($p) => $p ? \Illuminate\Support\Str::title(strtolower($p)) : '-';
    @endphp

    <div class="space-y-5">
        <x-ui.page-header title="Gearbox Report Data" description="WWD gearbox problems from Fill PM (mainshaft and innershaft), Oil Audit follow-ups (loose bearing on a shaft) and records added by hand.">
            @if ($canCreate)
                <x-slot:actions>
                    <x-ui.button href="{{ route('gearbox-records.create') }}">Add Record</x-ui.button>
                </x-slot:actions>
            @endif
        </x-ui.page-header>

        @if (session('success'))
            <x-ui.alert tone="success">{{ session('success') }}</x-ui.alert>
        @endif

        {{-- The multi-select sits last so its open list never covers a control. --}}
        <form method="GET" class="card flex flex-col gap-3 p-4 sm:flex-row sm:flex-wrap sm:items-end">
            <div class="grid gap-1.5 sm:w-72">
                <label for="gbr-search" class="{{ $label }}">Search</label>
                <input id="gbr-search" type="text" name="search" value="{{ $search }}" placeholder="Machine / Order / PIC / Problem" class="input lg:min-h-9">
            </div>
            <div class="grid gap-1.5 sm:w-32">
                <label for="gbr-year" class="{{ $label }}">Year</label>
                <select id="gbr-year" name="year" class="select lg:min-h-9">
                    <option value="">All Years</option>
                    @foreach ($years as $y)
                        <option value="{{ $y }}" @selected($selectedYear === $y)>{{ $y }}</option>
                    @endforeach
                </select>
            </div>
            <div class="grid gap-1.5 sm:w-48">
                <label for="gbr-type" class="{{ $label }}">Machine Type</label>
                <select id="gbr-type" name="machine_type" class="select lg:min-h-9">
                    <option value="">All Machine Types</option>
                    @foreach ($machineTypes as $type)
                        <option value="{{ $type }}" @selected($selectedMachineType === $type)>{{ $type }}</option>
                    @endforeach
                </select>
            </div>
            <div class="grid gap-1.5">
                <span class="{{ $label }}">Month</span>
                <x-checkbox-dropdown name="month" label="Month" all-label="All Months"
                    :options="collect(range(1, 12))->mapWithKeys(fn ($m) => [$m => \Carbon\Carbon::create(null, $m, 1)->format('F')])->all()"
                    :selected="$selectedMonths" />
            </div>
            <div class="flex gap-2 sm:ml-auto">
                <x-ui.button type="submit" class="flex-1 sm:flex-none lg:min-h-9">Filter</x-ui.button>
                <x-ui.button variant="ghost" href="{{ route('reports.gearbox') }}" class="lg:min-h-9">Reset</x-ui.button>
            </div>
        </form>

        @if ($records->isEmpty())
            @if ($hasFilters)
                <x-ui.empty-state title="No records match these filters" description="Change the filters, or reset them to see every record." />
            @else
                <x-ui.empty-state title="No gearbox records yet"
                    description="A row appears when Fill PM records a mainshaft or innershaft problem on a WWD machine, when an Oil Audit follow-up records Bearing Oblak on one of those shafts, or when someone adds a record by hand." />
            @endif
        @else
            <p class="text-sm text-text-muted">{{ $records->total() }} {{ \Illuminate\Support\Str::plural('record', $records->total()) }}</p>

            {{-- The infinite-scroll footer must stay inside this scroll box, or pages keep loading. --}}
            <div class="max-h-[70dvh] overflow-auto min-[90rem]:max-h-[32rem] min-[90rem]:rounded-card min-[90rem]:border min-[90rem]:border-border min-[90rem]:bg-surface"
                role="region" aria-label="Gearbox records" tabindex="0">
                {{-- Table from 1440px only: nine columns do not fit beside the sidebar below that. --}}
                <table class="data-table hidden min-w-full min-[90rem]:table [&_td]:!px-3 [&_th]:!px-3">
                    <thead class="[&_th]:sticky [&_th]:top-0 [&_th]:z-10 [&_th]:shadow-[0_1px_0_var(--color-border)]">
                        <tr>
                            <th scope="col">Order Number</th>
                            <th scope="col">Machine Number</th>
                            <th scope="col">Action Date</th>
                            <th scope="col">Month / Year</th>
                            <th scope="col">PIC</th>
                            <th scope="col">Problem</th>
                            <th scope="col">Machine Type</th>
                            <th scope="col">Remarks</th>
                            <th scope="col">Breakdown Type</th>
                        </tr>
                    </thead>
                    <tbody data-infinite-list="gearbox">
                        @foreach ($records as $row)
                            <tr>
                                <td class="whitespace-nowrap">{{ $row->order_number ?: '-' }}</td>
                                <td class="whitespace-nowrap font-semibold text-text">{{ $row->machine_number }}</td>
                                <td class="whitespace-nowrap">{{ $row->action_date->format('d-m-Y') }}</td>
                                <td class="whitespace-nowrap">{{ $row->action_date->format('F Y') }}</td>
                                <td>{{ $pic($row->pic) }}</td>
                                <td class="min-w-36"><div class="whitespace-pre-line break-words">{{ $row->problem ?: '-' }}</div></td>
                                <td>{{ $row->machine_type ?: '-' }}</td>
                                <td class="min-w-48">
                                    <div class="whitespace-pre-line break-words">{{ $row->remarks ?: '-' }}</div>
                                    @if ($row->can_edit_remarks)
                                        <div class="mt-2">
                                            @include('reports.gearbox._actions')
                                        </div>
                                    @endif
                                </td>
                                {{-- Edit and Delete share this cell so they stay on screen beside the sidebar. --}}
                                <td class="w-32">
                                    <x-ui.badge :tone="$row->source === 'MANUAL' ? 'neutral' : 'info'" class="!whitespace-normal">{{ $row->breakdown_type ?: '-' }}</x-ui.badge>
                                    @if ($row->can_manage)
                                        <div class="mt-2">
                                            @include('reports.gearbox._actions', ['layout' => 'flex-col'])
                                        </div>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>

                {{-- Cards below 1440px. Second list with the same key. --}}
                <div class="grid gap-3 md:grid-cols-2 min-[90rem]:hidden" data-infinite-list="gearbox">
                    @foreach ($records as $row)
                        <article class="card min-w-0 p-4">
                            <div class="flex items-start justify-between gap-3">
                                <div class="min-w-0">
                                    <h2 class="break-words text-base font-semibold text-text">{{ $row->machine_number }}</h2>
                                    <p class="text-sm text-text-muted">{{ $row->machine_type ?: '-' }}</p>
                                </div>
                                <div class="shrink-0 text-right">
                                    <p class="text-xs text-text-muted">Breakdown Type</p>
                                    <x-ui.badge :tone="$row->source === 'MANUAL' ? 'neutral' : 'info'">{{ $row->breakdown_type ?: '-' }}</x-ui.badge>
                                </div>
                            </div>
                            <dl class="mt-3 grid grid-cols-2 gap-x-4 gap-y-2 border-t border-border pt-3 text-sm">
                                <div><dt class="text-xs text-text-muted">Order Number</dt><dd class="break-words font-medium text-text">{{ $row->order_number ?: '-' }}</dd></div>
                                <div><dt class="text-xs text-text-muted">PIC</dt><dd class="break-words font-medium text-text">{{ $pic($row->pic) }}</dd></div>
                                <div><dt class="text-xs text-text-muted">Action Date</dt><dd class="font-medium text-text">{{ $row->action_date->format('d-m-Y') }}</dd></div>
                                <div><dt class="text-xs text-text-muted">Month / Year</dt><dd class="font-medium text-text">{{ $row->action_date->format('F Y') }}</dd></div>
                                <div class="col-span-2"><dt class="text-xs text-text-muted">Problem</dt><dd class="whitespace-pre-line break-words font-medium text-text">{{ $row->problem ?: '-' }}</dd></div>
                                <div class="col-span-2"><dt class="text-xs text-text-muted">Remarks</dt><dd class="whitespace-pre-line break-words text-text">{{ $row->remarks ?: '-' }}</dd></div>
                            </dl>
                            @if ($row->can_manage || $row->can_edit_remarks)
                                <div class="mt-3 border-t border-border pt-3">
                                    @include('reports.gearbox._actions')
                                </div>
                            @endif
                        </article>
                    @endforeach
                </div>

                <x-infinite-scroll :paginator="$records" key="gearbox" class="sticky left-0" />
            </div>
        @endif
    </div>
@endsection
