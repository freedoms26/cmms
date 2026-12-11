@php
    $labels = [
        'test_size' => 'Enough tested PMs',
        'recall' => 'Finds more of the recorded problems than plain frequency',
        'average_precision' => 'Ranks problems better than plain frequency (average precision)',
        'bootstrap' => 'Ahead of plain frequency in at least 90% of resamples',
    ];
    $show = fn (string $key, $v) => $v === null ? '-' : ($key === 'test_size' ? (string) $v : ($key === 'average_precision' ? number_format($v, 3) : number_format($v * 100, 1).'%'));
    $pct = fn ($v) => $v === null ? '-' : number_format($v * 100, 1).'%';
@endphp

<section class="card p-5 sm:p-6" aria-labelledby="status-title">
    <h2 id="status-title" class="text-lg font-semibold text-text">Latest training</h2>
    <p class="mt-1 text-sm text-text-muted">
        Reported {{ $run->created_at->format('d-m-Y H:i') }}, from data up to {{ $date($run->dataset_generated_on) }}, {{ $run->finished_pm_count }} finished PMs, version {{ $run->algorithm_version }}.
        @if ($run->isTrained()) Chosen algorithm: <span class="font-semibold text-text">{{ $run->champion }}</span>. @endif
    </p>
    @unless ($run->isTrained())
        <x-ui.alert tone="warning" class="mt-3" title="This training could not run">{{ $run->reason }}</x-ui.alert>
    @endunless
</section>

<section class="card p-5 sm:p-6" aria-labelledby="ready-title">
    <h2 id="ready-title" class="text-lg font-semibold text-text">Data readiness</h2>
    <p class="mt-1 text-sm text-text-muted">A machine type is tested and predicted only once enough of its PMs are finished. Until then it is not tested and shows no numbers.</p>
    <ul class="mt-3 grid gap-x-8 gap-y-4 sm:grid-cols-2 xl:grid-cols-3">
        @foreach (collect($run->readiness)->sortByDesc('pm_count') as $row)
            @php $percent = (int) round(min($row['pm_count'], $row['required']) / $row['required'] * 100); @endphp
            <li class="min-w-0">
                <div class="flex flex-wrap items-baseline justify-between gap-x-3 text-sm">
                    <span class="font-semibold text-text">{{ $row['type'] }} <span class="font-normal text-text-muted">({{ $row['machines'] }} machines)</span></span>
                    <span class="tabular-nums text-text-muted">{{ $row['pm_count'] }} of {{ $row['required'] }} PMs</span>
                </div>
                <div class="mt-1 h-2 overflow-hidden rounded-full bg-surface-muted" role="progressbar" aria-label="{{ $row['type'] }}: finished PMs toward {{ $row['required'] }}"
                     aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $percent }}">
                    <div class="h-full rounded-full {{ $row['eligible'] ? 'bg-success' : 'bg-primary' }}" style="width: {{ $percent }}%"></div>
                </div>
                <p class="mt-1 text-xs {{ $row['eligible'] ? 'text-success-hover' : 'text-text-muted' }}">{{ $row['eligible'] ? 'Ready: tested and predicted' : 'Collecting data' }}</p>
            </li>
        @endforeach
    </ul>
</section>

@if ($run->isTrained())
    <section class="card p-5 sm:p-6" aria-labelledby="gate-title">
        <h2 id="gate-title" class="text-lg font-semibold text-text">Release check</h2>
        <p class="mt-1 text-sm text-text-muted">
            Fixed before any result was seen and not loosened to let a model pass. It compares the model with plain frequency per machine type on the {{ $run->split['test']['pms'] }} tested PMs.
            @if ($run->released) <span class="font-semibold text-success-hover">All checks passed.</span> @else <span class="font-semibold text-warning-text">Not all checks passed.</span> @endif
        </p>
        <div class="mt-3">
            <x-ui.table caption="Release checks">
                <thead><tr><th>Check</th><th>Result</th><th class="text-right">Model</th><th class="text-right">Needed</th></tr></thead>
                <tbody>
                    @foreach ($run->gate['checks'] as $check)
                        <tr>
                            <td class="min-w-64">{{ $labels[$check['key']] ?? $check['key'] }}</td>
                            <td><x-ui.badge :tone="$check['passed'] ? 'success' : 'warning'">{{ $check['passed'] ? 'Passed' : 'Not passed' }}</x-ui.badge></td>
                            <td class="text-right tabular-nums">{{ $show($check['key'], $check['value']) }}</td>
                            <td class="text-right tabular-nums">{{ $check['key'] === 'test_size' ? 'at least '.$check['required'] : ($check['key'] === 'bootstrap' ? 'at least '.$show('bootstrap', $check['required']) : 'above '.$show($check['key'], $check['required'])) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </x-ui.table>
        </div>
        @php $v = $run->vs_statistical; @endphp
        <p class="mt-3 text-sm text-text-muted">
            Against the Statistical version (information only, not a condition): the model finds {{ $pct($v['recall_model']) }} of recorded problems and the Statistical version {{ $pct($v['recall_other']) }};
            the model is ahead in {{ $pct($v['win_share']) }} of resamples.
            {{ $v['model_ahead'] ? 'It is ahead on both measures.' : 'It is not ahead on both measures.' }}
        </p>
        <p class="mt-2 text-xs text-text-muted">The check is repeated at every training. Repeating it raises the chance that a model passes by luck, so a pass on a small test set is a signal, not proof.</p>
    </section>

    <section class="card p-5 sm:p-6" aria-labelledby="compare-title">
        <h2 id="compare-title" class="text-lg font-semibold text-text">Algorithm comparison</h2>
        <p class="mt-1 text-sm text-text-muted">
            Each algorithm was tried with a few settings and judged by validation on the training data only, in {{ $run->cv['folds'] }} steps that always learn from earlier PMs and check on later ones. The test PMs played no part in the choice.
        </p>
        <div class="mt-3">
            <x-ui.table caption="Validation on training data">
                <thead><tr><th>Algorithm</th><th>Best settings</th><th class="text-right">Average precision</th><th class="text-right">Recorded problems found</th><th>Chosen</th></tr></thead>
                <tbody>
                    @foreach ($run->candidates as $candidate)
                        <tr @class(['font-semibold' => $candidate['chosen']])>
                            <td>{{ $candidate['name'] }}</td>
                            <td class="text-text-muted">{{ collect($candidate['params'])->map(fn ($v, $k) => "$k = $v")->implode(', ') }}</td>
                            <td class="text-right tabular-nums">{{ number_format($candidate['cv_average_precision'], 3) }}</td>
                            <td class="text-right tabular-nums">{{ $pct($candidate['cv']['recall_at_5']) }}</td>
                            <td>@if ($candidate['chosen'])<x-ui.badge tone="primary">Chosen</x-ui.badge>@endif</td>
                        </tr>
                    @endforeach
                    <tr class="text-text-muted"><td>Plain frequency per machine type</td><td></td><td class="text-right tabular-nums">{{ number_format($run->cv['baseline_average_precision'], 3) }}</td><td></td><td></td></tr>
                </tbody>
            </x-ui.table>
        </div>
    </section>

    <section class="card p-5 sm:p-6" aria-labelledby="vars-title">
        <h2 id="vars-title" class="text-lg font-semibold text-text">Variables the model leaned on</h2>
        <p class="mt-1 text-sm text-text-muted">How much validation average precision drops when one variable is shuffled. A bigger drop means the model used it more. Near zero means it made no difference.</p>
        <div class="mt-3">
            <x-ui.table caption="Ten most influential variables">
                <thead><tr><th>Variable</th><th class="text-right">Drop in average precision</th></tr></thead>
                <tbody>
                    @foreach (array_slice($run->importance, 0, 10) as $item)
                        <tr><td>{{ $item['feature'] }}</td><td class="text-right tabular-nums">{{ number_format($item['drop'], 3) }}</td></tr>
                    @endforeach
                </tbody>
            </x-ui.table>
        </div>
    </section>
@endif

<section class="card p-5 sm:p-6" aria-labelledby="history-title">
    <h2 id="history-title" class="text-lg font-semibold text-text">Training history</h2>
    <div class="mt-3">
        <x-ui.table caption="Latest ten trainings">
            <thead><tr><th>Reported</th><th>Result</th><th>Algorithm</th><th class="text-right">Tested PMs</th><th>Release check</th></tr></thead>
            <tbody>
                @foreach ($runs as $item)
                    <tr>
                        <td class="whitespace-nowrap">{{ $item->created_at->format('d-m-Y H:i') }}</td>
                        <td>{{ $item->isTrained() ? 'Trained' : 'Could not run' }}</td>
                        <td>{{ $item->champion ?? '-' }}</td>
                        <td class="text-right tabular-nums">{{ $item->split['test']['pms'] ?? '-' }}</td>
                        <td>@if ($item->isTrained())<x-ui.badge :tone="$item->released ? 'success' : 'warning'">{{ $item->released ? 'Passed' : 'Not passed' }}</x-ui.badge>@else - @endif</td>
                    </tr>
                @endforeach
            </tbody>
        </x-ui.table>
    </div>
</section>
