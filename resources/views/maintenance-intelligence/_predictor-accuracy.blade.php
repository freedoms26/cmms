{{-- $rows: PredictorEvaluator variant tallies --}}
@php
    $labels = ['naive' => 'Plain frequency per machine type', 'engine' => 'Predictor', 'evidence' => 'Predictor with oil evidence first'];
    $pct = fn ($v) => $v === null ? '-' : number_format($v * 100, 1).'%';
@endphp

<x-ui.table :caption="$caption">
    <thead>
        <tr>
            <th>Ranking (top 5)</th>
            <th>Recorded problems found</th>
            <th>Problem and finding both found</th>
            <th>PMs with at least one problem found</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($labels as $key => $label)
            <tr>
                <td class="min-w-48 font-medium">{{ $label }}</td>
                <td class="whitespace-nowrap tabular-nums">{{ $pct($rows[$key]['problem_recall']) }} ({{ $rows[$key]['problem_hits'] }} of {{ $rows[$key]['actual_problems'] }})</td>
                <td class="whitespace-nowrap tabular-nums">{{ $pct($rows[$key]['pair_recall']) }} ({{ $rows[$key]['pair_hits'] }} of {{ $rows[$key]['actual_pairs'] }})</td>
                <td class="whitespace-nowrap tabular-nums">{{ $pct($rows[$key]['problem_hit_rate']) }} ({{ $rows[$key]['pms_with_problem_hit'] }} of {{ $rows[$key]['pms_with_actual'] }})</td>
            </tr>
        @endforeach
    </tbody>
</x-ui.table>
