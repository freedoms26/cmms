{{-- Plain links, so each tab has its own URL and the back button works. --}}
@php
    $tabs = [
        'prediction' => ['Prediction', route('maintenance-intelligence.problem-predictor')],
        'dataset' => ['Dataset', route('maintenance-intelligence.problem-predictor.dataset')],
        'model' => ['Model', route('maintenance-intelligence.problem-predictor.model')],
    ];
@endphp

<nav aria-label="Predictor sections" class="mt-5 flex gap-1 border-b border-border">
    @foreach ($tabs as $key => [$label, $url])
        <a href="{{ $url }}" @if ($tab === $key) aria-current="page" @endif
           @class([
               '-mb-px inline-flex min-h-11 items-center border-b-2 px-4 text-sm font-semibold',
               'border-primary text-primary' => $tab === $key,
               'border-transparent text-text-muted hover:text-text' => $tab !== $key,
           ])>{{ $label }}</a>
    @endforeach
</nav>
