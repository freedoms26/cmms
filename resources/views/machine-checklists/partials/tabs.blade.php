{{-- Tabs of the Machine Checklist master. Plain links (each tab is its own URL), so back/forward
     and bookmarks work. The export tab is ADMIN / KOORDINATOR only, the same as its routes, so
     anyone else gets no tab bar at all. --}}
@if (auth()->user()->isAdmin() || auth()->user()->isKoordinator())
    @php
        $tabs = [
            'items' => ['label' => 'Checklist items', 'href' => route('machine-checklists.index')],
            'export' => ['label' => 'Export PDF', 'href' => route('machine-checklists.export')],
        ];
    @endphp
    <nav aria-label="Machine checklist views" class="-mt-1 flex gap-1 overflow-x-auto border-b border-border">
        @foreach ($tabs as $key => $item)
            <a href="{{ $item['href'] }}"
                @if ($tab === $key) aria-current="page" @endif
                class="-mb-px inline-flex min-h-11 shrink-0 items-center border-b-2 px-4 text-sm font-semibold transition-colors {{ $tab === $key ? 'border-primary text-primary' : 'border-transparent text-text-muted hover:border-border-strong hover:text-text' }}">
                {{ $item['label'] }}
            </a>
        @endforeach
    </nav>
@endif
