{{-- Plain GET filters. Dates read the PM date on Review, the tracked date on Tracked, the closed date on Closed. --}}
@php
    $dateLabel = ['review' => 'PM date', 'tracked' => 'Tracked', 'closed' => 'Closed'][$tab];
@endphp
<form method="GET" class="card flex flex-col gap-3 p-4 sm:flex-row sm:flex-wrap sm:items-end">
    @if ($tab !== 'review')
        <input type="hidden" name="tab" value="{{ $tab }}">
    @endif
    <div class="grid gap-1.5 sm:w-44">
        <label for="pp-machine" class="{{ $label }}">Machine number</label>
        <input id="pp-machine" type="text" name="machine" value="{{ $filters['machine'] }}" class="input lg:min-h-9">
    </div>
    <div class="grid gap-1.5 sm:w-56">
        <label for="pp-q" class="{{ $label }}">{{ $tab === 'review' ? 'Remark contains' : 'Description or PR number' }}</label>
        <input id="pp-q" type="text" name="q" value="{{ $filters['q'] }}" class="input lg:min-h-9">
    </div>
    @if ($areas->isNotEmpty())
        <div class="grid gap-1.5 sm:w-36">
            <label for="pp-area" class="{{ $label }}">Area</label>
            <select id="pp-area" name="area" class="select lg:min-h-9">
                <option value="">All areas</option>
                @foreach ($areas as $area)
                    <option value="{{ $area }}" @selected($filters['area'] === $area)>{{ $area }}</option>
                @endforeach
            </select>
        </div>
    @endif
    @if ($tab === 'tracked')
        <div class="grid gap-1.5 sm:w-40">
            <label for="pp-status" class="{{ $label }}">Status</label>
            <select id="pp-status" name="status" class="select lg:min-h-9">
                <option value="">All open</option>
                @foreach (\App\Models\PmPendingItem::OPEN_STATUSES as $status)
                    <option value="{{ $status }}" @selected($filters['status'] === $status)>{{ \App\Models\PmPendingItem::STATUSES[$status] }}</option>
                @endforeach
            </select>
        </div>
    @endif
    <div class="grid gap-1.5 sm:w-40">
        <label for="pp-from" class="{{ $label }}">{{ $dateLabel }} from</label>
        <input id="pp-from" type="date" name="from" value="{{ $filters['from'] }}" class="input lg:min-h-9">
    </div>
    <div class="grid gap-1.5 sm:w-40">
        <label for="pp-to" class="{{ $label }}">{{ $dateLabel }} to</label>
        <input id="pp-to" type="date" name="to" value="{{ $filters['to'] }}" class="input lg:min-h-9">
    </div>
    <div class="flex gap-2 sm:ml-auto">
        <x-ui.button type="submit" class="flex-1 sm:flex-none lg:min-h-9">Filter</x-ui.button>
        <x-ui.button variant="ghost" href="{{ route('pm-pending.index', $tab === 'review' ? [] : ['tab' => $tab]) }}" class="lg:min-h-9">Reset</x-ui.button>
    </div>
</form>
