@php
    $items = ['overview' => 'Overview', 'training' => 'Training data', 'testing' => 'Testing data'];
@endphp

<nav aria-label="Model sections" class="mt-4 flex flex-wrap items-center gap-2">
    @foreach ($items as $key => $label)
        <a href="{{ route('maintenance-intelligence.problem-predictor.model', ['view' => $key]) }}" @if ($view === $key) aria-current="page" @endif
           @class([
               'inline-flex min-h-11 items-center rounded-control border px-4 text-sm font-semibold',
               'border-primary bg-primary-light text-primary' => $view === $key,
               'border-border-strong bg-surface text-text-muted hover:text-text' => $view !== $key,
           ])>{{ $label }}</a>
    @endforeach
</nav>
