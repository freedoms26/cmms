@extends('layouts.app')

@php
    // Same frame as the Checklist items tab (machine-checklists/index), so switching tabs does not shift the page.
    $fullWidth = true;
    $date = fn ($value) => $value ? \Carbon\Carbon::parse($value)->format('d-m-Y') : '-';
@endphp

@section('content')
    <div class="space-y-5">
        <x-ui.page-header title="Machine Checklist Master" description="Manage Machine Checklist Master Data" />

        @include('machine-checklists.partials.tabs', ['tab' => 'export'])

        <p class="text-sm text-text-muted">Print a PM checklist as a PDF with a box for each action, the same layout as the fill page.</p>

        <section class="card p-4 sm:p-5" aria-labelledby="blank-heading">
            <h2 id="blank-heading" class="font-semibold text-text">Blank form</h2>
            <p class="mt-0.5 text-sm text-text-muted">Empty boxes for one machine type, to fill in by hand on the floor.</p>
            @if ($machineTypes->isEmpty())
                <p class="mt-3 text-sm text-text-muted">No machine type has checklist items yet. Add them in Master Data, Machine Checklist.</p>
            @else
                <form class="mt-3 flex flex-wrap items-end gap-3"
                    onsubmit="event.preventDefault(); downloadPdfFromJson(this.querySelector('button[type=submit]'), '{{ route('machine-checklists.export.blank') }}?' + new URLSearchParams(new FormData(this)))">
                    <div class="grid w-full gap-1.5 sm:w-64">
                        <label for="blank-machine-type" class="text-xs font-medium text-text-muted">Machine type</label>
                        <select id="blank-machine-type" name="machine_type" class="select" required>
                            @foreach ($machineTypes as $type)
                                <option value="{{ $type }}">{{ $type }}</option>
                            @endforeach
                        </select>
                    </div>
                    <x-ui.button type="submit">Download blank form</x-ui.button>
                </form>
            @endif
        </section>

        <section class="space-y-3" aria-labelledby="filled-heading">
            <div>
                <h2 id="filled-heading" class="font-semibold text-text">Filled checklist</h2>
                <p class="mt-0.5 text-sm text-text-muted">PM schedules that already have a saved checklist, newest plan date first.</p>
            </div>

            <form method="GET" class="card flex flex-wrap items-end gap-3 p-4">
                <div class="grid w-full gap-1.5 sm:w-72">
                    <label for="export-search" class="text-xs font-medium text-text-muted">Search</label>
                    <input id="export-search" type="text" name="search" value="{{ request('search') }}"
                        placeholder="Machine or order number" class="input">
                </div>
                <x-ui.button type="submit" variant="outline">Search</x-ui.button>
                @if (request()->filled('search'))
                    <x-ui.button variant="ghost" href="{{ route('machine-checklists.export') }}">Reset</x-ui.button>
                @endif
            </form>

            @if ($schedules->isEmpty())
                <x-ui.empty-state
                    :title="request()->filled('search') ? 'No PM with a checklist matches this search.' : 'No PM has a saved checklist yet.'"
                    description="A PM shows up here once its PIC saves the checklist." />
            @else
                {{-- Desktop table --}}
                <div class="card hidden overflow-x-auto md:block">
                    <table class="data-table min-w-full">
                        <thead>
                            <tr>
                                <th scope="col">Machine</th>
                                <th scope="col">Type</th>
                                <th scope="col">Order Number</th>
                                <th scope="col">Plan date</th>
                                <th scope="col">PIC</th>
                                <th scope="col">Status</th>
                                <th scope="col"><span class="sr-only">Export</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($schedules as $pm)
                                <tr>
                                    <td class="font-medium text-text">{{ $pm->machine_number }}</td>
                                    <td>{{ $pm->machine_type }}</td>
                                    <td>{{ $pm->order_number ?: '-' }}</td>
                                    <td class="whitespace-nowrap">{{ $date($pm->plan_date) }}</td>
                                    <td>{{ $pm->pic ?: '-' }}</td>
                                    <td>@include('pm-schedules.partials.status-badge', ['status' => $pm->status, 'short' => true])</td>
                                    <td class="text-right">
                                        <x-ui.button size="sm" variant="outline"
                                            onclick="downloadPdfFromJson(this, '{{ route('pm-schedules.checklist-pdf', $pm) }}')"
                                            aria-label="Download checklist for {{ $pm->machine_number }} {{ $pm->order_number }}">Download</x-ui.button>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                {{-- Phone cards --}}
                <div class="grid gap-3 md:hidden">
                    @foreach ($schedules as $pm)
                        <article class="card min-w-0 p-4">
                            <div class="flex items-start justify-between gap-3">
                                <div class="min-w-0">
                                    <h3 class="truncate font-semibold text-text">{{ $pm->machine_number }}</h3>
                                    <p class="mt-0.5 truncate text-sm text-text-muted">{{ $pm->machine_type }} · {{ $pm->order_number ?: '-' }}</p>
                                    <p class="mt-0.5 text-sm text-text-muted">{{ $date($pm->plan_date) }} · {{ $pm->pic ?: 'No PIC' }}</p>
                                </div>
                                @include('pm-schedules.partials.status-badge', ['status' => $pm->status, 'short' => true])
                            </div>
                            <x-ui.button variant="outline" class="mt-3 w-full"
                                onclick="downloadPdfFromJson(this, '{{ route('pm-schedules.checklist-pdf', $pm) }}')">Download checklist</x-ui.button>
                        </article>
                    @endforeach
                </div>

                {{ $schedules->links() }}
            @endif
        </section>
    </div>

    @include('partials.pdf-download-script')
@endsection
