@php $split = $run->split['test']; @endphp

<section class="card p-5 sm:p-6" aria-labelledby="test-title">
    <h2 id="test-title" class="text-lg font-semibold text-text">Testing data</h2>
    <p class="mt-1 text-sm text-text-muted">
        <span class="font-semibold text-text tabular-nums">{{ $split['pms'] }}</span> newest PMs, started {{ $date($split['from']) }} to {{ $date($split['to']) }},
        <span class="font-semibold text-text tabular-nums">{{ number_format($split['rows']) }}</span> rows. They were never used to train the model or to choose it,
        so this is the honest measure. Only machine types with enough finished PMs are tested.
    </p>
    <div class="mt-3">
        @include('maintenance-intelligence._ml-metrics', ['metrics' => $run->metrics['test'], 'caption' => 'Top 5 problems per PM, tested PMs'])
    </div>
    <div class="mt-4">
        @include('maintenance-intelligence._ml-confusion', ['model' => $run->metrics['test']['model']])
    </div>
</section>

<section aria-labelledby="pms-title">
    <h2 id="pms-title" class="text-lg font-semibold text-text">Every tested PM <span class="text-sm font-normal text-text-muted tabular-nums">({{ $tested->total() }})</span></h2>
    <p class="mt-1 text-sm text-text-muted">The model's top 5 for the PM, with the ones that were really recorded marked, next to everything the PM recorded.</p>
    <div class="relative mt-3 max-h-[75vh] overflow-auto rounded-card border border-border bg-surface">
        <table class="data-table min-w-full">
            <thead>
                <tr>
                    @foreach (['PM started' => '', 'Machine' => '', 'Machine type' => '', 'Model top 5' => '', 'Recorded at the PM' => '', 'Model found' => 'text-right', 'Plain frequency found' => 'text-right'] as $label => $class)
                        <th scope="col" class="sticky top-0 z-10 whitespace-nowrap {{ $class }}">{{ $label }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody data-infinite-list="tested">
                @foreach ($tested as $pm)
                    <tr class="align-top">
                        <td class="whitespace-nowrap">{{ $date($pm['date']) }}</td>
                        <td class="whitespace-nowrap font-medium">{{ $pm['machine'] }}</td>
                        <td class="whitespace-nowrap">{{ $pm['type'] }}</td>
                        <td class="min-w-64">
                            <ol class="space-y-0.5">
                                @foreach ($pm['top'] as $item)
                                    <li class="flex flex-wrap items-center gap-2">{{ $item['name'] }} @if ($item['hit'])<x-ui.badge tone="success">Recorded</x-ui.badge>@endif</li>
                                @endforeach
                            </ol>
                        </td>
                        <td class="min-w-56">{{ $pm['recorded'] ? implode('; ', $pm['recorded']) : 'No problem recorded' }}</td>
                        <td class="text-right tabular-nums">{{ collect($pm['top'])->where('hit', true)->count() }} of {{ count($pm['recorded']) }}</td>
                        <td class="text-right tabular-nums">{{ count($pm['plain_top']) }} of {{ count($pm['recorded']) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <x-infinite-scroll :paginator="$tested" key="tested" class="mt-4" />
</section>
