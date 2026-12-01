{{-- Phone card: same order as the table, nothing truncated. --}}
<article class="card min-w-0 p-4">
    <h2 class="break-words text-base font-semibold text-text">{{ $row->machine_number }}</h2>
    <dl class="mt-2 grid grid-cols-2 gap-x-4 gap-y-2 text-sm">
        @foreach (\App\Models\PredictiveData::COLUMNS as $key => $label)
            @continue($key === 'machine_number')
            @php($value = match ($key) {
                'date_measure' => $row->date_measure->format('d-m-Y'),
                'category' => $row->categoryLabel(),
                default => $row->{$key},
            })
            <div @class(['min-w-0', 'col-span-2' => in_array($key, ['failure_description', 'recommendation'], true)])>
                <dt class="text-xs text-text-muted">{{ $label }}</dt>
                <dd class="break-words font-medium text-text">
                    @if ($key === 'grade' && $row->isFault())
                        <x-ui.badge tone="danger">{{ $value }}</x-ui.badge>
                    @else
                        {{ filled($value) ? $value : '-' }}
                    @endif
                </dd>
            </div>
        @endforeach
    </dl>
    <div class="mt-3 border-t border-border pt-2">@include('predictive.partials.data-wo-status', ['row' => $row])</div>
    @if ($row->isManageableBy(auth()->user()))
        <div class="mt-2">@include('predictive.partials.data-buttons', ['row' => $row, 'size' => 'card'])</div>
    @endif
</article>
