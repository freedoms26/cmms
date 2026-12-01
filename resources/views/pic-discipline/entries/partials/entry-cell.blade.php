{{--
    One Kedisiplinan PIC cell. Manual items (showInput=true) get a date
    input (when the item was actually completed) that saves via AJAX; auto
    items (showInput=false, e.g. FILL_PM) show the completed date as plain
    text — never an input, regardless of canEdit. Either way a status badge,
    recomputed server-side on save, sits next to it.
    Params: entry (PicDisciplineEntry, with itemType loaded), canEdit (bool),
    showInput (bool, default true).
--}}
@php
    $tones = ['PENDING' => 'neutral', 'ACHIEVED' => 'success', 'BREACH' => 'danger'];
    $labels = ['PENDING' => 'Pending', 'ACHIEVED' => 'A', 'BREACH' => 'B'];
    $showInput = $showInput ?? true;
@endphp
<div class="flex items-center gap-1.5">
    @if ($showInput)
        <input
            type="date"
            class="pic-discipline-entry input w-36 lg:min-h-9"
            data-id="{{ $entry->id }}"
            data-item-id="{{ $entry->item_type_id }}"
            data-pic-id="{{ $entry->pic_user_id }}"
            data-prev-status="{{ $entry->status }}"
            value="{{ $entry->completed_date?->format('Y-m-d') }}"
            title="Due {{ $entry->due_date->format('d-m-Y') }}"
            @disabled(! $canEdit)
        >
    @else
        <span class="inline-block w-36 text-sm text-text-muted" title="Due {{ $entry->due_date->format('d-m-Y') }}">
            {{ $entry->completed_date?->format('d-m-Y') ?? '-' }}
        </span>
    @endif
    <x-ui.badge tone="{{ $tones[$entry->status] ?? 'neutral' }}" class="pic-discipline-entry-badge shrink-0" data-for="{{ $entry->id }}">
        {{ $labels[$entry->status] ?? $entry->status }}
    </x-ui.badge>
</div>
