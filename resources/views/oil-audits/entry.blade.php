@extends('layouts.app')

@section('title', 'Oil Audit Entry')

@php
    $fullWidth = true;
    $viewOnly = auth()->user()->isSupervisor();
    $last = $machine->latestOilAudit;
    $priorities = $machine->activeOilPriorities;
    $canManagePriority = auth()->user()->isAdmin() || auth()->user()->isKoordinator() || auth()->user()->isPic();

    // Condition scale, mildest to worst. Colours carry the severity (they are status, not
    // decoration) and match the "last check" card so a result reads at a glance. Five raw hue
    // families (emerald/amber/orange/rose/red) give finer severity steps than the app's four
    // semantic status tokens, so dark mode gets its own dark: variant per family here instead
    // of collapsing through the semantic layer and losing that distinction.
    $conditions = [
        ['key' => 'OKE', 'number' => '1', 'label' => 'Oke', 'detail' => 'Safe', 'class' => 'border-emerald-200 bg-emerald-50 text-emerald-800 hover:border-emerald-500 hover:bg-emerald-100 focus-visible:ring-emerald-300 dark:border-emerald-800 dark:bg-emerald-950 dark:text-emerald-200 dark:hover:border-emerald-500 dark:hover:bg-emerald-900 dark:focus-visible:ring-emerald-600'],
        ['key' => 'PANTAU', 'number' => '2', 'label' => 'Pantau', 'detail' => 'Check regularly', 'class' => 'border-amber-200 bg-amber-50 text-amber-800 hover:border-amber-500 hover:bg-amber-100 focus-visible:ring-amber-300 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-200 dark:hover:border-amber-500 dark:hover:bg-amber-900 dark:focus-visible:ring-amber-600'],
        ['key' => 'HAMPIR_GARIS', 'number' => '3', 'label' => 'Hampir Garis', 'detail' => 'Needs action', 'class' => 'border-orange-200 bg-orange-50 text-orange-800 hover:border-orange-500 hover:bg-orange-100 focus-visible:ring-orange-300 dark:border-orange-800 dark:bg-orange-950 dark:text-orange-200 dark:hover:border-orange-500 dark:hover:bg-orange-900 dark:focus-visible:ring-orange-600'],
        ['key' => 'PAS_GARIS', 'number' => '4', 'label' => 'Pas Garis', 'detail' => 'Needs action', 'class' => 'border-rose-200 bg-rose-50 text-rose-800 hover:border-rose-500 hover:bg-rose-100 focus-visible:ring-rose-300 dark:border-rose-800 dark:bg-rose-950 dark:text-rose-200 dark:hover:border-rose-500 dark:hover:bg-rose-900 dark:focus-visible:ring-rose-600'],
        ['key' => 'KRITIS', 'number' => '5', 'label' => 'Kritis', 'detail' => 'Action now', 'class' => 'border-red-300 bg-red-50 text-red-900 hover:border-red-600 hover:bg-red-100 focus-visible:ring-red-300 dark:border-red-700 dark:bg-red-950 dark:text-red-100 dark:hover:border-red-500 dark:hover:bg-red-900 dark:focus-visible:ring-red-600'],
        ['key' => 'OLI_KERUH', 'number' => '6', 'label' => 'Oli Hitam', 'detail' => 'Check oil quality', 'class' => 'border-amber-200 bg-amber-50 text-amber-800 hover:border-amber-500 hover:bg-amber-100 focus-visible:ring-amber-300 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-200 dark:hover:border-amber-500 dark:hover:bg-amber-900 dark:focus-visible:ring-amber-600'],
        ['key' => 'GLASS_BUREM', 'number' => '7', 'label' => 'LG Burem', 'detail' => 'Needs follow-up', 'class' => 'border-rose-200 bg-rose-50 text-rose-800 hover:border-rose-500 hover:bg-rose-100 focus-visible:ring-rose-300 dark:border-rose-800 dark:bg-rose-950 dark:text-rose-200 dark:hover:border-rose-500 dark:hover:bg-rose-900 dark:focus-visible:ring-rose-600'],
    ];

    // Border stays per-condition so severity is still identifiable at a glance; the background
    // gradient (red -> green) is shared by every unresolved condition to read as "heading
    // toward Oke" once followed up. Oke itself is excluded: it is already the resolved state,
    // so it keeps its flat green card instead of implying it still needs to improve.
    $lastTone = $last ? match ($last->condition) {
        'OKE' => 'border-emerald-200 bg-emerald-50 text-emerald-800 dark:border-emerald-800 dark:bg-emerald-950 dark:text-emerald-200',
        'PANTAU', 'OLI_KERUH' => 'border-amber-200 bg-linear-to-r from-red-200 to-emerald-200 text-slate-900 dark:border-amber-800 dark:from-red-900 dark:to-emerald-900 dark:text-slate-100',
        'HAMPIR_GARIS' => 'border-orange-200 bg-linear-to-r from-red-200 to-emerald-200 text-slate-900 dark:border-orange-800 dark:from-red-900 dark:to-emerald-900 dark:text-slate-100',
        'PAS_GARIS', 'GLASS_BUREM' => 'border-rose-200 bg-linear-to-r from-red-200 to-emerald-200 text-slate-900 dark:border-rose-800 dark:from-red-900 dark:to-emerald-900 dark:text-slate-100',
        'KRITIS' => 'border-red-300 bg-linear-to-r from-red-200 to-emerald-200 text-slate-900 dark:border-red-700 dark:from-red-900 dark:to-emerald-900 dark:text-slate-100',
        default => 'border-border bg-surface text-text',
    } : null;
@endphp

@section('content')
    <div class="mx-auto max-w-4xl space-y-5">
        <x-ui.button variant="ghost" href="{{ route('oil-audits.scan') }}" class="-ml-2">Back to scan</x-ui.button>

        <section class="card flex flex-col gap-4 p-5 sm:flex-row sm:items-center sm:justify-between sm:p-6" aria-label="Machine">
            <div>
                <p class="text-sm font-medium text-text-muted">Machine detected</p>
                <h1 class="mt-1 font-signage text-4xl font-semibold leading-none text-text">{{ $machine->machine_number }}</h1>
                <p class="mt-2 text-sm text-text-muted">{{ $machine->machine_type }} · {{ $machine->area }}@if ($machine->description) · {{ $machine->description }}@endif</p>
            </div>
            <div class="rounded-control bg-surface-sunken px-4 py-3 text-sm">
                <span class="block font-semibold text-text">{{ auth()->user()->name }}</span>
                <span class="block text-xs text-text-muted">Auditing now</span>
            </div>
        </section>

        @if ($last)
            <section class="rounded-card border p-5 sm:p-6 {{ $lastTone }}" aria-label="Last check">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                    <div>
                        <p class="text-sm font-medium opacity-80">Last check</p>
                        <p class="mt-1 text-lg font-semibold">{{ $last->conditionLabel() }}</p>
                        <p class="mt-1 text-sm opacity-80">{{ $last->audited_at->format('d M Y, H:i') }} · by {{ $last->audited_by_name }}</p>
                    </div>
                    <div class="flex flex-col items-start gap-2 sm:items-end">
                        @if ($last->needsFollowUp() && $last->followUp)
                            <x-ui.badge tone="success">Followed up</x-ui.badge>
                            <span class="text-xs opacity-80">by {{ $last->followUp->pic_name }}</span>
                        @elseif ($last->needsFollowUp())
                            <x-ui.badge tone="warning">Awaiting follow-up</x-ui.badge>
                        @endif
                        <span class="text-xs opacity-80">{{ $last->machine_type }} · {{ $last->area }}</span>
                    </div>
                </div>
                @if ($pantauStreak >= 1)
                    <p class="mt-4 border-t border-current/20 pt-3 text-sm font-semibold text-text">
                        PANTAU {{ $pantauStreak }} {{ $pantauStreak === 1 ? 'time' : 'times' }} in a row.
                        @if ($needsOilRefillReminder)
                            Refill the oil before the next check.
                        @endif
                    </p>
                @endif
            </section>
        @endif

        @if (session('success'))
            <x-ui.alert tone="success">{{ session('success') }}</x-ui.alert>
        @endif

        @if ($errors->any())
            <x-ui.alert tone="danger">{{ $errors->first() }}</x-ui.alert>
        @endif

        {{-- Picking a condition saves and leaves the page, so an active priority is also named
             above the picker: the auditor sees it before tapping. Details and buttons are below. --}}
        @if ($priorities->isNotEmpty())
            <x-ui.alert tone="danger">Priority on this machine: <span class="font-semibold">{{ $priorities->map->typeLabel()->implode(', ') }}</span>. <a href="#priority-heading" class="font-medium underline">See details</a></x-ui.alert>
        @endif

        <section class="card p-5 sm:p-6" aria-labelledby="condition-heading">
            @if ($viewOnly)
                <x-ui.alert tone="info" class="mb-4">View only. A Supervisor cannot save a check result.</x-ui.alert>
            @endif
            <div class="flex flex-col gap-1 sm:flex-row sm:items-end sm:justify-between">
                <div>
                    <h2 id="condition-heading" class="font-signage text-2xl font-semibold text-text">How does the oil look?</h2>
                    <p class="mt-1 text-sm text-text-muted">Pick one condition to save the audit right away. Press number keys <span class="font-semibold text-text">1 to 7</span> to go faster.</p>
                </div>
                <span class="text-xs text-text-muted">Saved automatically with the current time</span>
            </div>

            <div @class(['mt-6 grid grid-cols-2 gap-3 sm:grid-cols-4 lg:grid-cols-7', 'pointer-events-none opacity-50 grayscale' => $viewOnly]) id="condition-buttons" @if ($viewOnly) aria-disabled="true" @endif>
                @foreach ($conditions as $condition)
                    <form method="POST" action="{{ route('oil-audits.store') }}" data-condition-form="{{ $condition['number'] }}" @class(['h-full', 'col-span-2 sm:col-span-1' => $loop->last])>
                        @csrf
                        <input type="hidden" name="machine_id" value="{{ $machine->id }}">
                        <input type="hidden" name="condition" value="{{ $condition['key'] }}">
                        <button type="submit" @disabled($viewOnly)
                            aria-keyshortcuts="{{ $condition['number'] }}"
                            class="flex h-full min-h-28 w-full flex-col items-start rounded-card border-2 p-4 text-left transition-colors focus:outline-none focus-visible:ring-4 {{ $condition['class'] }}">
                            <span class="flex h-7 w-7 items-center justify-center rounded-full bg-white/90 text-xs font-bold text-current shadow-card dark:bg-white/10" aria-hidden="true">{{ $condition['number'] }}</span>
                            <span class="mt-3 text-base font-bold">{{ $condition['label'] }}</span>
                            <span class="mt-1 text-xs font-medium opacity-80">{{ $condition['detail'] }}</span>
                        </button>
                    </form>
                @endforeach
            </div>
        </section>

        {{-- Priority is a machine-level flag, managed below the condition picker so the main task comes first.
             Only Admin / Koordinator get the buttons (enforced again in the controller). --}}
        @if ($canManagePriority || $priorities->isNotEmpty())
            <section @class(['rounded-card border p-5 sm:p-6', 'border-danger/40 bg-danger-light' => $priorities->isNotEmpty(), 'card' => $priorities->isEmpty()]) aria-labelledby="priority-heading">
                <h2 id="priority-heading" class="text-sm font-semibold text-text">Priority</h2>
                <ul class="mt-3 space-y-3">
                    @foreach (\App\Models\MachineOilPriority::TYPES as $type => $label)
                        @php($active = $priorities->firstWhere('type', $type))
                        @continue(! $active && ! $canManagePriority)
                        <li class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
                            <div class="min-w-0">
                                @if ($active)
                                    <x-ui.badge tone="danger">{{ $label }}</x-ui.badge>
                                    <p class="mt-1 text-xs text-text-muted">Marked by {{ $active->marked_by_name }}, {{ $active->marked_at->format('d M Y, H:i') }}. Cleared when a follow-up is saved.</p>
                                @else
                                    <span class="text-sm text-text">{{ $label }}</span>
                                @endif
                            </div>
                            @if ($canManagePriority)
                                @if ($active)
                                    <form method="POST" action="{{ route('oil-audits.priority.clear', $active) }}">
                                        @csrf
                                        @method('DELETE')
                                        <x-ui.button type="submit" variant="ghost">Remove priority</x-ui.button>
                                    </form>
                                @else
                                    <form method="POST" action="{{ route('oil-audits.priority.mark', $machine) }}">
                                        @csrf
                                        <input type="hidden" name="type" value="{{ $type }}">
                                        <x-ui.button type="submit" variant="outline">Mark as priority</x-ui.button>
                                    </form>
                                @endif
                            @endif
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif
    </div>

    @unless ($viewOnly)
        <script>
            document.addEventListener('keydown', (event) => {
                if (['INPUT', 'TEXTAREA', 'SELECT'].includes(document.activeElement.tagName)) return;

                const form = document.querySelector(`[data-condition-form="${event.key}"]`);
                if (form) form.requestSubmit();
            });
        </script>
    @endunless
@endsection
