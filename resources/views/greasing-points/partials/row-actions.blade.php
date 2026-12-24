{{-- Edit / delete one greasing point (ADMIN, KOORDINATOR). Param: point. --}}
<div class="flex flex-wrap items-center justify-end gap-2">
    <x-ui.button size="sm" variant="outline" href="{{ route('greasing-points.edit', $point) }}">Edit</x-ui.button>
    <form method="POST" action="{{ route('greasing-points.destroy', $point) }}"
        onsubmit="return confirm(@js('Delete ' . $point->part_name . ' (' . $point->machine_type . ')? Its open checklist lines go with it; parts already done stay.'))">
        @csrf
        @method('DELETE')
        <x-ui.button type="submit" size="sm" variant="ghost" class="text-danger hover:bg-danger-light hover:text-danger-hover">Delete</x-ui.button>
    </form>
</div>
