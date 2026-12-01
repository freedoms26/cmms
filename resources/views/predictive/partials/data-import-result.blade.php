@php($result = session('predictive_data_import_result'))
<section class="card p-4 sm:p-5" aria-label="Import result">
    @if ($result['fatal'])
        <p class="text-sm font-medium text-danger" role="alert">{{ $result['fatal'] }}</p>
    @else
        <h2 class="text-sm font-semibold text-text">Import result</h2>
        <dl class="mt-2 flex flex-wrap gap-x-6 gap-y-2 text-sm">
            @foreach (['created' => 'New rows', 'updated' => 'Updated', 'unchanged' => 'Unchanged', 'failed' => 'Failed', 'workOrders' => 'WOs created'] as $key => $label)
                <div class="flex items-baseline gap-2">
                    <dt class="text-text-muted">{{ $label }}</dt>
                    <dd @class(['font-signage text-xl font-semibold', 'text-danger' => $key === 'failed' && $result[$key] > 0, 'text-text' => ! ($key === 'failed' && $result[$key] > 0)])>{{ $result[$key] }}</dd>
                </div>
            @endforeach
        </dl>
        @if ($result['details'])
            <details class="mt-3">
                <summary class="flex min-h-11 cursor-pointer items-center text-sm font-semibold text-primary underline-offset-2 hover:underline">
                    Rows that need a look ({{ count($result['details']) + $result['hidden'] }})
                </summary>
                <div class="relative overflow-x-auto rounded-control border border-border">
                    <table class="data-table min-w-full">
                        <thead>
                            <tr><th scope="col">Row</th><th scope="col">Machine and date</th><th scope="col">Result</th><th scope="col">Reason</th></tr>
                        </thead>
                        <tbody>
                            @foreach ($result['details'] as $d)
                                <tr class="align-top">
                                    <td class="whitespace-nowrap">{{ $d['row'] }}</td>
                                    <td class="font-medium text-text">{{ $d['label'] ?: '-' }}</td>
                                    <td><x-ui.badge :tone="$d['result'] === 'failed' ? 'danger' : 'warning'">{{ $d['result'] === 'failed' ? 'Failed' : 'Saved with note' }}</x-ui.badge></td>
                                    <td class="min-w-56">{{ $d['reason'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @if ($result['hidden'] > 0)
                    <p class="mt-2 text-xs text-text-muted">{{ $result['hidden'] }} more rows are not shown (limit {{ \App\Imports\PredictiveDataImport::MAX_DETAIL_ROWS }}).</p>
                @endif
            </details>
        @endif
    @endif
</section>
