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

        {{-- Tab links keep the active filters, so switching tabs shows the same period. --}}
        <nav class="-mt-1 flex overflow-x-auto border-b border-border" aria-label="Gearbox Report Data views">
            @foreach (['data' => 'Data', 'analysis' => 'Analysis'] as $key => $text)
                @php($active = $tab === $key)
                <a href="{{ route('reports.gearbox', array_merge(request()->except(['tab', 'page']), $key === 'data' ? [] : ['tab' => $key])) }}" @if ($active) aria-current="page" @endif
                    @class([
                        '-mb-px inline-flex min-h-11 flex-1 items-center justify-center border-b-2 px-4 py-1.5 text-center text-sm font-semibold transition-colors sm:flex-none sm:whitespace-nowrap',
                        'border-primary text-primary-hover' => $active,
                        'border-transparent text-text-muted hover:border-border-strong hover:text-text' => ! $active,
                    ])>{{ $text }}</a>
            @endforeach
        </nav>

        @if (session('success'))
            <x-ui.alert tone="success">{{ session('success') }}</x-ui.alert>
        @endif

        {{-- The multi-select sits last so its open list never covers a control. --}}
        <form method="GET" class="card flex flex-col gap-3 p-4 sm:flex-row sm:flex-wrap sm:items-end">
            @if ($tab === 'analysis')
                <input type="hidden" name="tab" value="analysis">
            @endif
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
                <x-ui.button variant="ghost" href="{{ route('reports.gearbox', $tab === 'analysis' ? ['tab' => 'analysis'] : []) }}" class="lg:min-h-9">Reset</x-ui.button>
            </div>
        </form>

        @if ($tab === 'analysis')
            @include('reports.gearbox._analysis')
        @else
            @include('reports.gearbox._data')
        @endif
    </div>
@endsection
