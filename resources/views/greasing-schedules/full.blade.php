@extends('layouts.app')

{{--
    Full Schedule: every greasing group the user may see, in one grid for the year. No filters
    beyond the year. Read-only: a coloured week opens that week's panel on the Schedule tab,
    where the plan can also be edited.
--}}
@php
    $fullWidth = true;
    $states = \App\Support\GreasingGrid::STATES;
    $focus = \App\Support\GreasingGrid::FOCUS;
    $months = \App\Support\GreasingGrid::months($year, $weeksInYear);
    $cellCodes = ['planned' => 'p', 'open' => 'p', 'done' => 'd', 'late' => 'l'];
    $zoomButton = 'inline-grid min-h-11 min-w-11 cursor-pointer place-items-center rounded-control border border-border text-lg text-text hover:bg-surface-muted active:bg-border lg:min-h-9 lg:min-w-9 ' . $focus;
    $yearButton = 'inline-grid size-11 place-items-center rounded-control border border-border text-lg text-text hover:bg-surface-muted active:bg-border lg:size-9 ' . $focus;
@endphp

@section('content')
    <div class="space-y-5">
        <x-ui.page-header title="Greasing" description="The whole year's greasing plan of every group on one screen. Select a coloured week to open it." />

        @include('greasing-schedules.partials.tabs')

        <section id="full-grid" class="card overflow-hidden" aria-labelledby="full-grid-heading">
            <header class="flex flex-col gap-3 border-b border-border px-4 py-3 sm:px-5 lg:flex-row lg:items-center lg:justify-between">
                <div class="flex items-center gap-2">
                    @if ($olderYear)
                        <a href="{{ route('greasing-schedules.full', ['year' => $olderYear]) }}" class="{{ $yearButton }}" aria-label="Show {{ $olderYear }}">‹</a>
                    @else
                        <span class="{{ $yearButton }} pointer-events-none opacity-40" aria-hidden="true">‹</span>
                    @endif
                    <h2 id="full-grid-heading" class="font-signage text-xl font-semibold tabular-nums text-text">Full schedule {{ $year }}</h2>
                    @if ($newerYear)
                        <a href="{{ route('greasing-schedules.full', ['year' => $newerYear]) }}" class="{{ $yearButton }}" aria-label="Show {{ $newerYear }}">›</a>
                    @else
                        <span class="{{ $yearButton }} pointer-events-none opacity-40" aria-hidden="true">›</span>
                    @endif
                </div>
                <div class="flex flex-col gap-3 lg:items-end">
                    @if ($groups->isNotEmpty())
                        {{-- Zoom scales the whole grid; Fit shrinks it until every group and week is on screen. --}}
                        <div class="flex items-center gap-1" role="group" aria-label="Zoom">
                            <button type="button" data-zoom="out" class="{{ $zoomButton }}" aria-label="Zoom out">−</button>
                            <button type="button" data-zoom="reset" class="{{ $zoomButton }} w-16 text-sm tabular-nums" aria-label="Reset zoom to 100%"><span id="full-zoom-level" aria-live="polite">100%</span></button>
                            <button type="button" data-zoom="in" class="{{ $zoomButton }}" aria-label="Zoom in">+</button>
                            <button type="button" data-zoom="fit" class="{{ $zoomButton }} px-3 text-sm font-semibold">Fit to screen</button>
                        </div>
                    @endif
                    @include('greasing-schedules.partials.legend')
                </div>
            </header>

            @if ($groups->isEmpty())
                <div class="p-4">
                    <x-ui.empty-state title="No greasing plan yet."
                        :description="$canManage ? 'Import the schedule greasing Excel on Greasing Points.' : 'The plan appears here once a coordinator imports it.'">
                        @if ($canManage)
                            <x-ui.button href="{{ route('greasing-points.index') }}">Open Greasing Points</x-ui.button>
                        @endif
                    </x-ui.empty-state>
                </div>
            @else
                {{-- Scrolls both ways on its own; the part column and the week header stay in view. --}}
                <div id="full-scroll" class="max-h-[75dvh] overflow-auto" tabindex="0" role="region" aria-label="Full schedule {{ $year }}">
                    <table id="full-table" class="gfs w-max border-separate border-spacing-0 text-sm">
                        <thead>
                            <tr>
                                <th scope="col" rowspan="2" class="sticky left-0 top-0 z-30 min-w-44 border-b border-r border-border bg-surface-sunken px-3 py-2 text-left align-bottom text-xs font-semibold text-text-muted sm:min-w-56">Group / part</th>
                                @foreach ($months as $month)
                                    <th scope="colgroup" colspan="{{ $month['span'] }}" class="sticky top-0 z-20 h-6 border-b border-l border-border bg-surface-sunken px-1 text-left text-xs font-semibold text-text-muted">{{ $month['label'] }}</th>
                                @endforeach
                            </tr>
                            <tr>
                                @for ($w = 1; $w <= $weeksInYear; $w++)
                                    <th scope="col" @if ($w === $currentWeek) aria-current="date" @endif
                                        @class([
                                            'sticky top-6 z-20 h-8 border-b border-border px-0 text-center text-xs tabular-nums',
                                            'bg-primary text-primary-contrast font-semibold' => $w === $currentWeek,
                                            'bg-surface-sunken text-text-muted font-medium' => $w !== $currentWeek,
                                        ])>{{ $w }}</th>
                                @endfor
                            </tr>
                        </thead>
                        @foreach ($groups as $group)
                            @php
                                $groupJobs = $jobs[$group->id] ?? [];
                            @endphp
                            <tbody>
                                <tr>
                                    <th scope="rowgroup" colspan="{{ $weeksInYear + 1 }}" class="border-b border-border bg-surface-muted px-3 py-1.5 text-left">
                                        <span class="sticky left-3 inline-flex flex-wrap items-baseline gap-x-2">
                                            <a href="{{ route('greasing-schedules.index', ['year' => $year, 'group_id' => $group->id]) }}"
                                                class="font-semibold text-text underline decoration-dotted underline-offset-2 hover:text-primary-hover {{ $focus }}">{{ $group->name }}</a>
                                            <span class="text-xs font-normal text-text-muted">PIC: {{ $group->greasing_pic ? \Illuminate\Support\Str::title(strtolower($group->greasing_pic)) : 'not set' }}</span>
                                        </span>
                                    </th>
                                </tr>
                                @foreach ($pointsByGroup[$group->id] as $point)
                                    @php
                                        $planned = $point->weeks->pluck('week')->flip();
                                    @endphp
                                    <tr @class(['opacity-60' => ! $point->is_active])>
                                        <th scope="row" class="sticky left-0 z-10 border-b border-r border-border bg-surface px-3 py-1 text-left font-normal">
                                            <span class="block font-medium text-text">{{ $point->part_name }}</span>
                                            <span class="block text-xs text-text-muted">{{ $point->machine_type }} · every {{ $point->interval_weeks }} wk{{ $point->is_active ? '' : ' · inactive' }}</span>
                                        </th>
                                        {{-- Built as one string: this loop runs for every week of every part. --}}
                                        @php
                                            $row = '';
                                            for ($w = 1; $w <= $weeksInYear; $w++) {
                                                $itemState = $cells[$point->id][$w] ?? null;
                                                $state = $itemState ?? ($planned->has($w) ? 'planned' : null);
                                                $td = $w === $currentWeek ? '<td class="now">' : '<td>';

                                                if (! $state) {
                                                    $row .= $td . '</td>';
                                                    continue;
                                                }

                                                $look = $states[$state];
                                                $class = 'gfs-c ' . $cellCodes[$state];
                                                $label = e($group->name . ', ' . $point->part_name . ', week ' . $w . ': ' . $look['text']);
                                                $jobId = $itemState ? ($groupJobs[$w] ?? null) : null;

                                                $row .= $td . ($jobId
                                                    ? '<a href="' . e(route('greasing-schedules.index', ['year' => $year, 'group_id' => $group->id, 'job' => $jobId, 'part' => $point->id], false)) . '" class="' . $class . '" aria-label="' . $label . '. Open week ' . $w . '"><span aria-hidden="true">' . $look['mark'] . '</span></a>'
                                                    : '<span class="' . $class . '"><span aria-hidden="true">' . $look['mark'] . '</span><span class="sr-only">' . $label . '</span></span>') . '</td>';
                                            }
                                        @endphp
                                        {!! $row !!}
                                    </tr>
                                @endforeach
                            </tbody>
                        @endforeach
                    </table>
                </div>
            @endif
        </section>
    </div>

    <script>
        (function () {
            const scroller = document.getElementById('full-scroll');
            const table = document.getElementById('full-table');
            if (!scroller || !table) return;

            // Open on the current week, part column still in view.
            const scrollToToday = () => {
                const target = scroller.querySelector('[aria-current="date"]');
                if (!target) return;
                const zoom = parseFloat(table.style.zoom) || 1;
                const sticky = scroller.querySelector('thead th');
                scroller.scrollLeft = Math.max(0, (target.offsetLeft - (sticky ? sticky.offsetWidth : 0) - target.offsetWidth * 2) * zoom);
            };

            // Zoom: CSS zoom on the table, so text, cells and sticky headers scale together.
            // The level is kept per browser so the grid reopens the way it was left.
            const steps = [0.25, 0.33, 0.5, 0.67, 0.75, 0.9, 1, 1.1, 1.25, 1.5];
            const level = document.getElementById('full-zoom-level');
            const key = 'greasing-full-zoom';
            const setZoom = (z) => {
                z = Math.min(1.5, Math.max(0.15, z));
                table.style.zoom = z;
                level.textContent = Math.round(z * 100) + '%';
                localStorage.setItem(key, z);
            };
            const fit = () => {
                // Measure at 100%, then shrink to the room left on screen below the grid's top edge.
                table.style.zoom = 1;
                scroller.style.maxHeight = 'none';
                const roomWidth = scroller.clientWidth;
                // The grid box is capped at 75% of the screen height (max-h-[75dvh]).
                const roomHeight = Math.min(window.innerHeight * 0.75, window.innerHeight - scroller.getBoundingClientRect().top - 16);
                scroller.style.maxHeight = '';
                setZoom(Math.min(1, roomWidth / table.scrollWidth, roomHeight / table.scrollHeight));
                scroller.scrollTo(0, 0);
            };

            document.querySelectorAll('[data-zoom]').forEach((button) => button.addEventListener('click', () => {
                const z = parseFloat(table.style.zoom) || 1;
                const action = button.dataset.zoom;
                if (action === 'fit') return fit();
                if (action === 'reset') setZoom(1);
                if (action === 'in') setZoom(steps.find((s) => s > z + 0.001) ?? 1.5);
                if (action === 'out') setZoom([...steps].reverse().find((s) => s < z - 0.001) ?? steps[0]);
                scrollToToday();
            }));

            const saved = parseFloat(localStorage.getItem(key));
            if (saved) setZoom(saved);
            scrollToToday();
        })();
    </script>
@endsection
