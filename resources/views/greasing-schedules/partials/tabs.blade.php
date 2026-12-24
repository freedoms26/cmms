{{-- Greasing menu switch: the per-group schedule, every group at once, and the findings. --}}
<nav class="flex overflow-x-auto border-b border-border" aria-label="Greasing">
    @foreach ([
        ['greasing-schedules.index', 'greasing-schedules.index', 'Schedule'],
        ['greasing-schedules.full', 'greasing-schedules.full', 'Full Schedule'],
        ['greasing-findings.index', 'greasing-findings.*', 'Findings'],
    ] as [$routeName, $pattern, $text])
        @php
            $active = request()->routeIs($pattern);
        @endphp
        <a href="{{ route($routeName) }}" @if ($active) aria-current="page" @endif
            @class([
                '-mb-px inline-flex min-h-11 flex-1 items-center justify-center whitespace-nowrap border-b-2 px-3 text-sm font-semibold transition-colors sm:flex-none lg:min-h-10',
                'border-primary text-primary-hover' => $active,
                'border-transparent text-text-muted hover:border-border-strong hover:text-text' => ! $active,
            ])>{{ $text }}</a>
    @endforeach
</nav>
