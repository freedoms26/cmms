{{--
    Edit / Delete for one Data Predictive row. The controller enforces the same
    isManageableBy() check. Expects: $row, $size ('row' | 'card').
--}}
@php
    $card = ($size ?? 'row') === 'card';
    $sizeClass = $card ? 'min-h-11' : 'btn-sm min-h-11 lg:min-h-9';
    $editPayload = [
        'id' => $row->id,
        'url' => route('predictive.data.update', $row),
        'locked' => $row->hasProducedWorkOrder(),
        'values' => collect(\App\Models\PredictiveData::COLUMNS)->keys()
            ->mapWithKeys(fn ($key) => [$key => (string) ($key === 'date_measure' ? $row->date_measure->format('Y-m-d') : $row->{$key})])
            ->all(),
    ];
    $confirm = 'Delete the data for '.$row->machine_number.' measured '.$row->date_measure->format('d-m-Y').'?'
        .($row->work_order_id ? ' Its WO stays in the '.$row->categoryLabel().' tab.' : '')
        .' This cannot be undone.';
@endphp
@if ($row->isManageableBy(auth()->user()))
    <div @class(['flex items-center gap-2', 'w-full' => $card])>
        <button type="button" class="btn btn-outline {{ $sizeClass }} {{ $card ? 'flex-1' : '' }}" @click="dataForm = @js($editPayload)">Edit</button>
        <form method="POST" action="{{ route('predictive.data.destroy', $row) }}" class="{{ $card ? 'flex-1' : '' }}"
            onsubmit="return confirm(@js($confirm))">
            @csrf
            @method('DELETE')
            <x-ui.button type="submit" variant="ghost" :size="$card ? 'md' : 'sm'" class="w-full text-danger hover:bg-danger-light hover:text-danger-hover">Delete</x-ui.button>
        </form>
    </div>
@endif
