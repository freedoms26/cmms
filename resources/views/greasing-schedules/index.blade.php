@extends('layouts.app')

@php
    $fullWidth = true;
    $user = auth()->user();
@endphp

@section('content')
    <div class="space-y-5">
        <x-ui.page-header title="Greasing" description="The year's greasing plan per group. Select a week to start it, tick the parts done, and record findings.">
            <x-slot:actions>
                @if ($canManage || $user->isSupervisor())
                    <x-ui.button variant="outline" href="{{ route('greasing-points.index', array_filter(['group_id' => $planGroup?->id])) }}">Greasing Points</x-ui.button>
                @endif
            </x-slot:actions>
        </x-ui.page-header>

        @include('greasing-schedules.partials.tabs')

        @if (session('success'))
            <x-ui.alert tone="success">{{ session('success') }}</x-ui.alert>
        @endif
        @if (session('warning'))
            <x-ui.alert tone="warning">{{ session('warning') }}</x-ui.alert>
        @endif
        @if (session('error'))
            <x-ui.alert tone="danger">{{ session('error') }}</x-ui.alert>
        @endif

        <form method="GET" class="card flex flex-col gap-3 p-4 sm:flex-row sm:flex-wrap sm:items-end">
            @if ($editing)
                <input type="hidden" name="edit" value="1">
            @endif

            <div class="grid gap-1.5 sm:w-28">
                <label for="plan-year" class="text-xs font-medium text-text-muted">Year</label>
                <select id="plan-year" name="year" class="select lg:min-h-9">
                    @foreach ($years as $y)
                        <option value="{{ $y }}" @selected($y === $year)>{{ $y }}</option>
                    @endforeach
                </select>
            </div>

            <div class="grid gap-1.5 sm:w-56">
                <label for="plan-group" class="text-xs font-medium text-text-muted">Group</label>
                <select id="plan-group" name="group_id" class="select lg:min-h-9">
                    @foreach ($groups as $group)
                        <option value="{{ $group->id }}" @selected($planGroup?->id === $group->id)>{{ $group->name }}{{ $group->greasing_pic && $group->greasing_pic === $user->name ? ' (yours)' : '' }}</option>
                    @endforeach
                </select>
            </div>

            <x-ui.button type="submit" class="sm:ml-auto lg:min-h-9">Show plan</x-ui.button>
        </form>

        @include('greasing-schedules.partials.plan')
    </div>

    @if ($panelJob)
        @include('greasing-schedules.partials.week-panel', ['job' => $panelJob])
    @endif

    @include('partials.assign-pic-script', ['baseUrl' => url('greasings')])
    @include('partials.activity-conflict-modal')

    <script>
        (function () {
            // Open on the current week (or the week whose panel is open), part column still in view.
            const scroller = document.getElementById('plan-scroll');
            const target = scroller && (scroller.querySelector('[data-panel-week]') || scroller.querySelector('[aria-current="date"]'));
            if (target) {
                const sticky = scroller.querySelector('thead th');
                scroller.scrollLeft = Math.max(0, target.offsetLeft - (sticky ? sticky.offsetWidth : 0) - target.offsetWidth * 2);
            }

            // Default PIC of the group: saved as soon as it changes.
            const groupPic = document.getElementById('group-pic');
            if (groupPic) {
                const status = document.getElementById('group-pic-status');
                groupPic.addEventListener('change', function () {
                    status.textContent = 'Saving...';
                    status.className = 'min-h-4 text-xs text-text-muted';
                    fetch(@js(route('greasing-schedules.group-pic')), {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                        },
                        body: JSON.stringify({ group_id: groupPic.dataset.group, pic: groupPic.value }),
                    })
                        // A server error on a web route comes back as an HTML page, not JSON.
                        .then((r) => r.json()
                            .catch(() => ({ message: `Not saved: server error (${r.status}). Try again or contact the admin.` }))
                            .then((body) => ({ ok: r.ok, body })))
                        .then(({ ok, body }) => {
                            if (!ok || !body.success) throw new Error(body.message || 'Not saved.');
                            status.textContent = groupPic.value
                                ? `Saved. ${body.updated} open ${body.updated === 1 ? 'week' : 'weeks'} moved to ${groupPic.options[groupPic.selectedIndex].text}.`
                                : 'Saved. New weeks get no PIC.';
                            status.className = 'min-h-4 text-xs text-success';
                        })
                        .catch((e) => {
                            status.textContent = e.message || 'Not saved. Check your connection and try again.';
                            status.className = 'min-h-4 text-xs text-danger';
                        });
                });
            }
        })();
    </script>
@endsection
