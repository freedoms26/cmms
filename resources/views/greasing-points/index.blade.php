@extends('layouts.app')

@php
    $fullWidth = true;
    $canManage = auth()->user()->isAdmin() || auth()->user()->isKoordinator();
    $hasFilters = filled(request('group_id')) || filled(request('search'));
    $import = session('greasing_point_import');
@endphp

@section('content')
    <div class="space-y-5">
        <x-ui.page-header title="Greasing Points" description="The parts each group greases, with interval, amount and lubricant. The weekly greasing jobs are made from these.">
            <x-slot:actions>
                <x-ui.button variant="outline" href="{{ route('greasing-schedules.index', array_filter(['group_id' => request('group_id')])) }}">View plan</x-ui.button>
                @if ($canManage)
                    <x-ui.button variant="outline" id="gp-generate-open">Generate from interval</x-ui.button>
                    <x-ui.button variant="outline" id="gp-import-open">Import Excel</x-ui.button>
                    <x-ui.button href="{{ route('greasing-points.create', ['group_id' => request('group_id')]) }}">Add point</x-ui.button>
                @endif
            </x-slot:actions>
        </x-ui.page-header>

        @if (session('success'))
            <x-ui.alert tone="success">{{ session('success') }}</x-ui.alert>
        @endif
        @if (session('error'))
            <x-ui.alert tone="danger">{{ session('error') }}</x-ui.alert>
        @endif
        @if ($errors->has('file'))
            <x-ui.alert tone="danger">{{ $errors->first('file') }}</x-ui.alert>
        @endif

        @if ($import)
            @if ($import['year'] && $import['groups'])
                <x-ui.alert tone="success" title="Schedule {{ $import['year'] }} imported">
                    {{ count($import['groups']) }} groups: {{ $import['created'] }} new points, {{ $import['updated'] }} updated, {{ $import['inactive'] }} inactive.
                    {{ $import['weeks'] }} planned weeks, {{ $import['jobs_created'] }} weekly jobs created.
                </x-ui.alert>
            @endif
            @if ($import['missing_groups'])
                <x-ui.alert tone="warning" title="{{ count($import['missing_groups']) }} groups in the file do not exist yet, so their rows were skipped">
                    {{ implode(', ', $import['missing_groups']) }}. Add them on Master &gt; Group with the same name, then import again.
                </x-ui.alert>
            @endif
            @if ($import['errors'])
                <x-ui.alert tone="danger" title="{{ count($import['errors']) }} rows not imported">
                    <ul class="list-disc space-y-0.5 pl-5">
                        @foreach (array_slice($import['errors'], 0, 20) as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                    @if (count($import['errors']) > 20)
                        <p class="mt-1">and {{ count($import['errors']) - 20 }} more.</p>
                    @endif
                </x-ui.alert>
            @endif
        @endif

        <form method="GET" class="card flex flex-col gap-3 p-4 sm:flex-row sm:flex-wrap sm:items-end">
            <div class="grid gap-1.5 sm:w-72">
                <label for="gp-search" class="text-xs font-medium text-text-muted">Search</label>
                <input id="gp-search" type="text" name="search" value="{{ request('search') }}" placeholder="Part, machine type or lubricant" class="input lg:min-h-9">
            </div>
            <div class="grid gap-1.5 sm:w-48">
                <label for="gp-group" class="text-xs font-medium text-text-muted">Group</label>
                <select id="gp-group" name="group_id" class="select lg:min-h-9">
                    <option value="">All groups</option>
                    @foreach ($groups as $group)
                        <option value="{{ $group->id }}" @selected(request('group_id') == $group->id)>{{ $group->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="flex gap-2 sm:ml-auto">
                <x-ui.button type="submit" class="flex-1 sm:flex-none lg:min-h-9">Filter</x-ui.button>
                <x-ui.button variant="ghost" href="{{ route('greasing-points.index') }}" class="lg:min-h-9">Reset</x-ui.button>
            </div>
        </form>

        @if ($points->isEmpty())
            <x-ui.empty-state
                :title="$hasFilters ? 'No greasing point matches these filters.' : 'No greasing point yet.'"
                :description="$hasFilters
                    ? 'Widen the filters, or reset them.'
                    : ($canManage ? 'Import the SCHEDULE GREASING Excel form to load every group at once, or add points one by one.' : 'Points appear here once a coordinator adds them.')">
                @if ($hasFilters)
                    <x-ui.button variant="outline" href="{{ route('greasing-points.index') }}">Reset filters</x-ui.button>
                @elseif ($canManage)
                    <x-ui.button id="gp-import-open-empty">Import Excel</x-ui.button>
                @endif
            </x-ui.empty-state>
        @endif

        <div @class(['card hidden overflow-hidden', 'md:block' => $points->isNotEmpty()])>
            <div class="relative overflow-x-auto">
                <table class="data-table min-w-full">
                    <thead>
                        <tr>
                            <th scope="col">Group</th>
                            <th scope="col">Machine type</th>
                            <th scope="col">Part</th>
                            <th scope="col">Every</th>
                            <th scope="col">Amount</th>
                            <th scope="col">Method</th>
                            <th scope="col">Lubricant</th>
                            @if ($canManage)
                                <th scope="col" class="sticky right-0 bg-surface-sunken"><span class="sr-only">Actions</span></th>
                            @endif
                        </tr>
                    </thead>
                    <tbody data-infinite-list="greasing-points">
                        @foreach ($points as $point)
                            <tr @class(['opacity-60' => ! $point->is_active])>
                                <td class="whitespace-nowrap font-semibold text-text">{{ $point->group->name ?? '-' }}</td>
                                <td class="whitespace-nowrap">{{ $point->machine_type }}</td>
                                <td>
                                    <span class="font-medium text-text">{{ $point->part_name }}</span>
                                    @unless ($point->is_active)
                                        <x-ui.badge tone="neutral" class="ml-1">Inactive</x-ui.badge>
                                    @endunless
                                </td>
                                <td class="whitespace-nowrap tabular-nums">{{ $point->interval_weeks }} wk{{ $point->start_week ? ', from W' . $point->start_week : '' }}</td>
                                <td class="whitespace-nowrap tabular-nums">{{ $point->amount ? $point->amount . ' gr' : '-' }}</td>
                                <td>{{ $point->method ?? '-' }}</td>
                                <td class="whitespace-nowrap">{{ $point->lubricant_type ?? '-' }}</td>
                                @if ($canManage)
                                    <td class="sticky right-0 bg-surface shadow-[-10px_0_10px_-10px_rgb(15_23_42/0.25)] whitespace-nowrap">
                                        @include('greasing-points.partials.row-actions')
                                    </td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <div class="space-y-3 md:hidden" data-infinite-list="greasing-points">
            @foreach ($points as $point)
                <article @class(['card min-w-0 p-4', 'opacity-60' => ! $point->is_active])>
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <h2 class="text-base font-semibold text-text">{{ $point->part_name }}</h2>
                            <p class="text-sm text-text-muted">{{ $point->group->name ?? '-' }} · {{ $point->machine_type }}</p>
                        </div>
                        @unless ($point->is_active)
                            <x-ui.badge tone="neutral">Inactive</x-ui.badge>
                        @endunless
                    </div>
                    <dl class="mt-3 grid grid-cols-2 gap-x-4 gap-y-2 border-t border-border pt-3 text-sm">
                        <div>
                            <dt class="text-xs text-text-muted">Every</dt>
                            <dd class="font-medium text-text">{{ $point->interval_weeks }} wk{{ $point->start_week ? ', from W' . $point->start_week : '' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs text-text-muted">Amount</dt>
                            <dd class="font-medium text-text">{{ $point->amount ? $point->amount . ' gr' : '-' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs text-text-muted">Method</dt>
                            <dd class="font-medium text-text">{{ $point->method ?? '-' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs text-text-muted">Lubricant</dt>
                            <dd class="font-medium text-text">{{ $point->lubricant_type ?? '-' }}</dd>
                        </div>
                    </dl>
                    @if ($canManage)
                        <div class="mt-3 border-t border-border pt-3">@include('greasing-points.partials.row-actions')</div>
                    @endif
                </article>
            @endforeach
        </div>

        <x-infinite-scroll :paginator="$points" key="greasing-points" />
    </div>

    @if ($canManage)
        <x-ui.modal id="gp-import-modal" title="Import schedule greasing Excel"
            description="Upload the SCHEDULE GREASING BUL & WWD form (.xlsx). Yellow week cells become planned weeks, grey parts with no yellow week become inactive. The year's plan of every group in the file is replaced; parts already done stay done.">
            <form action="{{ route('greasing-points.import') }}" method="POST" enctype="multipart/form-data" class="mt-5 space-y-4">
                @csrf
                <x-ui.field label="Excel file" for="gp-file" error="file" required>
                    <input type="file" id="gp-file" name="file" accept=".xlsx" required
                        class="block w-full text-sm text-text file:mr-3 file:min-h-11 file:cursor-pointer file:rounded-control file:border file:border-border-strong file:bg-surface file:px-3 file:text-sm file:font-medium file:text-text hover:file:bg-surface-muted">
                </x-ui.field>
                <x-ui.field label="Year" for="gp-import-year" error="year" hint="Only used when the title of the form has no year.">
                    <input type="number" id="gp-import-year" name="year" min="2000" max="2100" value="{{ $defaultYear }}" class="input sm:max-w-32">
                </x-ui.field>
                <div class="flex justify-end gap-2 pt-2">
                    <x-ui.button variant="ghost" data-close="gp-import-modal">Cancel</x-ui.button>
                    <x-ui.button type="submit" variant="success">Import</x-ui.button>
                </div>
            </form>
        </x-ui.modal>

        <x-ui.modal id="gp-generate-modal" title="Generate plan from interval"
            description="Continues each active point's cycle from its last planned week before that year, every interval weeks, to the end of the year. A point with no earlier plan starts at its start week. This replaces that year's planned weeks of those points, including weeks set on the plan grid.">
            <form action="{{ route('greasing-points.generate') }}" method="POST" class="mt-5 space-y-4">
                @csrf
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-ui.field label="Year" for="gp-generate-year" required>
                        <input type="number" id="gp-generate-year" name="year" min="2000" max="2100" value="{{ $defaultYear }}" required class="input">
                    </x-ui.field>
                    <x-ui.field label="Group" for="gp-generate-group">
                        <select id="gp-generate-group" name="group_id" class="select">
                            <option value="">Every group</option>
                            @foreach ($groups as $group)
                                <option value="{{ $group->id }}" @selected(request('group_id') == $group->id)>{{ $group->name }}</option>
                            @endforeach
                        </select>
                    </x-ui.field>
                </div>
                <div class="flex justify-end gap-2 pt-2">
                    <x-ui.button variant="ghost" data-close="gp-generate-modal">Cancel</x-ui.button>
                    <x-ui.button type="submit">Generate plan</x-ui.button>
                </div>
            </form>
        </x-ui.modal>

        <script>
            (function () {
                const show = (id) => { const m = document.getElementById(id); m.classList.remove('hidden'); m.classList.add('flex'); };
                const hide = (id) => { const m = document.getElementById(id); m.classList.add('hidden'); m.classList.remove('flex'); };

                document.getElementById('gp-import-open').addEventListener('click', () => show('gp-import-modal'));
                document.getElementById('gp-import-open-empty')?.addEventListener('click', () => show('gp-import-modal'));
                document.getElementById('gp-generate-open').addEventListener('click', () => show('gp-generate-modal'));
                document.querySelectorAll('[data-close]').forEach((b) => b.addEventListener('click', () => hide(b.dataset.close)));
                ['gp-import-modal', 'gp-generate-modal'].forEach((id) => {
                    document.getElementById(id).addEventListener('click', (e) => { if (e.target.id === id) hide(id); });
                });
                @if ($errors->has('file') || $errors->has('year')) show('gp-import-modal'); @endif
            })();
        </script>
    @endif
@endsection
