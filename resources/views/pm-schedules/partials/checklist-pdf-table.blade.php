{{-- PM checklist as boxes, laid out like the desktop fill table. Shared by the
     checklist export (pm-schedules.checklist-pdf) and the PM Record PDF (pm-schedules.pdf).
     Params: $items (MachineChecklist rows, ordered), $results (PMChecklist keyed by machine_checklist_id). --}}
    <p class="legend">
        &#10003; = done. Grey cell = not part of this item. <span class="rep">REP</span> = Replace must be ticked.
    </p>

    <table class="checklist">
        <thead>
            <tr>
                <th class="item">Checklist Item</th>
                @foreach (\App\Models\MachineChecklist::ACTIONS as $label)
                    <th class="action">{{ $label }}</th>
                @endforeach
                <th class="remarks">Remarks</th>
            </tr>
        </thead>
        <tbody>
            @php($currentSection = null)
            @forelse ($items as $item)
                @php($result = $results[$item->id] ?? null)
                @if ($currentSection !== $item->section)
                    @php($currentSection = $item->section)
                    <tr class="section">
                        <td colspan="{{ count(\App\Models\MachineChecklist::ACTIONS) + 2 }}">{{ $item->section ?: 'Others' }}</td>
                    </tr>
                @endif
                <tr>
                    <td>
                        {{ $item->checklist_item }}
                        @if ($item->isReplaceItem())
                            <span class="rep">REP</span>
                        @endif
                    </td>
                    @foreach (array_keys(\App\Models\MachineChecklist::ACTIONS) as $field)
                        @if ($item->appliesAction($field))
                            <td class="action">
                                <span @class(['box', 'required' => $field === 'replace' && $item->isReplaceItem()])>{!! $result?->{$field} === 'YES' ? '&#10003;' : '&nbsp;' !!}</span>
                            </td>
                        @else
                            <td class="action na"></td>
                        @endif
                    @endforeach
                    <td class="remarks">{{ $result?->remarks }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="{{ count(\App\Models\MachineChecklist::ACTIONS) + 2 }}" class="empty">No checklist item is set up for this machine type.</td>
                </tr>
            @endforelse
        </tbody>
    </table>
