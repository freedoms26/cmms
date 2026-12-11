@extends('layouts.app')

@php
    $hideSidebar = true;
    $hideTopbar = true;
    $fullWidth = true;
    $contentMaxWidth = 'max-w-[110rem]';

    $date = fn ($v) => $v ? \Illuminate\Support\Carbon::parse($v)->format('d-m-Y') : null;
@endphp

@section('content')
<div class="space-y-6">

    <div class="card p-5 sm:p-6">
        <a href="{{ route('maintenance-intelligence.index') }}" class="btn btn-ghost -ml-2 mb-3 min-h-11">Maintenance Intelligence Center</a>

        <x-ui.page-header title="AI Machine Problem Predictor" class="!mb-0"
            description="Ranks the Problem and Finding pairs each machine is most likely to record at its next PM.">
            <x-slot:actions>
                <form method="POST" action="{{ route('maintenance-intelligence.problem-predictor.run') }}"
                      x-data="{ busy: false }" x-on:submit="busy = true">
                    @csrf
                    <x-ui.button type="submit" x-bind:disabled="busy">
                        <span x-show="! busy">Run prediction</span>
                        <span x-show="busy" style="display: none" role="status">Calculating, please wait</span>
                    </x-ui.button>
                </form>
            </x-slot:actions>
        </x-ui.page-header>

        <p class="mt-4 max-w-prose text-sm text-text-muted">
            The numbers come from a statistical engine that counts finished PM results. No machine-learning model is trained yet.
            Machines of the same type get the same list unless one has its own Oil Audit follow-up.
            This page is not shown in Fill PM, so PICs record what they find without being steered.
        </p>

        @include('maintenance-intelligence._predictor-tabs', ['tab' => 'prediction'])
        @include('maintenance-intelligence._predictor-versions', ['version' => 'statistical'])

        @if (session('success'))<x-ui.alert tone="success" class="mt-4">{{ session('success') }}</x-ui.alert>@endif
        @if (session('error'))<x-ui.alert tone="danger" class="mt-4">{{ session('error') }}</x-ui.alert>@endif
    </div>

    @if (! $run)
        @if ($failedRun)
            <x-ui.empty-state tone="error" title="The last run failed"
                description="No prediction is stored yet. Check the application log, then run the prediction again." />
        @else
            <x-ui.empty-state title="No prediction yet"
                description="Press Run prediction. It reads finished PMs and Oil Audit follow-ups, then saves one ranked list per machine." />
        @endif
    @else
        @if ($failedRun)
            <x-ui.alert tone="warning">The last run failed. The list below is from the run of {{ $run->finished_at->format('d-m-Y H:i') }}.</x-ui.alert>
        @endif

        <div class="card p-5 sm:p-6">
            <p class="text-sm text-text">
                Saved {{ $run->finished_at->format('d-m-Y H:i') }}@if ($run->user) by {{ $run->user->name }}@endif, from {{ $run->history_pm_count }} finished PMs
                @if ($run->history_from) ({{ $date($run->history_from) }} to {{ $date($run->history_to) }})@endif.
                {{ $run->summary['sufficient'] }} of {{ $run->summary['machines'] }} machines have a list;
                {{ $run->summary['insufficient'] }} do not have enough data.
                <a href="#accuracy" class="link">How accurate is it?</a>
            </p>

            <form method="GET" class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
                <x-ui.field label="Area" for="area">
                    <select id="area" name="area" class="select">
                        <option value="">All areas</option>
                        @foreach ($areas as $area)<option @selected($filters['area'] === $area)>{{ $area }}</option>@endforeach
                    </select>
                </x-ui.field>
                <x-ui.field label="Machine type" for="machine_type">
                    <select id="machine_type" name="machine_type" class="select">
                        <option value="">All types</option>
                        @foreach ($machineTypes as $type)<option @selected($filters['machine_type'] === $type)>{{ $type }}</option>@endforeach
                    </select>
                </x-ui.field>
                <x-ui.field label="Machine number" for="machine">
                    <input id="machine" name="machine" value="{{ $filters['machine'] }}" class="input">
                </x-ui.field>
                <x-ui.field label="Show" for="show">
                    <select id="show" name="show" class="select">
                        @foreach (['predicted' => 'Machines with a list', 'evidence' => 'Machines with oil evidence', 'insufficient' => 'Not enough data', 'all' => 'All machines'] as $value => $label)
                            <option value="{{ $value }}" @selected($filters['show'] === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </x-ui.field>
                <div class="flex items-end gap-2">
                    <x-ui.button type="submit" class="flex-1">Filter</x-ui.button>
                    <x-ui.button variant="outline" href="{{ route('maintenance-intelligence.problem-predictor') }}">Reset</x-ui.button>
                </div>
            </form>
        </div>

        <section id="accuracy" class="card p-5 sm:p-6">
            <h2 class="text-lg font-semibold text-text">Accuracy</h2>

            <h3 class="mt-4 text-sm font-semibold text-text">Saved predictions against PMs finished later</h3>
            <p class="mt-1 text-sm text-text-muted">Each PM is compared with the newest run saved before its work started.</p>
            @if ($live['pms'] === 0)
                <x-ui.empty-state class="mt-3" title="No result yet"
                    description="A result appears after a PM that started later than a saved run is finished. Run the prediction before the next PMs begin." />
            @else
                <div class="mt-3">
                    @include('maintenance-intelligence._predictor-accuracy', ['rows' => $live['all'], 'caption' => $live['pms'].' PMs'])
                </div>
                @if ($live['with_evidence']['engine']['pms'] > 0)
                    <div class="mt-3">
                        @include('maintenance-intelligence._predictor-accuracy', ['rows' => $live['with_evidence'], 'caption' => 'Only PMs with oil evidence: '.$live['with_evidence']['engine']['pms'].' PMs'])
                    </div>
                @endif
            @endif
            @if ($live['without_snapshot'] > 0)
                <p class="mt-2 text-sm text-text-muted">{{ $live['without_snapshot'] }} finished PMs had no usable saved prediction and are not counted.</p>
            @endif

            @php $backtest = $run->backtest; @endphp
            <h3 class="mt-6 text-sm font-semibold text-text">Backtest on past PMs</h3>
            @if (($backtest['tested'] ?? 0) === 0)
                <p class="mt-1 text-sm text-text-muted">Not enough earlier PMs to test against yet.</p>
            @else
                <p class="mt-1 text-sm text-text-muted">
                    Each PM is predicted only from PMs completed before it started ({{ $date($backtest['test_from']) }} to {{ $date($backtest['test_to']) }}).
                    {{ $backtest['skipped'] }} early PMs are skipped for lack of data.
                    Picking 5 catalog problems at random would find about {{ number_format($backtest['random_recall'] * 100, 1) }}% of recorded problems.
                    Machine types without any finished PM are not covered by this test.
                </p>
                <div class="mt-3">
                    @include('maintenance-intelligence._predictor-accuracy', ['rows' => $backtest['all'], 'caption' => $backtest['tested'].' PMs'])
                </div>
                @if ($backtest['with_evidence']['engine']['pms'] > 0)
                    <p class="mt-2 text-sm text-text-muted">
                        Only {{ $backtest['with_evidence']['engine']['pms'] }} of the tested PMs had oil evidence beforehand, too few to judge whether it helps.
                    </p>
                @endif
            @endif
        </section>

        <section aria-labelledby="machines-title">
            <h2 id="machines-title" class="text-lg font-semibold text-text">Machines, nearest open PM first</h2>
            <p class="mt-1 text-sm text-text-muted">
                A base rate is how often that problem was recorded on finished PMs. It is not a tested probability for one machine.
                For a machine that already had a PM here, how often a repaired part fails again is not known yet.
            </p>

            @if ($machines->isEmpty())
                <x-ui.empty-state class="mt-3" title="No machine matches these filters" description="Change the filters or reset them.">
                    <x-ui.button variant="outline" href="{{ route('maintenance-intelligence.problem-predictor') }}">Reset filters</x-ui.button>
                </x-ui.empty-state>
            @else
                <div class="mt-3 grid gap-4 xl:grid-cols-2" data-infinite-list="machines">
                    @foreach ($machines as $machine)
                        @php
                            $rows = $predictions[$machine->machine_id] ?? collect();
                            $top = $rows->whereNotNull('engine_rank')->sortBy('engine_rank')->take(5);
                            $evidenceRows = $rows->filter(fn ($row) => ! empty($row->evidence))->sortBy('evidence_rank');
                        @endphp
                        <article class="card min-w-0 p-4 sm:p-5">
                            <header class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
                                <h3 class="font-signage text-xl font-semibold text-text">{{ $machine->machine_number }}</h3>
                                <p class="text-sm text-text-muted">
                                    @if ($machine->next_plan_date)
                                        Open PM planned {{ $date($machine->next_plan_date) }}
                                    @else
                                        No open PM scheduled
                                    @endif
                                </p>
                                <p class="w-full text-sm text-text-muted">{{ $machine->machine_type }}, {{ $machine->area }}. {{ $machine->type_pm_count }} finished PMs of this type.</p>
                            </header>

                            @if ($machine->status !== \App\Services\ProblemPredictor\PredictorEngine::SUFFICIENT)
                                <p class="mt-3 rounded-control bg-surface-sunken p-3 text-sm text-text-muted">
                                    Not enough data: fewer than {{ $run->parameters['min_sample'] }} finished PMs share this machine type's problem list. No number is shown.
                                </p>
                            @else
                                @if ($top->isNotEmpty() && $top->every(fn ($row) => $row->type_total === 0))
                                    <p class="mt-3 text-sm text-warning-text">No PM of this type is finished yet. This list is borrowed from other machine types and has not been tested.</p>
                                @endif
                                <ol class="mt-3 divide-y divide-border">
                                    @foreach ($top as $row)
                                        <li class="flex items-start justify-between gap-3 py-2">
                                            <div class="min-w-0">
                                                <p class="break-words text-sm font-medium text-text">{{ $row->problem }}: {{ $row->finding ?? 'finding not known yet' }}</p>
                                                <p class="text-xs text-text-muted">
                                                    @if ($row->type_total > 0)
                                                        Recorded on {{ $row->type_hits }} of {{ $row->type_total }} PMs of this type
                                                    @else
                                                        Recorded on {{ $row->pool_hits }} of {{ $row->pool_total }} PMs of other types
                                                    @endif
                                                </p>
                                            </div>
                                            <p class="shrink-0 text-right">
                                                <span class="block font-signage text-lg font-semibold tabular-nums text-text">{{ number_format($row->score * 100) }}%</span>
                                                <span class="block text-xs text-text-muted">base rate</span>
                                            </p>
                                        </li>
                                    @endforeach
                                </ol>
                            @endif

                            @if ($evidenceRows->isNotEmpty())
                                <div class="mt-3 rounded-control border border-warning/40 bg-warning-light p-3 text-sm text-warning-text">
                                    <h4 class="font-semibold">This machine has oil evidence</h4>
                                    <ul class="mt-1 space-y-1">
                                        @foreach ($evidenceRows as $row)
                                            <li class="break-words"><span class="font-semibold">{{ $row->problem }}</span>. {{ implode('. ', $row->evidence) }}.</li>
                                        @endforeach
                                    </ul>
                                    <p class="mt-1 text-xs">Not yet proven to improve the ranking, so the list above is left unchanged.</p>
                                </div>
                            @endif

                            @if (! empty($notes[$machine->machine_id]))
                                <div class="mt-3 text-xs text-text-muted">
                                    <h4 class="font-semibold text-text">Open on this machine now</h4>
                                    <ul class="mt-1 space-y-0.5">
                                        @foreach ($notes[$machine->machine_id] as $note)<li>{{ $note }}</li>@endforeach
                                    </ul>
                                </div>
                            @endif
                        </article>
                    @endforeach
                </div>
                <x-infinite-scroll :paginator="$machines" key="machines" class="mt-4" />
            @endif
        </section>
    @endif
</div>
@endsection
