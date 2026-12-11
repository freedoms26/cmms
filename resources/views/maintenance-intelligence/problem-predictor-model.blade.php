@extends('layouts.app')

@php
    $hideSidebar = true;
    $hideTopbar = true;
    $fullWidth = true;
    $contentMaxWidth = 'max-w-[110rem]';

    $date = fn ($v) => $v ? \Illuminate\Support\Carbon::parse($v)->format('d-m-Y') : null;
    $trained = $run && $run->isTrained();
@endphp

@section('content')
<div class="space-y-6">

    <div class="card p-5 sm:p-6">
        <a href="{{ route('maintenance-intelligence.index') }}" class="btn btn-ghost -ml-2 mb-3 min-h-11">Maintenance Intelligence Center</a>

        <x-ui.page-header title="AI Machine Problem Predictor" class="!mb-0"
            description="What the machine-learning model learned from, and how it did on PMs it had not seen.">
            @if ($trained)
                <x-slot:actions>
                    <x-ui.button variant="outline" href="{{ route('maintenance-intelligence.problem-predictor.model.download') }}">Download all rows (CSV)</x-ui.button>
                </x-slot:actions>
            @endif
        </x-ui.page-header>

        @include('maintenance-intelligence._predictor-tabs', ['tab' => 'model'])
        @if ($trained)
            @include('maintenance-intelligence._model-nav')
        @endif
    </div>

    @if (! $run)
        <x-ui.empty-state title="No training has reported yet"
            description="Training runs outside the app, on GitHub Actions, and posts its result here. The setup steps are in docs/ml-problem-predictor.md in the repository." />
    @else
        @include('maintenance-intelligence._model-'.$view)
    @endif
</div>
@endsection
