{{-- Where the row stands on its WO, with the reason when there is none. Expects: $row (loaded withOrderUsage). --}}
@php($state = $row->woState())
@if ($state === \App\Models\PredictiveData::WO_CREATED)
    <a href="{{ route('predictive.show', $row->workOrder) }}" class="inline-flex min-h-11 items-center gap-2 font-semibold text-primary underline-offset-2 hover:underline lg:min-h-9">
        View WO
        <x-ui.badge :tone="$row->workOrder->isOpen() ? 'warning' : 'success'">{{ $row->workOrder->status }}</x-ui.badge>
    </a>
@elseif ($state === \App\Models\PredictiveData::WO_ORDER_TAKEN)
    <span class="text-sm font-medium text-danger">Order Number belongs to another WO</span>
@else
    <span class="text-sm text-text-muted">{{ [
        \App\Models\PredictiveData::WO_DELETED => 'WO was deleted',
        \App\Models\PredictiveData::WO_NOT_FAULT => 'No WO: Grade is not Fault',
        \App\Models\PredictiveData::WO_NO_ORDER => 'Waiting for Order Number',
        \App\Models\PredictiveData::WO_NO_DESCRIPTION => 'Waiting for Failure Description',
        \App\Models\PredictiveData::WO_PENDING => 'Save this row again to create the WO',
    ][$state] }}</span>
@endif
