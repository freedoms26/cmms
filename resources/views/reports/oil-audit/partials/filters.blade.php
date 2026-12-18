{{-- Filters: plain GET; the multi-selects sit last so their open lists never cover a control.
     The Dashboard splits by condition itself, so Search and Condition only belong to the Machines list. --}}
<form method="GET" class="card flex flex-col gap-3 p-4 sm:flex-row sm:flex-wrap sm:items-end">
    @if ($tab === 'dashboard')
        <input type="hidden" name="tab" value="dashboard">
    @else
        <div class="grid gap-1.5 sm:w-64">
            <label for="ro-search" class="{{ $label }}">Search</label>
            <input id="ro-search" type="text" name="search" value="{{ $search }}" placeholder="Machine Number / Type / Description" class="input lg:min-h-9">
        </div>
    @endif
    <div class="grid gap-1.5 sm:w-44">
        <label for="ro-type" class="{{ $label }}">Machine Type</label>
        <select id="ro-type" name="machine_type" class="select lg:min-h-9">
            <option value="">All Machine Types</option>
            @foreach ($machineTypes as $type)
                <option value="{{ $type }}" @selected($selectedMachineType === $type)>{{ $type }}</option>
            @endforeach
        </select>
    </div>
    <div class="grid gap-1.5 sm:w-52">
        <label for="ro-year" class="{{ $label }}">Year</label>
        <select id="ro-year" name="year" class="select lg:min-h-9">
            <option value="">{{ $tab === 'dashboard' ? 'Last 12 months' : 'All Years (latest audit)' }}</option>
            @foreach ($years as $y)
                <option value="{{ $y }}" @selected($selectedYear == $y)>{{ $y }}</option>
            @endforeach
        </select>
    </div>
    @if ($tab !== 'dashboard')
        <div class="grid gap-1.5">
            <span class="{{ $label }}">Condition</span>
            <x-checkbox-dropdown name="condition" label="Condition" :options="$conditions" :selected="$selectedConditions" />
        </div>
    @endif
    <div class="grid gap-1.5">
        <span class="{{ $label }}">Month</span>
        <x-checkbox-dropdown name="month" label="Month"
            :options="collect(range(1, 12))->mapWithKeys(fn ($m) => [$m => \Carbon\Carbon::create(null, $m, 1)->format('F')])->all()"
            :selected="$selectedMonths" />
    </div>
    {{-- Weeks (Monday to Sunday) taken from the audit date; only weeks that have an audit are listed. --}}
    <div class="grid gap-1.5">
        <span class="{{ $label }}">Week</span>
        <x-checkbox-dropdown name="week" label="Week" all-label="All Weeks" :options="$weekOptions" :selected="$selectedWeeks" />
    </div>
    <div class="flex gap-2 sm:ml-auto">
        <x-ui.button type="submit" class="flex-1 sm:flex-none lg:min-h-9">Filter</x-ui.button>
        <x-ui.button variant="ghost" href="{{ route('reports.oil-audit', $tab === 'dashboard' ? ['tab' => 'dashboard'] : []) }}" class="lg:min-h-9">Reset</x-ui.button>
    </div>
</form>
