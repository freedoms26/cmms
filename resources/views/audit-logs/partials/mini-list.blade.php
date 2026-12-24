{{-- Compact list of related audit entries (same batch, same record). --}}
<ul class="card divide-y divide-border text-sm">
    @foreach ($items as $item)
        <li>
            <a href="{{ route('audit-logs.show', $item) }}" class="flex min-h-11 flex-col gap-0.5 px-3 py-2 hover:bg-surface-sunken sm:flex-row sm:items-center sm:gap-4">
                <span class="shrink-0 tabular-nums text-xs text-text-muted sm:w-36">{{ $item->created_at->format('d M Y H:i:s') }}</span>
                <span class="shrink-0 text-text sm:w-40">{{ $item->causer_name ?? 'System' }}</span>
                <span class="min-w-0 break-words text-text">
                    {{ $item->eventLabel() }}
                    <span class="text-text-muted">{{ $item->subjectLabel() ?? $item->description }}</span>
                </span>
                @if ($item->summary() !== '')
                    <span class="min-w-0 break-words text-xs text-text-muted sm:ml-auto sm:text-right">{{ $item->summary() }}</span>
                @endif
            </a>
        </li>
    @endforeach
</ul>
