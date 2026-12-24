@extends('layouts.app')

@section('title', 'Audit Log')

@section('content')
    @php
        $fullWidth = true;
        $hasFilters = collect(request()->only(['user', 'category', 'event', 'module', 'q']))->filter()->isNotEmpty();
        $who = fn ($log) => $log->causer_name ?? ($log->log_name === 'auth' ? ($log->properties['email'] ?? 'Unknown') : 'System');
    @endphp

    <div class="space-y-5">
        <x-ui.page-header title="Audit Log"
            description="Every sign-in, data change, import, export, and backup: who did it, when, and from where. Entries are kept for 365 days and cannot be edited.">
            <x-slot:actions>
                <x-ui.button variant="outline" href="{{ route('audit-logs.export', request()->query()) }}">Export CSV</x-ui.button>
            </x-slot:actions>
        </x-ui.page-header>

        {{-- Below lg the four dropdowns fold behind "More filters" so the list stays near the top; they open on their own when one is in use. --}}
        <form method="GET" id="audit-filters" class="card grid gap-3 p-4 sm:grid-cols-2 lg:flex lg:flex-wrap lg:items-end"
            x-data="{ more: @js(collect(request()->only(['user', 'category', 'event', 'module']))->filter()->isNotEmpty()), lg: window.matchMedia('(min-width: 1024px)').matches }"
            x-init="window.matchMedia('(min-width: 1024px)').addEventListener('change', e => lg = e.matches)">
            <div class="grid gap-1.5 lg:shrink-0 lg:w-40">
                <label for="al-from" class="text-xs font-medium text-text-muted">From</label>
                <input id="al-from" type="date" name="from" value="{{ $filters['from']->toDateString() }}" class="input lg:min-h-9">
            </div>
            <div class="grid gap-1.5 lg:shrink-0 lg:w-40">
                <label for="al-to" class="text-xs font-medium text-text-muted">To</label>
                <input id="al-to" type="date" name="to" value="{{ $filters['to']->toDateString() }}" class="input lg:min-h-9">
            </div>
            <div id="al-more" class="contents" x-show="more || lg">
                <div class="grid gap-1.5 lg:shrink-0 lg:w-52">
                    <label for="al-user" class="text-xs font-medium text-text-muted">User</label>
                    <select id="al-user" name="user" class="select lg:min-h-9">
                        <option value="">All users</option>
                        @foreach ($users as $user)
                            <option value="{{ $user->id }}" @selected($filters['user'] === $user->id)>{{ $user->name }} ({{ $user->role }})</option>
                        @endforeach
                    </select>
                </div>
                <div class="grid gap-1.5 lg:shrink-0 lg:w-44">
                    <label for="al-category" class="text-xs font-medium text-text-muted">Category</label>
                    <select id="al-category" name="category" class="select lg:min-h-9">
                        <option value="">All categories</option>
                        @foreach ($categories as $value => $label)
                            <option value="{{ $value }}" @selected($filters['category'] === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="grid gap-1.5 lg:shrink-0 lg:w-44">
                    <label for="al-event" class="text-xs font-medium text-text-muted">Action</label>
                    <select id="al-event" name="event" class="select lg:min-h-9">
                        <option value="">All actions</option>
                        @foreach ($events as $event)
                            <option value="{{ $event }}" @selected($filters['event'] === $event)>{{ ucfirst(str_replace(['_', '-'], ' ', $event)) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="grid gap-1.5 lg:shrink-0 lg:w-48">
                    <label for="al-module" class="text-xs font-medium text-text-muted">Module</label>
                    <select id="al-module" name="module" class="select lg:min-h-9">
                        <option value="">All modules</option>
                        @foreach ($modules as $type => $label)
                            <option value="{{ $type }}" @selected($filters['module'] === $type)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div class="grid gap-1.5 lg:shrink-0 lg:w-56">
                <label for="al-q" class="text-xs font-medium text-text-muted">Search</label>
                <input id="al-q" type="search" name="q" value="{{ $filters['q'] }}" placeholder="Name, IP, record ID, value" class="input lg:min-h-9">
            </div>
            <button type="button" class="link justify-self-start text-sm lg:hidden" x-cloak x-show="!lg"
                x-on:click="more = !more" x-bind:aria-expanded="more" aria-controls="al-more"
                x-text="more ? 'Fewer filters' : 'More filters'">More filters</button>
            <div class="flex gap-2 sm:col-span-2 lg:ml-auto">
                <x-ui.button type="submit" class="flex-1 lg:flex-none lg:min-h-9">Filter</x-ui.button>
                <x-ui.button variant="ghost" href="{{ route('audit-logs.index') }}" class="lg:min-h-9">Reset</x-ui.button>
            </div>
        </form>

        <p class="text-sm text-text-muted">
            {{ number_format($logs->total()) }} {{ $logs->total() === 1 ? 'entry' : 'entries' }},
            {{ $filters['from']->format('d M Y') }} to {{ $filters['to']->format('d M Y') }}
        </p>

        @if ($logs->isEmpty())
            <x-ui.empty-state title="No activity in this range"
                :description="$hasFilters ? 'Nothing matches these filters. Clear one, or widen the dates.' : 'Widen the dates to look further back. Entries go back at most 365 days.'">
                @if ($hasFilters)
                    <x-ui.button variant="outline" href="{{ route('audit-logs.index', request()->only(['from', 'to'])) }}">Clear filters</x-ui.button>
                @endif
            </x-ui.empty-state>
        @endif

        {{-- Desktop table. Keep this list first: infinite scroll matches lists by key and position. --}}
        <div @class(['card hidden overflow-hidden', 'md:block' => $logs->isNotEmpty()])>
            <div class="relative overflow-x-auto">
                <table class="data-table min-w-full">
                    <thead>
                        <tr>
                            <th scope="col">Time</th>
                            <th scope="col">User</th>
                            <th scope="col">Action</th>
                            <th scope="col">Record</th>
                            <th scope="col">Detail</th>
                            <th scope="col"><span class="sr-only">Open</span></th>
                        </tr>
                    </thead>
                    <tbody data-infinite-list="audit-logs">
                        @foreach ($logs as $log)
                            @php
                                $url = $subjectUrl($log);
                            @endphp
                            <tr>
                                <td class="whitespace-nowrap tabular-nums">
                                    <span class="text-text">{{ $log->created_at->format('d M Y') }}</span>
                                    <span class="block text-xs text-text-muted">{{ $log->created_at->format('H:i:s') }}</span>
                                </td>
                                <td class="min-w-40">
                                    <span class="font-semibold text-text">{{ $who($log) }}</span>
                                    <span class="block text-xs text-text-muted">{{ $log->causer_role ?? '' }}{{ $log->ip_address ? ' · '.$log->ip_address : '' }}</span>
                                </td>
                                <td class="min-w-40">
                                    @if ($log->isAlert())
                                        <x-ui.badge tone="danger">{{ $log->eventLabel() }}</x-ui.badge>
                                    @else
                                        <span class="text-text">{{ $log->eventLabel() }}</span>
                                    @endif
                                    <span class="block text-xs text-text-muted">{{ $log->categoryLabel() }}</span>
                                </td>
                                <td class="whitespace-nowrap">
                                    @if ($log->subject_type)
                                        @if ($url)
                                            <a href="{{ $url }}" class="link">{{ $log->subjectLabel() }}</a>
                                        @else
                                            {{ $log->subjectLabel() }}
                                        @endif
                                    @else
                                        <span class="text-text-muted">{{ $log->description }}</span>
                                    @endif
                                </td>
                                <td class="max-w-md text-sm text-text-muted">{{ $log->summary() }}</td>
                                <td class="text-right">
                                    <a href="{{ route('audit-logs.show', $log) }}" class="link whitespace-nowrap text-sm">Details</a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        {{-- Phone list (below md). Second list with the same key. --}}
        <div class="space-y-3 md:hidden" data-infinite-list="audit-logs">
            @foreach ($logs as $log)
                <a href="{{ route('audit-logs.show', $log) }}" class="card block min-w-0 p-4">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <p class="truncate font-semibold text-text">{{ $who($log) }}</p>
                            <p class="truncate text-xs text-text-muted">{{ $log->causer_role ?? $log->categoryLabel() }}</p>
                        </div>
                        <time datetime="{{ $log->created_at->toIso8601String() }}" class="shrink-0 text-right text-xs tabular-nums text-text-muted">
                            {{ $log->created_at->format('d M') }}<br>{{ $log->created_at->format('H:i') }}
                        </time>
                    </div>
                    <p class="mt-2 text-sm text-text">
                        @if ($log->isAlert())
                            <x-ui.badge tone="danger">{{ $log->eventLabel() }}</x-ui.badge>
                        @else
                            {{ $log->eventLabel() }}
                        @endif
                        <span class="break-words text-text-muted">{{ $log->subjectLabel() ?? $log->description }}</span>
                    </p>
                    @if ($log->summary() !== '')
                        <p class="mt-1 break-words text-xs text-text-muted">{{ $log->summary() }}</p>
                    @endif
                </a>
            @endforeach
        </div>

        <x-infinite-scroll :paginator="$logs" key="audit-logs" />
    </div>
@endsection
