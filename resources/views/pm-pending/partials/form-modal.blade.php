{{-- One dialog for both Track (new item from a remark) and Update status (existing item).
     The opening button carries the values in data-* attributes; after a failed save the
     server rebuilds the action from the submitted ids and old() refills the fields. --}}
@php
    $oldAction = match ($reopen) {
        'track' => old('_pm') ? route('pm-pending.track', (int) old('_pm')) : null,
        'update' => old('_item') ? route('pm-pending.update', (int) old('_item')) : null,
        default => null,
    };
    $statusHint = 'PR number is required from PR submitted onward. Done moves the item to Closed.';
@endphp

<x-ui.modal id="pp-dialog" title="Track pending work" size="lg">
    <p id="pp-dialog-subject" class="mt-1 text-sm text-text-muted">{{ old('_title') }}</p>

    <form id="pp-form" method="POST" action="{{ $oldAction ?? '#' }}" class="mt-4 grid gap-4">
        @csrf
        <input type="hidden" name="_method" value="PUT" @disabled($reopen !== 'update')>
        <input type="hidden" name="_mode" value="{{ $reopen }}">
        <input type="hidden" name="_pm" value="{{ old('_pm') }}">
        <input type="hidden" name="_item" value="{{ old('_item') }}">
        <input type="hidden" name="_title" value="{{ old('_title') }}">
        <input type="hidden" name="machine_checklist_id" value="{{ old('machine_checklist_id') }}">

        <x-ui.field label="Pending work" for="pp-description" error="description" required
            hint="Starts as the remark text. Shorten it to what still has to be done.">
            <textarea id="pp-description" name="description" rows="3" required maxlength="2000" class="textarea">{{ old('description') }}</textarea>
        </x-ui.field>

        <div class="grid gap-4 sm:grid-cols-2">
            <x-ui.field label="Status" for="pp-status" error="status" :hint="$statusHint" required>
                <select id="pp-status" name="status" class="select" required>
                    @foreach (\App\Services\PmPendingItemService::FORM_STATUSES as $status)
                        <option value="{{ $status }}" @selected(old('status', 'OPEN') === $status)>{{ \App\Models\PmPendingItem::STATUSES[$status] }}</option>
                    @endforeach
                </select>
            </x-ui.field>
            <x-ui.field label="PR number" for="pp-pr" error="pr_number">
                <input id="pp-pr" type="text" name="pr_number" maxlength="64" value="{{ old('pr_number') }}" class="input">
            </x-ui.field>
        </div>

        <div class="grid gap-4 sm:grid-cols-[minmax(0,1fr)_7rem]">
            <x-ui.field label="Sparepart" for="pp-sparepart" error="sparepart_id" hint="Search by material number, description or location.">
                <select id="pp-sparepart" name="sparepart_id" class="select" data-selected="{{ old('sparepart_id') }}">
                    <option value="">No sparepart</option>
                    @foreach ($spareparts as $part)
                        <option value="{{ $part->id }}" data-location="{{ $part->location }}" @selected((string) old('sparepart_id') === (string) $part->id)>{{ $part->material_number }} - {{ $part->description }}</option>
                    @endforeach
                </select>
            </x-ui.field>
            <x-ui.field label="Qty" for="pp-qty" error="qty">
                <input id="pp-qty" type="number" name="qty" min="1" max="100000" value="{{ old('qty') }}" class="input">
            </x-ui.field>
        </div>

        <x-ui.field label="Notes" for="pp-notes" error="notes">
            <textarea id="pp-notes" name="notes" rows="2" maxlength="2000" class="textarea">{{ old('notes') }}</textarea>
        </x-ui.field>

        <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
            <x-ui.button variant="ghost" data-pp-close>Cancel</x-ui.button>
            <x-ui.button type="submit" id="pp-submit">{{ $reopen === 'update' ? 'Save status' : 'Start tracking' }}</x-ui.button>
        </div>
    </form>
</x-ui.modal>

<script src="https://cdn.jsdelivr.net/npm/tom-select/dist/js/tom-select.complete.min.js"></script>
<script>
    (function () {
        const dialog = document.getElementById('pp-dialog');
        const form = document.getElementById('pp-form');
        const field = (name) => form.elements.namedItem(name);
        const parts = document.getElementById('pp-sparepart');
        let partPicker = null;

        if (window.TomSelect) {
            partPicker = new window.TomSelect(parts, {
                create: false,
                maxOptions: 100,
                allowEmptyOption: true,
                searchField: ['text', 'location'],
            });
        }

        function setPart(value) {
            partPicker ? partPicker.setValue(value || '', true) : (parts.value = value || '');
        }

        function show() {
            dialog.classList.remove('hidden');
            dialog.classList.add('flex');
        }

        function hide() {
            dialog.classList.add('hidden');
            dialog.classList.remove('flex');
        }

        function open(button) {
            const d = button.dataset;
            const isUpdate = d.ppOpen === 'update';

            form.reset();
            form.action = d.action;
            field('_method').disabled = ! isUpdate;
            field('_mode').value = d.ppOpen;
            field('_pm').value = isUpdate ? '' : d.pm;
            field('_item').value = isUpdate ? d.itemId : '';
            field('_title').value = d.title;
            field('machine_checklist_id').value = isUpdate ? '' : (d.checklist || '');
            field('description').value = d.description || '';
            field('status').value = isUpdate ? d.status : 'OPEN';
            field('pr_number').value = d.pr || '';
            field('qty').value = d.qty || '';
            field('notes').value = d.notes || '';
            setPart(d.sparepart);

            document.getElementById('pp-dialog-title').textContent = isUpdate ? 'Update pending work' : 'Track pending work';
            document.getElementById('pp-dialog-subject').textContent = d.title;
            document.getElementById('pp-submit').textContent = isUpdate ? 'Save status' : 'Start tracking';
            form.querySelectorAll('.form-error').forEach((el) => el.remove());
            show();
        }

        // Delegated: rows appended by infinite scroll carry the same buttons.
        document.addEventListener('click', (e) => {
            const button = e.target.closest('[data-pp-open]');
            if (button) open(button);
        });
        dialog.querySelector('[data-pp-close]').addEventListener('click', hide);
        dialog.addEventListener('click', (e) => { if (e.target === dialog) hide(); });

        @if ($reopen && $oldAction)
            document.getElementById('pp-dialog-title').textContent = @json($reopen === 'update' ? 'Update pending work' : 'Track pending work');
            show();
        @endif
    })();
</script>
