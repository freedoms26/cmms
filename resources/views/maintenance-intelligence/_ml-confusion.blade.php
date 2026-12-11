{{-- $model: metrics of the model on one split --}}
@php
    $c = $model['confusion'];
    $pct = fn ($v) => number_format($v * 100, 1).'%';
@endphp

<div class="grid gap-4 lg:grid-cols-2">
    <x-ui.table caption="Every PM and problem pair, at a 50% cut-off">
        <thead>
            <tr><th></th><th class="text-right">Predicted: found</th><th class="text-right">Predicted: not found</th></tr>
        </thead>
        <tbody>
            <tr><th scope="row" class="text-left font-medium">Recorded: found</th><td class="text-right tabular-nums">{{ $c['true_positive'] }}</td><td class="text-right tabular-nums">{{ $c['false_negative'] }}</td></tr>
            <tr><th scope="row" class="text-left font-medium">Recorded: not found</th><td class="text-right tabular-nums">{{ $c['false_positive'] }}</td><td class="text-right tabular-nums">{{ $c['true_negative'] }}</td></tr>
        </tbody>
    </x-ui.table>
    <p class="self-center text-sm text-text-muted">
        Accuracy is <span class="font-semibold text-text tabular-nums">{{ $pct($model['accuracy']) }}</span>, but guessing "not found" every time would score
        <span class="font-semibold text-text tabular-nums">{{ $pct($model['always_no_accuracy']) }}</span>, because most problems are not found on most PMs.
        Read the top 5 table above instead.
    </p>
</div>
