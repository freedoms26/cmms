@if ($row->can_edit_remarks)
    <div class="flex gap-2 {{ $layout ?? '' }}">
        <x-ui.button variant="outline" size="sm" href="{{ route('gearbox-pm-remarks.edit', $row->id) }}"
            aria-label="Edit remarks for {{ $row->machine_number }}">Edit Remarks</x-ui.button>
    </div>
@else
    <div class="flex gap-2 {{ $layout ?? '' }}">
        <x-ui.button variant="outline" size="sm" href="{{ route('gearbox-records.edit', $row->id) }}"
            aria-label="Edit record for {{ $row->machine_number }}">Edit</x-ui.button>
        <form method="POST" action="{{ route('gearbox-records.destroy', $row->id) }}"
            onsubmit="return confirm(@js('Delete the gearbox record for machine '.$row->machine_number.' ('.$row->action_date->format('d-m-Y').')?'))">
            @csrf
            @method('DELETE')
            <x-ui.button variant="danger" size="sm" type="submit" aria-label="Delete record for {{ $row->machine_number }}">Delete</x-ui.button>
        </form>
    </div>
@endif
