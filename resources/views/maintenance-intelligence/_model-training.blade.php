@php $split = $run->split['train']; @endphp

<section class="card p-5 sm:p-6" aria-labelledby="train-title">
    <h2 id="train-title" class="text-lg font-semibold text-text">Training data</h2>
    <p class="mt-1 text-sm text-text-muted">
        <span class="font-semibold text-text tabular-nums">{{ $split['pms'] }}</span> PMs started {{ $date($split['from']) }} to {{ $date($split['to']) }},
        <span class="font-semibold text-text tabular-nums">{{ number_format($split['rows']) }}</span> rows: one per PM and catalog problem of that machine type.
        A row says whether the problem was recorded at that PM. Everything the model used was dated before the PM started.
    </p>
    <x-ui.alert tone="warning" class="mt-3" title="The model has seen these answers">Numbers on this page are not its accuracy. Accuracy is measured on the Testing data.</x-ui.alert>
    <div class="mt-3">
        @include('maintenance-intelligence._ml-metrics', ['metrics' => $run->metrics['train'], 'caption' => 'Top 5 problems per PM, training PMs'])
    </div>
    <div class="mt-4">
        @include('maintenance-intelligence._ml-confusion', ['model' => $run->metrics['train']['model']])
    </div>
</section>

<section class="card p-5 sm:p-6" aria-labelledby="filter-title">
    <h2 id="filter-title" class="sr-only">Filter the training rows</h2>
    <form method="GET" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <input type="hidden" name="view" value="training">
        <x-ui.field label="Machine type" for="machine_type">
            <select id="machine_type" name="machine_type" class="select">
                <option value="">All types</option>
                @foreach ($machineTypes as $type)<option @selected($filters['machine_type'] === $type)>{{ $type }}</option>@endforeach
            </select>
        </x-ui.field>
        <x-ui.field label="Show" for="show">
            <select id="show" name="show" class="select">
                <option value="all" @selected($filters['show'] === 'all')>All rows</option>
                <option value="recorded" @selected($filters['show'] === 'recorded')>Only problems that were recorded</option>
            </select>
        </x-ui.field>
        <div class="flex items-end gap-2 lg:col-span-2">
            <x-ui.button type="submit" class="flex-1 sm:flex-none">Filter</x-ui.button>
            <x-ui.button variant="outline" href="{{ route('maintenance-intelligence.problem-predictor.model', ['view' => 'training']) }}">Reset</x-ui.button>
        </div>
    </form>
</section>

<section aria-labelledby="rows-title">
    <h2 id="rows-title" class="text-lg font-semibold text-text">Rows <span class="text-sm font-normal text-text-muted tabular-nums">({{ number_format($rows->total()) }})</span></h2>
    @if ($rows->isEmpty())
        <x-ui.empty-state class="mt-3" title="No row matches these filters" description="Change the filters or reset them." />
    @else
        <div class="relative mt-3 max-h-[75vh] overflow-auto rounded-card border border-border bg-surface">
            <table class="data-table min-w-full">
                <thead>
                    <tr>
                        @foreach (['PM started' => '', 'Machine' => '', 'Machine type' => '', 'Problem' => '', 'Recorded at the PM' => '', 'Model estimate' => 'text-right', 'Model rank' => 'text-right', 'Plain frequency rank' => 'text-right'] as $label => $class)
                            <th scope="col" class="sticky top-0 z-10 whitespace-nowrap {{ $class }}">{{ $label }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody data-infinite-list="rows">
                    @foreach ($rows as $row)
                        <tr>
                            <td class="whitespace-nowrap">{{ $row->pm_date->format('d-m-Y') }}</td>
                            <td class="whitespace-nowrap font-medium">{{ $row->machine_number }}</td>
                            <td class="whitespace-nowrap">{{ $row->machine_type }}</td>
                            <td class="whitespace-nowrap">{{ $row->problem }}</td>
                            <td class="whitespace-nowrap">@if ($row->actual)<x-ui.badge tone="primary">Recorded</x-ui.badge>@else <span class="text-text-muted">No</span>@endif</td>
                            <td class="text-right tabular-nums">{{ number_format($row->probability * 100, 1) }}%</td>
                            <td class="text-right tabular-nums">{{ $row->rank }}</td>
                            <td class="text-right tabular-nums">{{ $row->baseline_rank }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <x-infinite-scroll :paginator="$rows" key="rows" class="mt-4" />
    @endif
</section>
