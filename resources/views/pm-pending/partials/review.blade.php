{{-- Remarks of finished PMs that contain a keyword and are not tracked or ignored yet. --}}
<p class="text-sm text-text-muted">
    @if ($remarks->keywords() === [])
        No keywords are set, so no remark is listed.
    @else
        Listed when a remark contains one of these words:
        {{ implode(', ', $remarks->keywords()) }}.
    @endif
    <a href="{{ $tabs['keywords']['href'] }}" class="font-medium text-primary hover:text-primary-hover hover:underline">{{ $canManage ? 'Edit keywords' : 'See keywords' }}</a>
    @if ($canManage)
        <span class="block sm:inline">Track the remarks that are real pending work and ignore the rest.</span>
    @endif
</p>

@if ($remarks->keywords() === [])
    <x-ui.empty-state title="No keywords set"
        description="Remarks are matched against the keyword list. Add at least one word on the Keywords tab.">
        <x-ui.button variant="outline" href="{{ $tabs['keywords']['href'] }}">Open Keywords</x-ui.button>
    </x-ui.empty-state>
@elseif ($rows->isEmpty())
    <x-ui.empty-state title="No remarks to review"
        description="No finished PM in this period has a remark with those words, or every one of them is already tracked or ignored. Widen the date range to look further back." />
@else
    <x-ui.table caption="{{ $rows->total() }} remarks to review">
        <thead>
            <tr>
                <th scope="col">PM date</th>
                <th scope="col">Machine</th>
                <th scope="col">From</th>
                <th scope="col" class="min-w-[16rem]">Remark</th>
                <th scope="col">PIC</th>
                <th scope="col"><span class="sr-only">Actions</span></th>
            </tr>
        </thead>
        <tbody data-infinite-list="review">
            @foreach ($rows as $row)
                @php
                    $detail = $historyUrl($row['machine_number'], $row['pm_schedule_id']);
                @endphp
                <tr>
                    <td class="whitespace-nowrap tabular-nums">{{ $date($row['date']) }}</td>
                    <td class="whitespace-nowrap">
                        @if ($detail)
                            <a href="{{ $detail }}" class="font-semibold text-primary hover:text-primary-hover hover:underline">{{ $row['machine_number'] }}</a>
                        @else
                            <span class="font-semibold">{{ $row['machine_number'] ?? '-' }}</span>
                        @endif
                        <span class="block text-xs text-text-muted">{{ $row['machine_type'] }} &middot; {{ $row['area'] }}</span>
                    </td>
                    <td class="text-text-muted">{{ $row['source'] }}</td>
                    <td class="whitespace-pre-line [&_mark]:rounded-sm [&_mark]:bg-secondary-light [&_mark]:px-0.5 [&_mark]:font-semibold [&_mark]:text-text">{{ $remarks->highlight($row['remark']) }}</td>
                    <td class="whitespace-nowrap">{{ $row['pic'] ?? '-' }}</td>
                    <td class="whitespace-nowrap">
                        @if ($canManage && \App\Models\PmPendingItem::canManageArea(auth()->user(), $row['area']))
                            <div class="flex justify-end gap-2">
                                <x-ui.button size="sm" data-pp-open="track"
                                    data-action="{{ route('pm-pending.track', $row['pm_schedule_id']) }}"
                                    data-pm="{{ $row['pm_schedule_id'] }}"
                                    data-checklist="{{ $row['machine_checklist_id'] }}"
                                    data-title="{{ $row['machine_number'] }} · {{ $row['source'] }}"
                                    data-description="{{ $row['remark'] }}">
                                    Track
                                </x-ui.button>
                                <form method="POST" action="{{ route('pm-pending.ignore', $row['pm_schedule_id']) }}">
                                    @csrf
                                    <input type="hidden" name="machine_checklist_id" value="{{ $row['machine_checklist_id'] }}">
                                    <x-ui.button type="submit" size="sm" variant="ghost"
                                        aria-label="Ignore remark on {{ $row['machine_number'] }}, {{ $row['source'] }}">Ignore</x-ui.button>
                                </form>
                            </div>
                        @endif
                    </td>
                </tr>
            @endforeach
        </tbody>
    </x-ui.table>

    <x-infinite-scroll :paginator="$rows" key="review" />
@endif
