@extends('layouts.app')

@section('title', 'PM Pending')

@section('content')
    @php
        $fullWidth = true;
        $label = 'text-xs font-medium text-text-muted';
        // Tabs keep the shared filters; dates and page belong to the tab they were set on.
        $tabQuery = request()->except(['tab', 'page', 'from', 'to', 'status']);
        $tabs = [
            'review' => ['label' => 'Review remarks', 'href' => route('pm-pending.index', $tabQuery)],
            'tracked' => ['label' => "Tracked ({$trackedCount})", 'href' => route('pm-pending.index', array_merge($tabQuery, ['tab' => 'tracked']))],
            'closed' => ['label' => 'Closed', 'href' => route('pm-pending.index', array_merge($tabQuery, ['tab' => 'closed']))],
            'keywords' => ['label' => 'Keywords', 'href' => route('pm-pending.index', ['tab' => 'keywords'])],
        ];
        $historyUrl = fn ($machineNumber, $pmId) => $machineNumber ? route('machine-history.detail', [$machineNumber, $pmId]) : null;
        $date = fn ($value) => $value ? \Carbon\Carbon::parse($value)->format('d M Y') : '-';
        // After a failed save, reopen the dialog that was submitted with what was typed.
        $reopen = old('_mode');
    @endphp

    <div class="space-y-5">
        <x-ui.page-header title="PM Pending"
            description="Work left over from finished PMs, read from PM and checklist remarks: parts waiting on a PR and jobs not done yet.">
            <x-slot:actions>
                <a href="{{ $tabs['tracked']['href'] }}" class="flex min-h-11 items-baseline gap-2 rounded-control px-2 py-1 text-text hover:bg-surface-sunken">
                    <span class="font-signage text-3xl font-semibold tabular-nums">{{ $trackedCount }}</span>
                    <span class="text-sm text-text-muted">items still open</span>
                </a>
            </x-slot:actions>
        </x-ui.page-header>

        @include('partials.master.form-messages')

        <nav aria-label="PM Pending views" class="-mt-1 flex gap-1 overflow-x-auto border-b border-border">
            @foreach ($tabs as $key => $item)
                <a href="{{ $item['href'] }}"
                    @if ($tab === $key) aria-current="page" @endif
                    class="-mb-px inline-flex min-h-11 shrink-0 items-center border-b-2 px-4 text-sm font-semibold transition-colors {{ $tab === $key ? 'border-primary text-primary' : 'border-transparent text-text-muted hover:border-border-strong hover:text-text' }}">
                    {{ $item['label'] }}
                </a>
            @endforeach
        </nav>

        @if ($tab !== 'keywords')
            @include('pm-pending.partials.filters')
        @endif

        @if ($error)
            <x-ui.empty-state tone="error" title="This list could not be loaded"
                description="The error has been logged. Reload the page; if it keeps failing, narrow the date range.">
                <x-ui.button variant="outline" href="{{ request()->fullUrl() }}">Reload</x-ui.button>
            </x-ui.empty-state>
        @elseif ($tab === 'review')
            @include('pm-pending.partials.review')
        @elseif ($tab === 'keywords')
            @include('pm-pending.partials.keywords')
        @else
            @include('pm-pending.partials.items')
        @endif
    </div>

    @if ($canManage && in_array($tab, ['review', 'tracked'], true))
        @include('pm-pending.partials.form-modal')
    @endif
@endsection
