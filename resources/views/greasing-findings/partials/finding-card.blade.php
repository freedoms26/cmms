{{--
    One greasing finding with its follow-up form (posts to greasings.findings.update, which
    marks it COMPLETED). Params: finding (greasing + group + machine loaded), showJob (link
    to the job it came from, for the Greasing Findings list), canEdit (optional, false for a
    read-only week panel).
--}}
@php
    $done = $finding->status === 'COMPLETED';
    $job = $finding->greasing;
    $canDelete = auth()->user()->hasRole([\App\Models\User::ROLE_ADMIN, \App\Models\User::ROLE_KOORDINATOR]);
    $canEdit = ($canEdit ?? true) && ! auth()->user()->isSupervisor();
    $jobLabel = $job->isWeekly()
        ? ($job->group->name ?? '-') . ' · W' . sprintf('%02d', $job->week) . ' ' . $job->year
        : ($job->group->name ?? '-') . ' · ' . $job->plan_date->format('d M Y') . ' (Greasing Old)';
    $jobUrl = $job->isWeekly() ? \App\Http\Controllers\GreasingScheduleController::panelUrl($job) : route('greasings.execute', $job);
@endphp

<article class="card p-4 sm:p-5">
    <div class="flex items-start justify-between gap-3">
        <div class="min-w-0">
            {{-- Older findings may have no machine or area recorded; show what exists. --}}
            <h3 class="font-semibold text-text">{{ collect([$finding->machine->machine_number ?? null, $finding->finding_area])->filter()->implode(' · ') ?: 'Machine not recorded' }}</h3>
            <p class="mt-1 text-sm text-text">{{ $finding->finding }}</p>
            @if ($showJob)
                <p class="mt-1 text-xs text-text-muted">
                    Found {{ $finding->created_at?->format('d M Y') }} in
                    @if ($canEdit)
                        <a href="{{ $jobUrl }}" class="font-medium text-primary underline underline-offset-2 hover:text-primary-hover">{{ $jobLabel }}</a>
                    @else
                        {{ $jobLabel }}
                    @endif
                </p>
            @endif
        </div>
        <x-ui.badge :tone="$done ? 'success' : 'warning'" class="shrink-0">{{ $finding->status }}</x-ui.badge>
    </div>

    @if ($finding->action || $finding->action_date)
        <dl class="mt-3 grid grid-cols-2 gap-3 text-sm">
            <div>
                <dt class="text-xs text-text-muted">Action</dt>
                <dd class="text-text">{{ $finding->action ?? '-' }}</dd>
            </div>
            <div>
                <dt class="text-xs text-text-muted">Action date</dt>
                <dd class="text-text">{{ $finding->action_date ? $finding->action_date->format('d M Y') : '-' }}</dd>
            </div>
        </dl>
    @endif

    @if ($canEdit)
        <div class="mt-4 flex flex-col gap-2 border-t border-border pt-4 sm:flex-row sm:items-end">
            <form action="{{ route('greasings.findings.update', [$job, $finding]) }}" method="POST" class="flex flex-1 flex-col gap-2 sm:flex-row sm:items-end">
                @csrf
                @method('PATCH')
                <div class="grid flex-1 gap-1.5">
                    <label for="finding-action-{{ $finding->id }}" class="text-xs font-medium text-text-muted">Action taken (saving marks this finding COMPLETED)</label>
                    <input id="finding-action-{{ $finding->id }}" type="text" name="action" value="{{ $finding->action }}" required maxlength="2000" class="input lg:min-h-9">
                </div>
                <x-ui.button type="submit" variant="outline" class="lg:min-h-9">Save</x-ui.button>
            </form>

            @if ($canDelete)
                <form action="{{ route('greasings.findings.destroy', [$job, $finding]) }}" method="POST"
                    onsubmit="return confirm('Delete this finding? This cannot be undone.')">
                    @csrf
                    @method('DELETE')
                    <x-ui.button type="submit" variant="ghost" class="w-full text-danger hover:bg-danger-light hover:text-danger-hover sm:w-auto lg:min-h-9">Delete</x-ui.button>
                </form>
            @endif
        </div>
    @endif
</article>
