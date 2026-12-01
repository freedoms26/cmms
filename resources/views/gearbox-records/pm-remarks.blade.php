@extends('layouts.app')

@section('title', 'Edit Gearbox Remarks')

@section('content')
    @php
        $fullWidth = true;
        $contentMaxWidth = 'max-w-2xl';
    @endphp

    <x-ui.form-page title="Edit Gearbox Remarks" description="These remarks belong to this report only. The Fill PM remarks stay as they are."
        :action="route('gearbox-pm-remarks.update', $row->id)" method="PUT"
        :back="route('reports.gearbox')" back-label="Back to Gearbox Report Data" submit="Save Remarks">
        <dl class="grid grid-cols-2 gap-x-4 gap-y-3 text-sm">
            <div><dt class="text-xs text-text-muted">Machine Number</dt><dd class="break-words font-medium text-text">{{ $row->machine_number }}</dd></div>
            <div><dt class="text-xs text-text-muted">Order Number</dt><dd class="break-words font-medium text-text">{{ $row->order_number ?: '-' }}</dd></div>
            <div><dt class="text-xs text-text-muted">Action Date</dt><dd class="font-medium text-text">{{ \Carbon\Carbon::parse($row->action_date)->format('d-m-Y') }}</dd></div>
            <div><dt class="text-xs text-text-muted">PIC</dt><dd class="font-medium text-text">{{ $row->pic ? \Illuminate\Support\Str::title(strtolower($row->pic)) : '-' }}</dd></div>
            <div class="col-span-2"><dt class="text-xs text-text-muted">Problem (from Fill PM)</dt><dd class="whitespace-pre-line break-words font-medium text-text">{{ $problem ?: '-' }}</dd></div>
        </dl>

        <x-ui.field label="Remarks" for="gb-remarks" error="remarks" hint="Leave empty to clear.">
            <textarea id="gb-remarks" name="remarks" rows="5" maxlength="2000" @class(['input', 'is-invalid' => $errors->has('remarks')])>{{ old('remarks', $row->remarks) }}</textarea>
        </x-ui.field>
    </x-ui.form-page>
@endsection
