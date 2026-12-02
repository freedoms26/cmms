@extends('layouts.app')

@php
    $hideSidebar = true;
    $hideTopbar = true;
    $fullWidth = true;
    $contentMaxWidth = 'max-w-4xl';
@endphp

@section('title', 'Oil Audit History')

@section('content')
    @php
        $latestColors = $latestAudit?->conditionColor();
        // Bar height grows with severity, so the strip reads as a trend even without colour.
        $barHeights = [
            'OKE' => 'h-7',
            'PANTAU' => 'h-10',
            'OLI_KERUH' => 'h-12',
            'HAMPIR_GARIS' => 'h-14',
            'GLASS_BUREM' => 'h-16',
            'PAS_GARIS' => 'h-18',
            'KRITIS' => 'h-20',
        ];
        $canDeleteFollowUp = auth()->user()->isAdmin() || auth()->user()->isKoordinator();
        $viewOnly = auth()->user()->isSupervisor();
    @endphp

    <div class="space-y-5">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <x-ui.button variant="ghost" href="{{ $backUrl }}" class="-ml-2">{{ $backLabel }}</x-ui.button>
            <x-brand-logo :framed="false" class="h-6 w-auto" aria-hidden="true" />
        </div>

        @if (session('success'))
            <x-ui.alert tone="success">{{ session('success') }}</x-ui.alert>
        @endif
        @if (session('warning'))
            <x-ui.alert tone="warning">{{ session('warning') }}</x-ui.alert>
        @endif

        <section class="card overflow-hidden">
            <div class="flex flex-col gap-4 border-b border-border p-5 sm:flex-row sm:items-start sm:justify-between sm:p-6">
                <div>
                    <p class="text-sm font-medium text-text-muted">Oil audit history</p>
                    <h1 class="mt-1 font-signage text-4xl font-semibold leading-none text-text">{{ $machine->machine_number }}</h1>
                    <p class="mt-2 text-sm text-text-muted">{{ $machine->machine_type }} · {{ $machine->area }}@if ($machine->description) · {{ $machine->description }}@endif</p>
                </div>
                @if ($latestAudit)
                    <div class="w-full rounded-card px-4 py-3 text-center sm:w-auto {{ $latestColors['badge'] }}">
                        <p class="text-xs font-medium opacity-90">Latest condition</p>
                        <p class="mt-0.5 text-lg font-bold">{{ $latestAudit->conditionLabel() }}</p>
                    </div>
                @else
                    <div class="w-full rounded-card bg-surface-muted px-4 py-3 text-center text-text-muted sm:w-auto">
                        <p class="text-xs">Latest condition</p>
                        <p class="mt-0.5 text-lg font-bold text-text">No audit yet</p>
                    </div>
                @endif
            </div>

            <div class="p-5 sm:p-6">
                <div class="mb-3 flex items-start justify-between gap-3">
                    <div>
                        <h2 class="text-sm font-semibold text-text">Condition over time</h2>
                        <p class="mt-0.5 text-xs text-text-muted">Oldest check on the left, newest on the right. The taller the bar, the worse the condition.</p>
                    </div>
                    <span class="shrink-0 text-xs font-medium text-text-muted">{{ $machine->oilAudits()->count() }} audit</span>
                </div>

                @if ($recentAudits->isNotEmpty())
                    <div class="overflow-x-auto pb-2">
                        <ol class="flex min-w-[320px] items-end justify-end gap-1.5 border-b border-border pt-4 sm:min-w-[520px]" aria-label="Oil condition over time">
                            @foreach ($recentAudits as $audit)
                                @php($colors = $audit->conditionColor())
                                {{-- max-w keeps bars slim when there are only a few audits; newest stays on the right. --}}
                                <li class="group flex min-w-0 max-w-14 flex-1 flex-col items-center justify-end">
                                    <span class="mb-2 hidden rounded-control bg-neutral-900 px-2 py-1 text-[11px] font-semibold text-white group-hover:block" aria-hidden="true">{{ $audit->conditionLabel() }}</span>
                                    <div class="min-h-7 w-full rounded-t-lg {{ $barHeights[$audit->condition] ?? 'h-7' }} {{ $colors['bar'] }}" title="{{ $audit->conditionLabel() }}" aria-hidden="true"></div>
                                    <p class="mt-2 whitespace-nowrap text-[11px] text-text-muted">{{ $audit->audited_at->format('d M') }}<span class="sr-only">: {{ $audit->conditionLabel() }}</span></p>
                                </li>
                            @endforeach
                        </ol>
                    </div>
                @else
                    <x-ui.empty-state title="No oil audit history for this machine yet." description="History fills up every time this machine is scanned in Oil Audit." />
                @endif
            </div>
        </section>

        <section aria-labelledby="detail-heading">
            <div class="mb-4">
                <h2 id="detail-heading" class="font-signage text-2xl font-semibold text-text">Check detail</h2>
                <p class="mt-1 text-sm text-text-muted">Conditions that need an action are called out so none is missed.</p>
            </div>

            {{-- Timeline: the dot repeats the condition colour; the badge says it in words. --}}
            <div class="relative ml-2 border-l-2 border-border pl-6 sm:ml-3" data-infinite-list="audits">
                @forelse ($audits as $audit)
                    @php($colors = $audit->conditionColor())
                    <article class="relative mb-4">
                        <span class="absolute -left-[33px] top-5 h-4 w-4 rounded-full border-2 border-surface {{ $colors['dot'] }}" aria-hidden="true"></span>
                        <div class="card p-4 sm:p-5">
                            <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                                <div>
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="rounded-full px-2.5 py-1 text-xs font-bold {{ $colors['badge'] }}">{{ $audit->conditionLabel() }}</span>
                                        <time class="text-sm font-semibold text-text">{{ $audit->audited_at->format('d M Y, H:i') }}</time>
                                    </div>
                                    <p class="mt-2 text-sm text-text-muted">Checked by <span class="font-semibold text-text">{{ $audit->audited_by_name }}</span></p>
                                    @if ($audit->canEditConditionBy(auth()->user()))
                                        @php($removingConditions = collect(array_keys(\App\Models\OilAudit::CONDITION_LABELS))->filter(fn ($c) => $audit->conditionChangeRemovesFollowUp($c))->values())
                                        <details class="mt-3 text-sm" @if ($errors->has('condition') && (int) old('_condition_audit') === $audit->id) open @endif>
                                            <summary class="btn btn-outline btn-sm inline-flex min-h-11 cursor-pointer lg:min-h-9">Edit finding</summary>
                                            <form method="POST" action="{{ route('oil-audits.condition.update', $audit) }}"
                                                class="mt-3 flex flex-col gap-3 rounded-control border border-border bg-surface p-3 sm:flex-row sm:items-end"
                                                data-removes='@json($removingConditions)'
                                                onsubmit="return !JSON.parse(this.dataset.removes).includes(this.elements.condition.value) || confirm('This condition has no use for the saved follow-up. Save the change and delete the follow-up?')">
                                                @csrf
                                                @method('PUT')
                                                <input type="hidden" name="_condition_audit" value="{{ $audit->id }}">
                                                <label class="grid min-w-0 flex-1 gap-1.5">
                                                    <span class="text-xs font-semibold text-text">Condition</span>
                                                    <select name="condition" class="select" required>
                                                        @foreach (\App\Models\OilAudit::CONDITION_LABELS as $key => $label)
                                                            <option value="{{ $key }}" @selected($audit->condition === $key)>{{ $label }}</option>
                                                        @endforeach
                                                    </select>
                                                    @if ($errors->has('condition') && (int) old('_condition_audit') === $audit->id)
                                                        <span class="form-error">{{ $errors->first('condition') }}</span>
                                                    @endif
                                                </label>
                                                <button type="submit" class="btn btn-primary min-h-11">Save condition</button>
                                            </form>
                                        </details>
                                    @endif
                                </div>
                                <div class="flex flex-wrap items-center gap-2 sm:justify-end">
                                    @if ($audit->followUp?->gearbox_problem === 'YES')
                                        <x-ui.badge tone="info">Gearbox problem</x-ui.badge>
                                    @endif
                                    @if ($audit->condition === 'PANTAU' && $audit->followUp)
                                        <x-ui.badge tone="success">Action recorded</x-ui.badge>
                                    @elseif (! $audit->needsFollowUp())
                                        <x-ui.badge>No follow-up needed</x-ui.badge>
                                    @elseif ($audit->followUp)
                                        <x-ui.badge tone="success">Follow-up done</x-ui.badge>
                                    @else
                                        <x-ui.badge tone="warning">PIC action needed</x-ui.badge>
                                    @endif
                                </div>
                            </div>

                            @if ($audit->canReceiveAction())
                                @php($fu = $audit->followUp)
                                @php($fuIsOld = old('_followup_audit') !== null && (int) old('_followup_audit') === $audit->id)

                                @if ($fu)
                                    <div class="mt-4 rounded-control border border-success/30 bg-success-light p-4" data-followup-view="{{ $audit->id }}">
                                        @if ($audit->condition === 'PANTAU')
                                            <ul class="mb-3 flex flex-wrap gap-2 text-sm font-semibold text-text">
                                                @if ($fu->refill_oil)
                                                    <li class="rounded-control border border-success/30 bg-surface px-2.5 py-1">Oil refilled</li>
                                                @endif
                                                @if ($fu->full_check)
                                                    <li class="rounded-control border border-success/30 bg-surface px-2.5 py-1">Full check</li>
                                                @endif
                                            </ul>
                                        @endif
                                        @if ($fu->full_check)
                                        <div class="grid gap-4 text-sm sm:grid-cols-2">
                                            <div>
                                                <p class="text-xs font-semibold text-success-hover">Problem &amp; finding</p>
                                                <ul class="mt-2 space-y-2">
                                                    @forelse ($fu->problems as $problem)
                                                        <li class="font-medium text-text">
                                                            {{ $problem->problem }}
                                                            @if ($problem->findings->isNotEmpty())
                                                                <ul class="mt-1 list-disc space-y-0.5 pl-5 text-sm font-normal text-text-muted">
                                                                    @foreach ($problem->findings as $finding)
                                                                        <li>{{ $finding->finding }}</li>
                                                                    @endforeach
                                                                </ul>
                                                            @endif
                                                        </li>
                                                    @empty
                                                        <li class="font-medium text-text">{{ $fu->problem }}</li>
                                                    @endforelse
                                                </ul>
                                            </div>
                                            <div>
                                                <p class="text-xs font-semibold text-success-hover">Tindakan dilakukan</p>
                                                <p class="mt-1 whitespace-pre-line text-text">{{ $fu->action_taken }}</p>
                                            </div>
                                        </div>
                                        @endif
                                        <div class="mt-3 flex flex-wrap items-center justify-between gap-2 border-t border-success/20 pt-3">
                                            <p class="text-sm text-text-muted">Followed up by <span class="font-semibold text-text">{{ $fu->pic_name }}</span> · {{ $fu->actioned_at->format('d M Y, H:i') }}</p>
                                            <div class="flex flex-wrap gap-2">
                                                @unless ($viewOnly)
                                                    <button type="button" class="js-followup-edit-toggle btn btn-outline btn-sm min-h-11 lg:min-h-9" data-target="{{ $audit->id }}">Edit follow-up</button>
                                                @endunless
                                                @if ($canDeleteFollowUp)
                                                    <form method="POST" action="{{ route('oil-audits.follow-up.destroy', $audit) }}" onsubmit="return confirm('Delete this follow-up along with all of its problems and findings?');">
                                                        @csrf
                                                        @method('DELETE')
                                                        <button class="btn btn-ghost btn-sm min-h-11 text-danger hover:bg-danger-light hover:text-danger-hover lg:min-h-9">Delete</button>
                                                    </form>
                                                @endif
                                            </div>
                                        </div>
                                    </div>

                                    <form method="POST" action="{{ route('oil-audits.follow-up.update', $audit) }}" class="js-followup-form mt-4 rounded-control border border-warning/40 bg-warning-light p-4" data-followup-form="{{ $audit->id }}" {{ $fuIsOld && ! $viewOnly ? '' : 'hidden' }}>
                                        @csrf
                                        @method('PUT')
                                        @include('oil-audits.partials.follow-up-fields', ['mode' => 'edit'])
                                    </form>
                                @else
                                    <form method="POST" action="{{ route('oil-audits.follow-up.store', $audit) }}" @class(['js-followup-form mt-4 rounded-control border border-warning/40 bg-warning-light p-4', 'pointer-events-none opacity-50 grayscale' => $viewOnly]) data-followup-form="{{ $audit->id }}">
                                        @csrf
                                        <fieldset @disabled($viewOnly) class="min-w-0">
                                            @include('oil-audits.partials.follow-up-fields', ['mode' => 'create'])
                                        </fieldset>
                                    </form>
                                    @if ($canDeleteFollowUp)
                                        <form id="delete-audit-{{ $audit->id }}" method="POST" action="{{ route('oil-audits.destroy', $audit) }}" hidden>
                                            @csrf
                                            @method('DELETE')
                                        </form>
                                    @endif
                                @endif
                            @endif
                        </div>
                    </article>
                @empty
                    <x-ui.empty-state title="No oil audit for this machine yet." description="The first audit shows up here once the machine is scanned in Oil Audit." />
                @endforelse
            </div>

            <div class="mt-5"><x-infinite-scroll :paginator="$audits" key="audits" /></div>
        </section>
    </div>

    @include('oil-audits.partials.follow-up-scripts')
@endsection
