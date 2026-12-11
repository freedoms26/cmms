{{-- Two versions of the same prediction. Plain links, so each has its own URL. --}}
@php
    $versions = [
        'statistical' => ['Statistical', route('maintenance-intelligence.problem-predictor')],
        'ml' => ['Machine learning', route('maintenance-intelligence.problem-predictor.ml')],
    ];
@endphp

<nav aria-label="Prediction version" class="mt-4 flex flex-wrap items-center gap-2">
    <span class="text-sm text-text-muted">Version</span>
    @foreach ($versions as $key => [$label, $url])
        <a href="{{ $url }}" @if ($version === $key) aria-current="page" @endif
           @class([
               'inline-flex min-h-11 items-center rounded-control border px-4 text-sm font-semibold',
               'border-primary bg-primary-light text-primary' => $version === $key,
               'border-border-strong bg-surface text-text-muted hover:text-text' => $version !== $key,
           ])>{{ $label }}</a>
    @endforeach
</nav>
