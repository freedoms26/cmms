{{-- Words that put a remark on Review remarks. Shared by every area. --}}
<div class="grid gap-5 lg:grid-cols-[minmax(0,22rem)_minmax(0,1fr)] lg:items-start">
    <x-ui.card title="How matching works">
        <ul class="list-disc space-y-1.5 pl-5 text-sm text-text-muted">
            <li>A remark is listed when it contains a keyword as a whole word, in upper or lower case.</li>
            <li>"pr" matches "tunggu PR" and "PR-123", not "press" or "problem".</li>
            <li>The list is shared by every area. Removing a word does not untrack items already tracked.</li>
        </ul>

        @if ($canManage)
            <form method="POST" action="{{ route('pm-pending.keywords.store') }}" class="mt-5 grid gap-3">
                @csrf
                <x-ui.field label="New keyword" for="pp-keyword" error="keyword" required
                    hint="Letters and numbers, 2 to 40 characters. Two words are allowed, such as &quot;next pm&quot;.">
                    <input id="pp-keyword" type="text" name="keyword" required minlength="2" maxlength="40"
                        value="{{ old('keyword') }}" class="input" autocomplete="off">
                </x-ui.field>
                <x-ui.button type="submit">Add keyword</x-ui.button>
            </form>
        @endif
    </x-ui.card>

    @if ($rows->isEmpty())
        <x-ui.empty-state title="No keywords yet"
            description="Without keywords no remark is listed on Review remarks. {{ $canManage ? 'Add the first one with the form.' : 'Ask an admin or koordinator to add them.' }}" />
    @else
        <x-ui.table caption="{{ $rows->count() }} keywords">
            <thead>
                <tr>
                    <th scope="col">Keyword</th>
                    <th scope="col">Added by</th>
                    <th scope="col">Added</th>
                    @if ($canManage)
                        <th scope="col"><span class="sr-only">Actions</span></th>
                    @endif
                </tr>
            </thead>
            <tbody>
                @foreach ($rows as $keyword)
                    <tr>
                        <td class="font-semibold">{{ $keyword->keyword }}</td>
                        <td class="text-text-muted">{{ $keyword->creator?->name ?? 'Initial list' }}</td>
                        <td class="whitespace-nowrap tabular-nums text-text-muted">{{ $keyword->created_at?->format('d M Y') }}</td>
                        @if ($canManage)
                            <td class="text-right">
                                <form method="POST" action="{{ route('pm-pending.keywords.destroy', $keyword) }}"
                                    onsubmit="return confirm('Remove the keyword &quot;{{ $keyword->keyword }}&quot;?')">
                                    @csrf
                                    @method('DELETE')
                                    <x-ui.button type="submit" size="sm" variant="ghost"
                                        aria-label="Remove keyword {{ $keyword->keyword }}">Remove</x-ui.button>
                                </form>
                            </td>
                        @endif
                    </tr>
                @endforeach
            </tbody>
        </x-ui.table>
    @endif
</div>
