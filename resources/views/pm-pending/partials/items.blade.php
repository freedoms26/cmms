{{-- Tracked (open, oldest first) or Closed (done and ignored, newest first). --}}
@php $isTracked = $tab === 'tracked'; @endphp

@if ($rows->isEmpty())
    @if ($isTracked)
        <x-ui.empty-state title="Nothing is being tracked"
            description="Items appear here once a remark is tracked from the Review remarks tab.">
            <x-ui.button variant="outline" href="{{ $tabs['review']['href'] }}">Open Review remarks</x-ui.button>
        </x-ui.empty-state>
    @else
        <x-ui.empty-state title="No closed items"
            description="Items marked Done and remarks that were ignored are kept here." />
    @endif
@else
    <x-ui.table caption="{{ $rows->total() }} {{ $isTracked ? 'open items' : 'closed items' }}">
        <thead>
            <tr>
                <th scope="col">Machine</th>
                <th scope="col" class="min-w-[16rem]">Pending work</th>
                <th scope="col">Status</th>
                <th scope="col">PR number</th>
                <th scope="col">Sparepart</th>
                <th scope="col">{{ $isTracked ? 'Open for' : 'Closed' }}</th>
                <th scope="col"><span class="sr-only">Actions</span></th>
            </tr>
        </thead>
        <tbody data-infinite-list="items">
            @foreach ($rows as $item)
                @php
                    $detail = $historyUrl($item->machine_number, $item->pm_schedule_id);
                    $manageable = $canManage && \App\Models\PmPendingItem::canManageArea(auth()->user(), $item->area);
                    $days = (int) $item->created_at->diffInDays(now());
                @endphp
                <tr>
                    <td class="whitespace-nowrap">
                        @if ($detail)
                            <a href="{{ $detail }}" class="font-semibold text-primary hover:text-primary-hover hover:underline">{{ $item->machine_number }}</a>
                        @else
                            <span class="font-semibold">{{ $item->machine_number ?? '-' }}</span>
                        @endif
                        <span class="block text-xs text-text-muted">{{ $item->pmSchedule?->machine_type }} &middot; {{ $item->area }}</span>
                        <span class="block text-xs text-text-muted">PM {{ $date($item->pmSchedule?->actual_date) }}</span>
                    </td>
                    <td>
                        <p class="whitespace-pre-line">{{ $item->description }}</p>
                        <p class="mt-0.5 text-xs text-text-muted">From {{ $item->sourceLabel() }}@if ($item->notes) &middot; {{ $item->notes }}@endif</p>
                    </td>
                    <td class="whitespace-nowrap"><x-ui.badge :tone="$item->statusTone()">{{ $item->statusLabel() }}</x-ui.badge></td>
                    <td class="whitespace-nowrap tabular-nums">{{ $item->pr_number ?? '-' }}</td>
                    <td>
                        @if ($item->sparepart)
                            <span class="block whitespace-nowrap font-medium">{{ $item->sparepart->material_number }}</span>
                            <span class="block text-xs text-text-muted">{{ $item->sparepart->description }}@if ($item->qty) &middot; qty {{ $item->qty }}@endif</span>
                        @else
                            -
                        @endif
                    </td>
                    <td class="whitespace-nowrap tabular-nums">
                        @if ($isTracked)
                            <span @class(['font-semibold text-danger-text' => $days > 30])>{{ $days }} {{ $days === 1 ? 'day' : 'days' }}</span>
                            @if ($item->pr_submitted_at)
                                <span class="block text-xs text-text-muted">PR {{ $item->pr_submitted_at->format('d M') }}</span>
                            @endif
                        @else
                            {{ $item->closed_at?->format('d M Y') ?? '-' }}
                            @if ($item->closedByUser)
                                <span class="block text-xs text-text-muted">{{ $item->closedByUser->name }}</span>
                            @endif
                        @endif
                    </td>
                    <td class="whitespace-nowrap">
                        @if ($manageable)
                            <div class="flex justify-end">
                                @if ($isTracked)
                                    <x-ui.button size="sm" variant="outline" data-pp-open="update"
                                        data-action="{{ route('pm-pending.update', $item) }}"
                                        data-item-id="{{ $item->id }}"
                                        data-title="{{ $item->machine_number }} · {{ $item->sourceLabel() }}"
                                        data-description="{{ $item->description }}"
                                        data-status="{{ $item->status }}"
                                        data-pr="{{ $item->pr_number }}"
                                        data-sparepart="{{ $item->sparepart_id }}"
                                        data-qty="{{ $item->qty }}"
                                        data-notes="{{ $item->notes }}">
                                        Update status
                                    </x-ui.button>
                                @else
                                    <form method="POST" action="{{ route('pm-pending.reopen', $item) }}">
                                        @csrf
                                        <x-ui.button type="submit" size="sm" variant="ghost"
                                            aria-label="Reopen {{ $item->machine_number }}, {{ $item->sourceLabel() }}">
                                            {{ $item->status === \App\Models\PmPendingItem::STATUS_IGNORED ? 'Back to review' : 'Reopen' }}
                                        </x-ui.button>
                                    </form>
                                @endif
                            </div>
                        @endif
                    </td>
                </tr>
            @endforeach
        </tbody>
    </x-ui.table>

    <x-infinite-scroll :paginator="$rows" key="items" />
@endif
