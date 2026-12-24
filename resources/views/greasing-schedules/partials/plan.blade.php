{{--
    The Greasing screen: the schedule greasing form on screen. One row per greasing point, one
    column per ISO week. Yellow is a planned week, as on the Excel form; green / red show that
    week's part done / overdue.
    Default mode: a coloured cell (or a week number) opens that week's job in the week panel.
    Edit plan (ADMIN / KOORDINATOR, ?edit=1): every cell is a submit button of
    #plan-toggle-form that adds or removes that week.
--}}
@php
    $states = \App\Support\GreasingGrid::STATES;
    $cellBase = \App\Support\GreasingGrid::CELL;
    $focus = \App\Support\GreasingGrid::FOCUS;
    $panelWeek = $panelJob?->week;
    $gridUrl = fn (array $extra = []) => route('greasing-schedules.index', array_filter(['year' => $year, 'group_id' => $planGroup?->id] + $extra));

    $months = \App\Support\GreasingGrid::months($year, $weeksInYear);
@endphp

@if (! $planGroup)
    <x-ui.empty-state title="No group to show."
        description="Your account has no group in its area yet. Ask an admin to set the area of your groups." />
@elseif ($points->isEmpty())
    <x-ui.empty-state :title="$planGroup->name . ' has no greasing point yet.'"
        :description="$canManage
            ? 'Import the schedule greasing Excel or add the parts one by one on Greasing Points.'
            : 'The plan appears here once a coordinator adds the parts of this group.'">
        @if ($canManage)
            <x-ui.button href="{{ route('greasing-points.index', ['group_id' => $planGroup->id]) }}">Open Greasing Points</x-ui.button>
        @endif
    </x-ui.empty-state>
@else
    <section id="plan-grid" class="card overflow-hidden" aria-labelledby="plan-grid-heading">
        <header class="flex flex-col gap-4 border-b border-border px-4 py-3 sm:px-5 lg:flex-row lg:items-start lg:justify-between">
            <div class="min-w-0 space-y-2">
                <h2 id="plan-grid-heading" class="font-signage text-xl font-semibold text-text">{{ $planGroup->name }} · {{ $year }}</h2>

                @if ($canManage && $planGroup->area_id)
                    <div class="grid max-w-xs gap-1">
                        <label for="group-pic" class="text-xs font-medium text-text-muted">Default PIC (new and open weeks)</label>
                        <select id="group-pic" data-group="{{ $planGroup->id }}" class="select lg:min-h-9">
                            <option value="">No default PIC</option>
                            @foreach ($groupPics as $pic)
                                <option value="{{ $pic->name }}" @selected($planGroup->greasing_pic === $pic->name)>{{ \Illuminate\Support\Str::title(strtolower($pic->name)) }}</option>
                            @endforeach
                        </select>
                        <span id="group-pic-status" class="min-h-4 text-xs text-text-muted" aria-live="polite"></span>
                    </div>
                @else
                    <p class="text-sm text-text-muted">PIC: <span class="font-medium text-text">{{ $planGroup->greasing_pic ? \Illuminate\Support\Str::title(strtolower($planGroup->greasing_pic)) : 'not set' }}</span></p>
                @endif
            </div>

            <div class="flex flex-col gap-3 lg:items-end">
                @if ($canManage)
                    @if ($editing)
                        <x-ui.button href="{{ $gridUrl() }}#plan-grid">Done editing</x-ui.button>
                    @else
                        <x-ui.button variant="outline" href="{{ $gridUrl(['edit' => 1]) }}#plan-grid">Edit plan</x-ui.button>
                    @endif
                @endif
                @include('greasing-schedules.partials.legend')
            </div>
        </header>

        @if ($editing)
            {{-- The mode has to be obvious: in it, a click changes the plan instead of opening the week. --}}
            <div class="border-b border-warning/40 bg-warning-light px-4 py-2.5 text-sm text-warning-text sm:px-5" role="status">
                <span class="font-semibold">Editing plan.</span> Select an empty week to add it, a yellow week to remove it. Weeks already done stay done.
            </div>
            <form id="plan-toggle-form" method="POST" action="{{ route('greasing-schedules.toggle-week') }}">
                @csrf
                <input type="hidden" name="year" value="{{ $year }}">
            </form>
        @else
            <p class="border-b border-border px-4 py-2 text-sm text-text-muted sm:px-5">Select a coloured week, or a week number, to open that week's checklist.</p>
        @endif

        {{-- The grid is wider than most screens: it scrolls on its own, the part column stays put. --}}
        <div id="plan-scroll" class="overflow-x-auto">
            <table class="w-max border-separate border-spacing-0 text-sm">
                <thead>
                    <tr>
                        <th scope="col" rowspan="2" class="sticky left-0 z-10 min-w-44 border-b border-r border-border bg-surface-sunken px-3 py-2 text-left align-bottom text-xs font-semibold text-text-muted sm:min-w-52">Part</th>
                        @foreach ($months as $month)
                            <th scope="colgroup" colspan="{{ $month['span'] }}" class="border-b border-l border-border bg-surface-sunken px-1 py-1 text-left text-xs font-semibold text-text-muted">{{ $month['label'] }}</th>
                        @endforeach
                    </tr>
                    <tr>
                        @for ($w = 1; $w <= $weeksInYear; $w++)
                            @php
                                $jobId = $jobsByWeek[$w] ?? null;
                            @endphp
                            <th scope="col" @if ($w === $currentWeek) aria-current="date" @endif @if ($w === $panelWeek) data-panel-week @endif
                                @class([
                                    'border-b border-border px-0 py-0.5 text-center text-xs tabular-nums',
                                    'bg-primary text-primary-contrast font-semibold' => $w === $currentWeek,
                                    'bg-surface-sunken text-text-muted font-medium' => $w !== $currentWeek,
                                ])>
                                @if ($jobId && ! $editing)
                                    <a href="{{ $gridUrl(['job' => $jobId]) }}" aria-label="Open week {{ $w }}"
                                        class="mx-auto grid min-h-8 min-w-7 cursor-pointer place-items-center rounded-sm underline decoration-dotted underline-offset-2 hover:bg-surface-muted hover:text-text active:bg-border {{ $focus }}">{{ $w }}</a>
                                @else
                                    <span class="grid min-h-8 place-items-center">{{ $w }}</span>
                                @endif
                            </th>
                        @endfor
                    </tr>
                </thead>
                <tbody>
                    @foreach ($points->groupBy('machine_type') as $type => $typePoints)
                        <tr>
                            <th scope="rowgroup" colspan="{{ $weeksInYear + 1 }}" class="border-b border-border bg-surface-muted px-3 py-1.5 text-left">
                                <span class="sticky left-3 inline-block font-semibold text-text">{{ $type }}</span>
                                @if ($typePoints->first()->machine_range)
                                    <span class="ml-2 text-xs font-normal text-text-muted">{{ \Illuminate\Support\Str::limit($typePoints->first()->machine_range, 90) }}</span>
                                @endif
                            </th>
                        </tr>
                        @foreach ($typePoints as $point)
                            @php
                                $planned = $point->weeks->pluck('week')->flip();
                            @endphp
                            <tr @class(['opacity-60' => ! $point->is_active])>
                                <th scope="row" class="sticky left-0 z-10 border-b border-r border-border bg-surface px-3 py-1.5 text-left font-normal">
                                    <span class="block font-medium text-text">{{ $point->part_name }}</span>
                                    <span class="block text-xs text-text-muted">
                                        Every {{ $point->interval_weeks }} wk{{ $point->amount ? ' · ' . $point->amount . ' gr' : '' }}{{ $point->method ? ' · ' . $point->method : '' }}{{ $point->lubricant_type ? ' · ' . $point->lubricant_type : '' }}
                                    </span>
                                    @unless ($point->is_active)
                                        <x-ui.badge tone="neutral" class="mt-1">Inactive</x-ui.badge>
                                    @endunless
                                </th>
                                @for ($w = 1; $w <= $weeksInYear; $w++)
                                    @php
                                        $itemState = $cells[$point->id][$w] ?? null;
                                        $state = $itemState ?? ($planned->has($w) ? 'planned' : null);
                                        $look = $state ? $states[$state] : null;
                                        $label = $point->part_name . ', week ' . $w . ': ' . ($look['text'] ?? 'not planned');
                                        $jobId = $itemState ? ($jobsByWeek[$w] ?? null) : null;
                                        $isOpenPart = $w === $panelWeek && $point->id === $panelPart;
                                    @endphp
                                    <td @class(['border-b border-border p-0.5 text-center', 'bg-primary-light' => $w === $currentWeek || $w === $panelWeek])>
                                        @if ($editing && $point->is_active)
                                            <button type="submit" form="plan-toggle-form" name="cell" value="{{ $point->id }}-{{ $w }}"
                                                aria-label="{{ $label }}. {{ $planned->has($w) ? 'Remove from plan' : 'Add to plan' }}"
                                                title="{{ $label }}"
                                                @class([
                                                    $cellBase, $focus, 'cursor-pointer',
                                                    $look['class'] ?? 'border border-border hover:border-border-strong hover:bg-surface-muted active:bg-border',
                                                    'hover:brightness-110 active:brightness-95' => $look,
                                                ])>
                                                <span aria-hidden="true">{{ $look['mark'] ?? '' }}</span>
                                            </button>
                                        @elseif ($jobId)
                                            <a href="{{ $gridUrl(['job' => $jobId, 'part' => $point->id]) }}"
                                                aria-label="{{ $label }}. Open week {{ $w }}" title="{{ $label }}"
                                                @class([$cellBase, $focus, 'cursor-pointer hover:brightness-110 active:brightness-95', $look['class'], 'ring-2 ring-offset-1 ring-text' => $isOpenPart])>
                                                <span aria-hidden="true">{{ $look['mark'] }}</span>
                                            </a>
                                        @else
                                            <span title="{{ $label }}" @class([$cellBase, 'mx-auto', $look['class'] ?? ''])>
                                                <span aria-hidden="true">{{ $look['mark'] ?? '' }}</span>
                                                @if ($look)
                                                    <span class="sr-only">{{ $label }}</span>
                                                @endif
                                            </span>
                                        @endif
                                    </td>
                                @endfor
                            </tr>
                        @endforeach
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>
@endif
