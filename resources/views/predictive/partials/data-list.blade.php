@php($hasFilters = collect(['search', 'type', 'grade', 'year', 'wo', 'area'])->contains(fn ($key) => filled(request($key))))
<form method="GET" action="{{ route('predictive.index') }}" class="card flex flex-col gap-3 p-4 sm:flex-row sm:flex-wrap sm:items-end">
    <input type="hidden" name="tab" value="data">
    <div class="grid gap-1.5 sm:w-72">
        <label for="pd-search" class="text-xs font-medium text-text-muted">Search</label>
        <input id="pd-search" name="search" value="{{ request('search') }}" placeholder="Machine, fault, order, or PIC" class="input lg:min-h-9">
    </div>
    <div class="grid gap-1.5 sm:w-40">
        <label for="pd-type" class="text-xs font-medium text-text-muted">Predictive Type</label>
        <select id="pd-type" name="type" class="select lg:min-h-9">
            <option value="">All types</option>
            @foreach (\App\Models\PredictiveWorkOrder::CATEGORIES as $value => $label)
                <option value="{{ $value }}" @selected(request('type') === $value)>{{ $label }}</option>
            @endforeach
        </select>
    </div>
    <div class="grid gap-1.5 sm:w-36">
        <label for="pd-grade" class="text-xs font-medium text-text-muted">Grade</label>
        <select id="pd-grade" name="grade" class="select lg:min-h-9">
            <option value="">All grades</option>
            @foreach ($grades as $grade)
                <option value="{{ $grade }}" @selected(request('grade') === $grade)>{{ $grade }}</option>
            @endforeach
        </select>
    </div>
    <div class="grid gap-1.5 sm:w-32">
        <label for="pd-year" class="text-xs font-medium text-text-muted">Year</label>
        <select id="pd-year" name="year" class="select lg:min-h-9">
            <option value="">All years</option>
            @foreach ($years as $year)
                <option value="{{ $year }}" @selected(request('year') === (string) $year)>{{ $year }}</option>
            @endforeach
        </select>
    </div>
    <div class="grid gap-1.5 sm:w-40">
        <label for="pd-wo" class="text-xs font-medium text-text-muted">WO</label>
        <select id="pd-wo" name="wo" class="select lg:min-h-9">
            <option value="">All rows</option>
            <option value="created" @selected(request('wo') === 'created')>WO created</option>
            <option value="none" @selected(request('wo') === 'none')>No WO yet</option>
            <option value="deleted" @selected(request('wo') === 'deleted')>WO deleted</option>
        </select>
    </div>
    @if ($areaOptions->isNotEmpty())
        <div class="grid gap-1.5 sm:w-36">
            <label for="pd-area" class="text-xs font-medium text-text-muted">Area</label>
            <select id="pd-area" name="area" class="select lg:min-h-9">
                <option value="">All areas</option>
                @foreach ($areaOptions as $a)
                    <option value="{{ $a }}" @selected(request('area') === $a)>{{ $a }}</option>
                @endforeach
            </select>
        </div>
    @endif
    <div class="flex gap-2 sm:ml-auto">
        <x-ui.button type="submit" class="flex-1 sm:flex-none lg:min-h-9">Filter</x-ui.button>
        <x-ui.button variant="ghost" href="{{ route('predictive.index', ['tab' => 'data']) }}" class="lg:min-h-9">Reset</x-ui.button>
    </div>
</form>

<p class="text-sm text-text-muted">A row with Grade Fault and an Order Number creates a WO in the tab that matches its Predictive Type. Later changes here do not change that WO.</p>

@if ($rows->isEmpty())
    @if ($hasFilters)
        <x-ui.empty-state title="No data matches these filters." description="Loosen the filters, or reset them to see every row.">
            <x-ui.button variant="outline" href="{{ route('predictive.index', ['tab' => 'data']) }}">Reset filters</x-ui.button>
        </x-ui.empty-state>
    @else
        <x-ui.empty-state title="No predictive data yet."
            :description="$canManage ? 'Use Import Data or Add Data to add measurement results.' : 'Measurement results for your area show up here.'" />
    @endif
@else
    {{-- Keep the table first: infinite scroll matches lists by key and position. --}}
    <div class="card hidden overflow-hidden md:block">
        <div class="relative overflow-x-auto" tabindex="0" role="region" aria-label="Data Predictive table, scrolls sideways">
            <table class="data-table min-w-full">
                <thead>
                    <tr>
                        @foreach (\App\Models\PredictiveData::COLUMNS as $label)
                            <th scope="col" class="whitespace-nowrap">{{ $label }}</th>
                        @endforeach
                        <th scope="col" class="whitespace-nowrap">WO</th>
                        @if ($canManage)
                            <th scope="col" class="sticky right-0 bg-surface-sunken"><span class="sr-only">Action</span></th>
                        @endif
                    </tr>
                </thead>
                <tbody data-infinite-list="predictive-data">
                    @foreach ($rows as $row)
                        @include('predictive.partials.data-row', ['row' => $row])
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    <div class="space-y-3 md:hidden" data-infinite-list="predictive-data">
        @foreach ($rows as $row)
            @include('predictive.partials.data-card', ['row' => $row])
        @endforeach
    </div>

    <x-infinite-scroll :paginator="$rows" key="predictive-data" />
@endif
