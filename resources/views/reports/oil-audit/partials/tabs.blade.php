{{-- Two views of the same report. Plain links (each tab is its own URL), so back/forward and bookmarks work. --}}
<nav aria-label="Report views" class="-mt-1 flex gap-1 border-b border-border">
    @foreach ($tabs as $key => $item)
        <a href="{{ $item['href'] }}"
            @if ($tab === $key) aria-current="page" @endif
            class="-mb-px inline-flex min-h-11 items-center border-b-2 px-4 text-sm font-semibold transition-colors {{ $tab === $key ? 'border-primary text-primary' : 'border-transparent text-text-muted hover:border-border-strong hover:text-text' }}">
            {{ $item['label'] }}
        </a>
    @endforeach
</nav>
