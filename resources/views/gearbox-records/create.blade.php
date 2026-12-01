@extends('layouts.app')

@section('title', 'Add Gearbox Record')

@section('content')
    @php
        $fullWidth = true;
        $contentMaxWidth = 'max-w-2xl';
    @endphp

    <x-ui.form-page title="Add Gearbox Record" description="For gearbox work done outside PM. Gearbox problems entered in Fill PM appear in the report on their own."
        :action="route('gearbox-records.store')" :back="route('reports.gearbox')" back-label="Back to Gearbox Report Data" submit="Save Record">
        @include('gearbox-records._fields')
    </x-ui.form-page>
@endsection
