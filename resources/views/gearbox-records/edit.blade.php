@extends('layouts.app')

@section('title', 'Edit Gearbox Record')

@section('content')
    @php
        $fullWidth = true;
        $contentMaxWidth = 'max-w-2xl';
    @endphp

    <x-ui.form-page title="Edit Gearbox Record" :action="route('gearbox-records.update', $record)" method="PUT"
        :back="route('reports.gearbox')" back-label="Back to Gearbox Report Data" submit="Save Changes">
        @include('gearbox-records._fields')
    </x-ui.form-page>
@endsection
