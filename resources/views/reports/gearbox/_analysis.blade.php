@php
    $summary = $analysis['summary'];
    // rank-bars rows: bar length relative to the largest count in the same chart.
    $bars = function ($rows) {
        $max = max(1, collect($rows)->max('count') ?? 0);

        return collect($rows)->map(fn ($row) => [
            'label' => $row['label'],
            'value' => $row['count'],
            'percent' => $row['count'] / $max * 100,
        ])->all();
    };
    $monthMax = max(1, $analysis['monthly']->max('count'));
    $period = $selectedYear ? 'January to December '.$selectedYear : 'last 12 months';
@endphp

@if ($summary['cases'] === 0)
    @if ($hasData)
        <x-ui.empty-state title="No gearbox cases match these filters" description="Change the filters, or reset them to count every case." />
    @else
        <x-ui.empty-state title="Nothing to count yet"
            description="The analysis fills in once Fill PM, an Oil Audit follow-up or a hand-added record logs a gearbox problem on a WWD machine." />
    @endif
@else
    <div class="space-y-4">
        @include('reports.partials.stats', ['cols' => 'grid-cols-2 lg:grid-cols-4', 'items' => [
            ['label' => 'Gearbox cases', 'value' => $summary['cases']],
            ['label' => 'Problems recorded', 'value' => $summary['problem_lines'], 'hint' => 'A case can list several'],
            ['label' => 'Machines affected', 'value' => $summary['machines']],
            ['label' => 'Machines with repeat cases', 'value' => $summary['repeated_machines'], 'hint' => '2 cases or more',
                'tone' => $summary['repeated_machines'] > 0 ? 'warning' : null],
        ]])

        <div class="grid gap-4 lg:grid-cols-2">
            <section class="card p-5" aria-labelledby="gbd-part">
                <h2 id="gbd-part" class="font-semibold text-text">Which gearbox part fails most often?</h2>
                <p class="mb-4 text-xs text-text-muted">Problems recorded per part. One case can count for several parts.</p>
                @include('reports.partials.rank-bars', ['rows' => $bars($analysis['byPart'])])
            </section>

            <section class="card p-5" aria-labelledby="gbd-finding">
                <h2 id="gbd-finding" class="font-semibold text-text">Most frequent part and finding</h2>
                <p class="mb-4 text-xs text-text-muted">Top {{ $analysis['byPartFinding']->count() }} combinations. Oil Audit findings keep their own names, such as Bearing Oblak.</p>
                @include('reports.partials.rank-bars', ['rows' => $bars($analysis['byPartFinding']), 'numbered' => true])
            </section>

            <section class="card overflow-hidden" aria-labelledby="gbd-repeat">
                <div class="border-b border-border px-5 py-4">
                    <h2 id="gbd-repeat" class="font-semibold text-text">Which machines keep coming back?</h2>
                    <p class="text-xs text-text-muted">Machines with 2 cases or more. Open one to see its cases.</p>
                </div>
                <ol class="divide-y divide-border">
                    @forelse ($analysis['repeatedMachines'] as $machine)
                        <li>
                            <a href="{{ route('reports.gearbox', array_merge(request()->except(['tab', 'page', 'search']), ['search' => $machine['label']])) }}"
                                class="flex min-h-11 items-center justify-between gap-3 px-5 py-3 text-sm transition-colors hover:bg-surface-muted">
                                <span class="min-w-0">
                                    <span class="block break-words font-semibold text-text">{{ $machine['label'] }}</span>
                                    <span class="block text-xs text-text-muted">{{ $machine['machine_type'] ?: '-' }} · last case {{ $machine['last_date']->format('d-m-Y') }}</span>
                                </span>
                                <span class="shrink-0 font-semibold tabular-nums text-text">{{ $machine['count'] }} cases</span>
                            </a>
                        </li>
                    @empty
                        <li class="px-5 py-6 text-center text-sm text-text-muted">No machine has more than one gearbox case in this period.</li>
                    @endforelse
                </ol>
            </section>

            <section class="card p-5" aria-labelledby="gbd-type">
                <h2 id="gbd-type" class="font-semibold text-text">How are gearbox cases found?</h2>
                <p class="mb-4 text-xs text-text-muted">Cases per breakdown type.</p>
                @include('reports.partials.rank-bars', ['rows' => $bars($analysis['byBreakdownType'])])
            </section>

            <section class="card p-5 lg:col-span-2" aria-labelledby="gbd-month">
                <h2 id="gbd-month" class="font-semibold text-text">Gearbox cases per month</h2>
                <p class="mb-4 text-xs text-text-muted">{{ ucfirst($period) }}, by action date.</p>

                {{-- Columns from sm; a phone gets the same counts as a list, which fits 12 rows without squeezing. --}}
                <ol class="hidden h-48 items-end gap-2 sm:flex" aria-label="Cases per month">
                    @foreach ($analysis['monthly'] as $month)
                        <li class="flex h-full min-w-0 flex-1 flex-col items-center justify-end gap-1">
                            <span class="text-xs font-semibold tabular-nums text-text">{{ $month['count'] }}</span>
                            <span class="w-full max-w-10 rounded-t bg-chart-1" style="height: {{ $month['count'] > 0 ? max($month['count'] / $monthMax * 100, 3) : 0 }}%"></span>
                            <span class="border-t border-border pt-1 text-center text-xs leading-tight text-text-muted">
                                <span aria-hidden="true">{{ $month['short'] }}</span><span class="sr-only">{{ $month['label'] }}</span>
                            </span>
                        </li>
                    @endforeach
                </ol>
                <div class="sm:hidden">
                    @include('reports.partials.rank-bars', ['rows' => $analysis['monthly']->map(fn ($m) => [
                        'label' => $m['label'], 'value' => $m['count'], 'percent' => $m['count'] / $monthMax * 100,
                    ])->all()])
                </div>
            </section>

            <section class="card p-5 lg:col-span-2" aria-labelledby="gbd-mtype">
                <h2 id="gbd-mtype" class="font-semibold text-text">Which machine types have the most gearbox cases?</h2>
                <p class="mb-4 text-xs text-text-muted">Cases per machine type, top {{ $analysis['byMachineType']->count() }}.</p>
                @include('reports.partials.rank-bars', ['rows' => $bars($analysis['byMachineType'])])
            </section>
        </div>
    </div>
@endif
