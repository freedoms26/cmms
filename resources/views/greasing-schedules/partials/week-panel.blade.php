{{--
    Week panel of the Greasing grid: one job (group + ISO week). Opened by ?job= on the grid.
    $panelCanWork (Greasing::isAccessibleBy, not SUPERVISOR) decides between the forms and a
    read-only view. Closing it drops job/part from the URL so a refresh shows the bare grid.
    Params: job, panelCanWork, panelPart, panelMachines, canManage.
--}}
@php
    $user = auth()->user();
    $isDone = in_array($job->status, \App\Models\Greasing::DONE_STATUSES, true);
    $doneCount = $job->items->where('is_done', true)->count();
    $openFindings = $job->findings->where('status', '!=', 'COMPLETED')->count();
    $area = $job->group?->area;
    $canStart = $panelCanWork && $user->isPic() && ! $isDone && ! $job->start_time;
@endphp

<x-ui.modal id="week-panel" size="lg"
    :title="($job->group->name ?? '-') . ' · week ' . $job->week"
    :description="$job->plan_date->format('D d M') . ' to ' . $job->due_date->format('D d M Y') . '. ' . $doneCount . ' of ' . $job->items->count() . ' parts done.'">

    <div class="mt-4 space-y-5">
        @if ($errors->has('items.*') || $errors->has('job_remarks'))
            <x-ui.alert tone="danger" title="Checklist not saved">{{ $errors->first('items.*') ?: $errors->first('job_remarks') }}</x-ui.alert>
        @endif
        @if ($errors->hasAny(['machine_id', 'finding_area', 'remarks', 'action', 'started_at']))
            <x-ui.alert tone="danger" title="Not saved">{{ $errors->first() }}</x-ui.alert>
        @endif

        {{-- Who, status, start --}}
        <dl class="grid grid-cols-2 gap-x-4 gap-y-3 rounded-control bg-surface-sunken p-3 text-sm">
            <div>
                <dt class="text-xs text-text-muted">Status</dt>
                <dd class="mt-1">@include('greasings.partials.status-badge', ['status' => $job->status])</dd>
            </div>
            <div>
                <dt class="text-xs text-text-muted">Started</dt>
                <dd class="mt-1 font-medium text-text">{{ $job->start_time ? $job->start_time->format('d M Y H:i') : 'Not started' }}</dd>
            </div>
            <div class="col-span-2">
                @if ($canManage && $area && $panelCanWork)
                    <dt class="mb-1 text-xs text-text-muted">PIC this week</dt>
                    <dd>@include('partials.assign-pic-select', ['id' => 'panel-pic', 'recordId' => $job->id, 'label' => ($job->group->name ?? 'group') . ' week ' . $job->week, 'pics' => \App\Models\User::where('role', \App\Models\User::ROLE_PIC)->where('area_id', $area->id)->orderBy('name')->get(), 'current' => $job->pic])</dd>
                @else
                    <dt class="text-xs text-text-muted">PIC this week</dt>
                    <dd class="mt-1 font-medium text-text">{{ $job->pic ? \Illuminate\Support\Str::title(strtolower($job->pic)) : 'Not assigned' }}</dd>
                @endif
            </div>
        </dl>

        @if ($canStart)
            <form method="POST" action="{{ route('greasings.start', $job) }}" class="flex flex-col gap-2 sm:flex-row sm:items-end">
                @csrf
                <x-ui.field label="Start date & time" for="panel-start" class="flex-1">
                    <input id="panel-start" type="datetime-local" name="started_at" required class="input lg:min-h-9"
                        value="{{ now()->format('Y-m-d\TH:i') }}">
                </x-ui.field>
                <x-ui.button type="submit" class="lg:min-h-9">START</x-ui.button>
            </form>
        @endif

        @if ($job->items->isNotEmpty())
            <x-ui.progress :value="$doneCount" :max="$job->items->count()" :label="$doneCount . ' of ' . $job->items->count() . ' parts done'" />
        @endif

        {{-- Checklist --}}
        <section aria-labelledby="panel-checklist-heading" class="space-y-3">
            <h3 id="panel-checklist-heading" class="text-base font-semibold text-text">Checklist</h3>

            @if ($job->items->isEmpty())
                <x-ui.empty-state title="This week has no part to grease."
                    description="Its parts were taken off the plan. A coordinator can add them back with Edit plan." />
            @elseif ($panelCanWork)
                <form id="checklist-form" action="{{ route('greasing-schedules.execute.store', $job) }}" method="POST" class="space-y-4">
                    @csrf

                    <div class="flex flex-wrap items-end gap-2 rounded-control bg-surface-sunken p-3">
                        <div class="grid gap-1.5">
                            <label for="fill-all-date" class="text-xs font-medium text-text-muted">Date for every part</label>
                            <input id="fill-all-date" type="date" value="{{ now()->toDateString() }}" class="input lg:min-h-9">
                        </div>
                        <x-ui.button variant="outline" id="fill-all" class="lg:min-h-9">Tick all parts with this date</x-ui.button>
                    </div>

                    @foreach ($job->items->groupBy('machine_type') as $type => $items)
                        <fieldset class="space-y-2">
                            <legend class="mb-2 text-sm font-semibold text-text">{{ $type }}</legend>
                            @foreach ($items as $item)
                                @php
                                    $checked = (bool) old("items.{$item->id}.done", $item->is_done);
                                    $date = old("items.{$item->id}.action_date", $item->action_date?->format('Y-m-d'));
                                    $dateError = $errors->first("items.{$item->id}.action_date");
                                    $picked = $panelPart && $item->greasing_point_id === $panelPart;
                                @endphp
                                <div @if ($picked) data-picked-part @endif @class([
                                    'checklist-item grid gap-3 rounded-control border p-3 sm:grid-cols-[1fr_auto] sm:items-center',
                                    'bg-success-light/40' => $checked,
                                    'border-danger' => $dateError,
                                    'border-primary ring-2 ring-primary/40' => $picked && ! $dateError,
                                    'border-border' => ! $picked && ! $dateError,
                                ])>
                                    <label class="flex min-h-11 cursor-pointer items-start gap-3">
                                        <input type="hidden" name="items[{{ $item->id }}][done]" value="0">
                                        <input type="checkbox" name="items[{{ $item->id }}][done]" value="1" @checked($checked)
                                            class="checklist-done mt-0.5 size-5 shrink-0 cursor-pointer accent-success"
                                            data-date="item-date-{{ $item->id }}">
                                        <span class="min-w-0">
                                            <span class="block font-medium text-text">{{ $item->part_name }}</span>
                                            <span class="block text-xs text-text-muted">
                                                {{ collect([$item->amount ? $item->amount . ' gr' : null, $item->method, $item->lubricant_type])->filter()->implode(' · ') ?: 'No amount or lubricant recorded' }}
                                            </span>
                                        </span>
                                    </label>
                                    <div class="grid gap-1 sm:w-44">
                                        <label for="item-date-{{ $item->id }}" class="text-xs text-text-muted">Action date</label>
                                        <input id="item-date-{{ $item->id }}" type="date" name="items[{{ $item->id }}][action_date]" value="{{ $date }}"
                                            class="input lg:min-h-9" @if ($dateError) aria-invalid="true" aria-describedby="item-date-{{ $item->id }}-error" @endif>
                                        @if ($dateError)
                                            <p id="item-date-{{ $item->id }}-error" class="form-error">{{ $dateError }}</p>
                                        @endif
                                    </div>
                                </div>
                            @endforeach
                        </fieldset>
                    @endforeach

                    <x-ui.field label="Remarks" for="job-remarks" error="job_remarks">
                        <textarea id="job-remarks" name="job_remarks" rows="2" maxlength="2000" class="textarea">{{ old('job_remarks', $job->remarks) }}</textarea>
                    </x-ui.field>

                    <div class="flex justify-end">
                        <x-ui.button type="submit" class="w-full sm:w-auto">Save checklist</x-ui.button>
                    </div>
                </form>
            @else
                {{-- Read-only: another PIC's week, or a SUPERVISOR. --}}
                <p class="text-sm text-text-muted">Only the PIC of this week, the area coordinator, or an admin can fill in this checklist.</p>
                <ul class="divide-y divide-border rounded-control border border-border">
                    @foreach ($job->items as $item)
                        <li @class(['flex items-center justify-between gap-3 px-3 py-2', 'bg-primary-light' => $panelPart && $item->greasing_point_id === $panelPart])>
                            <span class="min-w-0">
                                <span class="block font-medium text-text">{{ $item->part_name }}</span>
                                <span class="block text-xs text-text-muted">{{ $item->machine_type }}</span>
                            </span>
                            <span @class(['shrink-0 text-sm', 'font-semibold text-success-hover' => $item->is_done, 'text-text-muted' => ! $item->is_done])>
                                {{ $item->is_done ? 'Done ' . $item->action_date?->format('d M') : 'Not done' }}
                            </span>
                        </li>
                    @endforeach
                </ul>
                @if ($job->remarks)
                    <p class="text-sm text-text"><span class="text-text-muted">Remarks:</span> {{ $job->remarks }}</p>
                @endif
            @endif
        </section>

        {{-- Findings --}}
        <section aria-labelledby="panel-findings-heading" class="space-y-3 border-t border-border pt-5">
            <div class="flex flex-wrap items-baseline justify-between gap-2">
                <h3 id="panel-findings-heading" class="text-base font-semibold text-text">Findings ({{ $job->findings->count() }})</h3>
                @if ($openFindings > 0)
                    <p class="text-sm font-medium text-warning-text">{{ $openFindings }} still open</p>
                @endif
            </div>

            @if ($panelCanWork)
                <form action="{{ route('greasings.findings.store', $job) }}" method="POST" class="space-y-3 rounded-control border border-border p-3">
                    @csrf
                    <div class="grid gap-3 sm:grid-cols-2">
                        {{-- Typed, with this group's machines as suggestions; the server also accepts any machine of the area. --}}
                        <x-ui.field label="Machine number" for="finding_machine" error="machine_number" required>
                            <input id="finding_machine" type="text" name="machine_number" required maxlength="255" value="{{ old('machine_number') }}"
                                list="finding-machines" autocomplete="off" placeholder="Type or pick a machine" class="input">
                            <datalist id="finding-machines">
                                @foreach ($panelMachines as $machine)
                                    <option value="{{ $machine->machine_number }}">
                                @endforeach
                            </datalist>
                        </x-ui.field>
                        <x-ui.field label="Finding area" for="finding_area" required>
                            <input id="finding_area" type="text" name="finding_area" required maxlength="255" value="{{ old('finding_area') }}"
                                list="finding-area-parts" placeholder="Part, e.g. {{ $job->items->first()->part_name ?? 'Mainshaft' }}" class="input">
                            <datalist id="finding-area-parts">
                                @foreach ($job->items->pluck('part_name')->unique() as $part)
                                    <option value="{{ $part }}">
                                @endforeach
                            </datalist>
                        </x-ui.field>
                    </div>
                    <x-ui.field label="What is wrong" for="finding_remarks" required>
                        <textarea id="finding_remarks" name="remarks" required maxlength="1000" rows="2" placeholder="What is wrong and where" class="textarea">{{ old('remarks') }}</textarea>
                    </x-ui.field>
                    <div class="flex justify-end">
                        <x-ui.button type="submit" variant="success" class="w-full sm:w-auto">Add finding</x-ui.button>
                    </div>
                </form>
            @endif

            @forelse ($job->findings as $finding)
                @include('greasing-findings.partials.finding-card', ['finding' => $finding, 'showJob' => false, 'canEdit' => $panelCanWork])
            @empty
                <p class="text-sm text-text-muted">No finding recorded for this week.</p>
            @endforelse
        </section>

        <div class="flex justify-end border-t border-border pt-4">
            <x-ui.button variant="ghost" id="week-panel-close">Close</x-ui.button>
        </div>
    </div>
</x-ui.modal>

<script>
    (function () {
        const panel = document.getElementById('week-panel');
        const show = () => { panel.classList.remove('hidden'); panel.classList.add('flex'); };
        const hide = () => { panel.classList.add('hidden'); panel.classList.remove('flex'); };

        // Closing (button, backdrop, or Escape in x-ui.modal) drops job/part from the URL.
        new MutationObserver(function () {
            if (!panel.classList.contains('hidden')) return;
            const url = new URL(window.location.href);
            url.searchParams.delete('job');
            url.searchParams.delete('part');
            history.replaceState(null, '', url);
        }).observe(panel, { attributes: true, attributeFilter: ['class'] });

        document.getElementById('week-panel-close').addEventListener('click', hide);
        panel.addEventListener('click', (e) => { if (e.target === panel) hide(); });

        const form = document.getElementById('checklist-form');
        if (form) {
            // Ticking a part with no date fills in the date above (today by default); it stays editable.
            // Unticking clears it again, unless the date was typed by hand.
            form.addEventListener('change', function (e) {
                const box = e.target.closest('.checklist-done');
                if (!box) return;
                const date = document.getElementById(box.dataset.date);
                if (box.checked && !date.value) {
                    date.value = document.getElementById('fill-all-date').value;
                    date.dataset.autofilled = date.value;
                } else if (!box.checked && date.value === date.dataset.autofilled) {
                    date.value = '';
                    delete date.dataset.autofilled;
                }
                box.closest('.checklist-item').classList.toggle('bg-success-light/40', box.checked);
            });

            document.getElementById('fill-all').addEventListener('click', function () {
                const value = document.getElementById('fill-all-date').value;
                form.querySelectorAll('.checklist-done').forEach(function (box) {
                    box.checked = true;
                    document.getElementById(box.dataset.date).value = value;
                    box.closest('.checklist-item').classList.add('bg-success-light/40');
                });
            });
        }

        show();
        panel.querySelector('[data-picked-part]')?.scrollIntoView({ block: 'center' });
    })();
</script>
