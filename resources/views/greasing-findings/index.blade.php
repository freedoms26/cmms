@extends('layouts.app')

@php
    $fullWidth = true;
    $statusTabs = ['OPEN' => 'Open', 'COMPLETED' => 'Completed', '' => 'All'];
    $hasFilters = filled(request('group_id')) || filled(request('search'));
@endphp

@section('content')
    <div class="space-y-5">
        <x-ui.page-header title="Greasing" description="Problems found while greasing. Fill in the action taken to close one." />

        @include('greasing-schedules.partials.tabs')

        @if (session('success'))
            <x-ui.alert tone="success">{{ session('success') }}</x-ui.alert>
        @endif
        @if ($errors->any())
            <x-ui.alert tone="danger">{{ $errors->first() }}</x-ui.alert>
        @endif

        <nav aria-label="Finding status" class="flex gap-2">
            @foreach ($statusTabs as $key => $label)
                <a href="{{ route('greasing-findings.index', ['status' => $key, 'group_id' => request('group_id'), 'search' => request('search')]) }}"
                    @if ($status === $key) aria-current="page" @endif
                    @class([
                        'inline-flex min-h-11 items-center rounded-full border px-4 text-sm font-semibold lg:min-h-9',
                        'border-primary bg-primary-light text-primary-hover' => $status === $key,
                        'border-border text-text-muted hover:border-border-strong hover:text-text' => $status !== $key,
                    ])>{{ $label }}</a>
            @endforeach
        </nav>

        <form method="GET" class="card flex flex-col gap-3 p-4 sm:flex-row sm:flex-wrap sm:items-end">
            <input type="hidden" name="status" value="{{ $status }}">
            <div class="grid gap-1.5 sm:w-72">
                <label for="finding-search" class="text-xs font-medium text-text-muted">Search</label>
                <input id="finding-search" type="text" name="search" value="{{ request('search') }}" placeholder="Machine number, area or remark" class="input lg:min-h-9">
            </div>
            <div class="grid gap-1.5 sm:w-48">
                <label for="finding-group" class="text-xs font-medium text-text-muted">Group</label>
                <select id="finding-group" name="group_id" class="select lg:min-h-9">
                    <option value="">All groups</option>
                    @foreach ($groups as $group)
                        <option value="{{ $group->id }}" @selected(request('group_id') == $group->id)>{{ $group->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="flex gap-2 sm:ml-auto">
                <x-ui.button type="submit" class="flex-1 sm:flex-none lg:min-h-9">Filter</x-ui.button>
                <x-ui.button variant="ghost" href="{{ route('greasing-findings.index', ['status' => $status]) }}" class="lg:min-h-9">Reset</x-ui.button>
            </div>
        </form>

        @if ($findings->isEmpty())
            <x-ui.empty-state
                :title="$hasFilters ? 'No finding matches these filters.' : ($status === 'OPEN' ? 'No open greasing finding.' : 'No greasing finding yet.')"
                :description="$hasFilters
                    ? 'Widen the filters, or reset them.'
                    : 'Findings are added from a week\'s panel on the Schedule tab.'">
                @if ($hasFilters)
                    <x-ui.button variant="outline" href="{{ route('greasing-findings.index', ['status' => $status]) }}">Reset filters</x-ui.button>
                @endif
            </x-ui.empty-state>
        @endif

        <div class="grid items-start gap-3 lg:grid-cols-2 2xl:grid-cols-3" data-infinite-list="greasing-findings">
            @foreach ($findings as $finding)
                @include('greasing-findings.partials.finding-card', ['finding' => $finding, 'showJob' => true])
            @endforeach
        </div>

        <x-infinite-scroll :paginator="$findings" key="greasing-findings" />
    </div>
@endsection
