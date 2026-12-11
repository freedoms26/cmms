{{-- $metrics: ['model' => ..., 'baseline' => ..., 'statistical' => ...] for one split; $caption --}}
@php
    $pct = fn ($v) => $v === null ? '-' : number_format($v * 100, 1).'%';
    $labels = ['model' => 'Machine learning', 'baseline' => 'Plain frequency per machine type', 'statistical' => 'Statistical engine'];
@endphp

<x-ui.table :caption="$caption">
    <thead>
        <tr>
            <th>Top 5 from</th>
            <th class="text-right">Recorded problems found</th>
            <th class="text-right">Listed problems that were right</th>
            <th class="text-right">PMs with at least one found</th>
            <th class="text-right">Problem and finding both found</th>
            <th class="text-right">Average precision</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($labels as $key => $label)
            @php $m = $metrics[$key]; @endphp
            <tr @class(['font-semibold' => $key === 'model'])>
                <td class="min-w-48">{{ $label }}</td>
                <td class="whitespace-nowrap text-right tabular-nums">{{ $pct($m['recall_at_5']) }} ({{ $m['hits'] }} of {{ $m['actual'] }})</td>
                <td class="whitespace-nowrap text-right tabular-nums">{{ $pct($m['precision_at_5']) }}</td>
                <td class="whitespace-nowrap text-right tabular-nums">{{ $pct($m['pm_hit_rate']) }} ({{ $m['pms_with_hit'] ?? '-' }} of {{ $m['pms_with_problem'] ?? '-' }})</td>
                <td class="whitespace-nowrap text-right tabular-nums">{{ $pct($m['pair_recall_at_5']) }} ({{ $m['pair_hits'] }} of {{ $m['actual_pairs'] }})</td>
                <td class="whitespace-nowrap text-right tabular-nums">{{ $m['average_precision'] === null ? '-' : number_format($m['average_precision'], 3) }}</td>
            </tr>
        @endforeach
    </tbody>
</x-ui.table>
