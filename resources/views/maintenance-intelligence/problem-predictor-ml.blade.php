@extends('layouts.app')

@php
    $hideSidebar = true;
    $hideTopbar = true;
    $fullWidth = true;
    $contentMaxWidth = 'max-w-[110rem]';

    $date = fn ($v) => $v ? \Illuminate\Support\Carbon::parse($v)->format('d-m-Y') : null;
    $pct = fn ($v) => $v === null ? '-' : number_format($v * 100, 1).'%';
    $modelUrl = route('maintenance-intelligence.problem-predictor.model');
@endphp

@section('content')
<div class="space-y-6">

    <div class="card p-5 sm:p-6">
        <a href="{{ route('maintenance-intelligence.index') }}" class="btn btn-ghost -ml-2 mb-3 min-h-11">Maintenance Intelligence Center</a>

        <x-ui.page-header title="AI Machine Problem Predictor" class="!mb-0"
            description="Ranks the Problem and Finding pairs each machine is most likely to record at its next PM.">
        </x-ui.page-header>

        <p class="mt-4 max-w-prose text-sm text-text-muted">
            This version is a machine-learning model trained outside the app by a Python job. It only reads finished PM results and the records listed in the Dataset tab.
            Machines of the same type get similar lists unless one has its own Oil Audit follow-up.
            This page is not shown in Fill PM, so PICs record what they find without being steered.
        </p>

        @include('maintenance-intelligence._predictor-tabs', ['tab' => 'prediction'])
        @include('maintenance-intelligence._predictor-versions', ['version' => 'ml'])
    </div>

    @if (! $run)
        @if ($latest)
            <x-ui.empty-state title="The last training could not run"
                description="{{ $latest->reason }} It will be tried again at the next scheduled training. Data readiness is on the Model tab.">
                <x-ui.button variant="outline" href="{{ $modelUrl }}">Open the Model tab</x-ui.button>
            </x-ui.empty-state>
        @else
            <x-ui.empty-state title="No model has been trained yet"
                description="Training runs outside the app, on GitHub Actions, and posts its result here. The setup steps are in docs/ml-problem-predictor.md in the repository.">
                <x-ui.button variant="outline" href="{{ $modelUrl }}">Open the Model tab</x-ui.button>
            </x-ui.empty-state>
        @endif
    @else
        @php
            $checks = $run->gate['checks'];
            $passed = collect($checks)->where('passed', true)->count();
            $test = $run->metrics['test'];
        @endphp

        @if ($latest && $latest->id !== $run->id)
            <x-ui.alert tone="warning">The newest training could not run ({{ $latest->reason }}). The list below is from the training of {{ $run->created_at->format('d-m-Y H:i') }}.</x-ui.alert>
        @endif

        @if ($run->released)
            <x-ui.alert tone="success" title="Passed the release check">
                On the {{ $run->split['test']['pms'] }} test PMs the model found more of the recorded problems than plain frequency per machine type. <a href="{{ $modelUrl }}" class="link">See the checks</a>.
            </x-ui.alert>
        @else
            <x-ui.alert tone="warning" title="Not yet proven: treat this list as a draft">
                The model passed {{ $passed }} of {{ count($checks) }} release checks against plain frequency per machine type. Compare it with the Statistical version before relying on it.
                <a href="{{ $modelUrl }}" class="link">See the checks</a>.
            </x-ui.alert>
        @endif

        <section class="card p-5 sm:p-6" aria-labelledby="accuracy-title">
            <h2 id="accuracy-title" class="text-lg font-semibold text-text">How it did on PMs it had not seen</h2>
            <p class="mt-1 text-sm text-text-muted">
                Trained {{ $run->created_at->format('d-m-Y H:i') }} with {{ $run->champion }}, on {{ $run->split['train']['pms'] }} PMs from {{ $date($run->split['train']['from']) }} to {{ $date($run->split['train']['to']) }}.
                Tested on {{ $run->split['test']['pms'] }} later PMs ({{ $date($run->split['test']['from']) }} to {{ $date($run->split['test']['to']) }}), which were never used to train or to choose the model.
            </p>
            <div class="mt-3">
                @include('maintenance-intelligence._ml-metrics', ['metrics' => $test, 'caption' => 'Top 5 problems per PM, tested PMs only'])
            </div>
            <p class="mt-3 text-sm">
                <a href="{{ route('maintenance-intelligence.problem-predictor.model', ['view' => 'testing']) }}" class="link">Every tested PM, predicted against recorded</a>
                <span class="text-text-muted"> and </span>
                <a href="{{ route('maintenance-intelligence.problem-predictor.model', ['view' => 'training']) }}" class="link">the training data</a>.
            </p>
        </section>

        @php $waiting = collect($run->readiness)->where('eligible', false)->where('machines', '>', 0)->values(); @endphp
        @if ($waiting->isNotEmpty())
            <section class="card p-5 sm:p-6" aria-labelledby="waiting-title">
                <h2 id="waiting-title" class="text-base font-semibold text-text">Not predicted yet: collecting data</h2>
                <p class="mt-1 text-sm text-text-muted">A machine type is tested and predicted once {{ $waiting->first()['required'] }} of its PMs are finished.</p>
                <ul class="mt-2 grid gap-x-6 gap-y-1 text-sm sm:grid-cols-2 xl:grid-cols-3">
                    @foreach ($waiting as $row)
                        <li class="flex justify-between gap-3 border-b border-border py-1"><span>{{ $row['type'] }} <span class="text-text-muted">({{ $row['machines'] }} machines)</span></span><span class="tabular-nums text-text-muted">{{ $row['pm_count'] }} of {{ $row['required'] }} PMs</span></li>
                    @endforeach
                </ul>
            </section>
        @endif

        <section class="card p-5 sm:p-6" aria-labelledby="filter-title">
            <h2 id="filter-title" class="sr-only">Filter the machines</h2>
            <form method="GET" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <x-ui.field label="Machine type" for="machine_type">
                    <select id="machine_type" name="machine_type" class="select">
                        <option value="">All types</option>
                        @foreach ($machineTypes as $type)<option @selected($filters['machine_type'] === $type)>{{ $type }}</option>@endforeach
                    </select>
                </x-ui.field>
                <x-ui.field label="Machine number" for="machine">
                    <input id="machine" name="machine" value="{{ $filters['machine'] }}" class="input">
                </x-ui.field>
                <div class="flex items-end gap-2 lg:col-span-2">
                    <x-ui.button type="submit" class="flex-1 sm:flex-none">Filter</x-ui.button>
                    <x-ui.button variant="outline" href="{{ route('maintenance-intelligence.problem-predictor.ml') }}">Reset</x-ui.button>
                </div>
            </form>
        </section>

        <section aria-labelledby="machines-title">
            <h2 id="machines-title" class="text-lg font-semibold text-text">Machines, nearest open PM first</h2>
            <p class="mt-1 text-sm text-text-muted">
                The percentage is the model's estimate that the problem is recorded at the next PM. It is an estimate checked only on the test PMs above, not a guarantee for one machine.
            </p>

            @if ($machines->isEmpty())
                <x-ui.empty-state class="mt-3" title="No machine matches these filters" description="Change the filters or reset them.">
                    <x-ui.button variant="outline" href="{{ route('maintenance-intelligence.problem-predictor.ml') }}">Reset filters</x-ui.button>
                </x-ui.empty-state>
            @else
                <div class="mt-3 grid gap-4 xl:grid-cols-2" data-infinite-list="machines">
                    @foreach ($machines as $machine)
                        @php
                            $items = $top[$machine->machine_id] ?? collect();
                            $oil = $items->flatMap(fn ($i) => $i->oil_context ?? [])->unique()->values();
                        @endphp
                        <article class="card min-w-0 p-4 sm:p-5">
                            <header class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
                                <h3 class="font-signage text-xl font-semibold text-text">{{ $machine->machine_number }}</h3>
                                <p class="text-sm text-text-muted">
                                    @if ($machine->next_plan_date) Open PM planned {{ $date($machine->next_plan_date) }} @else No open PM scheduled @endif
                                </p>
                                <p class="w-full text-sm text-text-muted">{{ $machine->machine_type }}. {{ $machine->type_pm_count }} finished PMs of this type.</p>
                            </header>

                            <ol class="mt-3 divide-y divide-border">
                                @foreach ($items as $row)
                                    <li class="flex items-start justify-between gap-3 py-2">
                                        <div class="min-w-0">
                                            <p class="break-words text-sm font-medium text-text">{{ $row->problem }}: {{ $row->finding ?? 'finding not known yet' }}</p>
                                            <p class="text-xs text-text-muted">Recorded on {{ $row->type_hits }} of {{ $row->type_pm_count }} PMs of this type</p>
                                        </div>
                                        <p class="shrink-0 text-right">
                                            <span class="block font-signage text-lg font-semibold tabular-nums text-text">{{ number_format($row->probability * 100) }}%</span>
                                            <span class="block text-xs text-text-muted">model estimate</span>
                                        </p>
                                    </li>
                                @endforeach
                            </ol>

                            @if ($oil->isNotEmpty())
                                <div class="mt-3 rounded-control border border-warning/40 bg-warning-light p-3 text-sm text-warning-text">
                                    <h4 class="font-semibold">Oil audit follow-ups on this machine</h4>
                                    <ul class="mt-1 space-y-1">@foreach ($oil as $line)<li class="break-words">{{ $line }}</li>@endforeach</ul>
                                </div>
                            @endif

                            @if (! empty($notes[$machine->machine_id]))
                                <div class="mt-3 text-xs text-text-muted">
                                    <h4 class="font-semibold text-text">Open on this machine now</h4>
                                    <ul class="mt-1 space-y-0.5">@foreach ($notes[$machine->machine_id] as $note)<li>{{ $note }}</li>@endforeach</ul>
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
