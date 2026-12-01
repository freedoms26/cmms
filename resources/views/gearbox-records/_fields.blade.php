{{-- $record is null on create. --}}
<div class="grid gap-5 sm:grid-cols-2"
    x-data="{ number: @js(old('machine_number', $record?->machine_number ?? '')), types: @js($machineTypesByNumber) }">
    <x-ui.field label="Machine Number" for="gb-machine" error="machine_number" hint="WWD machines only. Type to search the list." required>
        <input id="gb-machine" type="text" name="machine_number" list="gb-machine-list" x-model="number" required autocomplete="off"
            value="{{ old('machine_number', $record?->machine_number) }}" @class(['input', 'is-invalid' => $errors->has('machine_number')])>
        <datalist id="gb-machine-list">
            @foreach ($machineTypesByNumber as $number => $type)
                <option value="{{ $number }}">{{ $type }}</option>
            @endforeach
        </datalist>
    </x-ui.field>
    <x-ui.field label="Machine Type" for="gb-type" hint="Filled in from the machine number.">
        <input id="gb-type" type="text" class="input" readonly :value="types[number] ?? ''"
            value="{{ $machineTypesByNumber[old('machine_number', $record?->machine_number ?? '')] ?? '' }}">
    </x-ui.field>
</div>

<div class="grid gap-5 sm:grid-cols-2">
    <x-ui.field label="Order Number" for="gb-order" error="order_number" hint="Optional.">
        <input id="gb-order" type="text" name="order_number" maxlength="100"
            value="{{ old('order_number', $record?->order_number) }}" @class(['input', 'is-invalid' => $errors->has('order_number')])>
    </x-ui.field>
    <x-ui.field label="Action Date" for="gb-date" error="action_date" hint="Month and year in the report come from this date." required>
        <input id="gb-date" type="date" name="action_date" max="{{ now()->toDateString() }}" required
            value="{{ old('action_date', $record?->action_date->format('Y-m-d')) }}" @class(['input', 'is-invalid' => $errors->has('action_date')])>
    </x-ui.field>
</div>

<x-ui.field label="Breakdown Type" for="gb-breakdown" error="breakdown_type" required>
    <select id="gb-breakdown" name="breakdown_type" required @class(['select', 'is-invalid' => $errors->has('breakdown_type')])>
        <option value="">Select breakdown type</option>
        @foreach (\App\Models\GearboxRecord::BREAKDOWN_TYPES as $type)
            <option value="{{ $type }}" @selected(old('breakdown_type', $record?->breakdown_type) === $type)>{{ $type }}</option>
        @endforeach
    </select>
</x-ui.field>

@if (auth()->user()->isPic())
    <x-ui.field label="PIC" for="gb-pic" hint="Records you add are saved under your name.">
        <input id="gb-pic" type="text" class="input" readonly value="{{ \Illuminate\Support\Str::title(strtolower($record?->pic ?? auth()->user()->name)) }}">
    </x-ui.field>
@else
    <x-ui.field label="PIC" for="gb-pic" error="pic" required>
        <select id="gb-pic" name="pic" required @class(['select', 'is-invalid' => $errors->has('pic')])>
            <option value="">Select PIC</option>
            @foreach ($picOptions as $name)
                <option value="{{ $name }}" @selected(old('pic', $record?->pic) === $name)>{{ \Illuminate\Support\Str::title(strtolower($name)) }}</option>
            @endforeach
        </select>
    </x-ui.field>
@endif

@php
    $problemRows = array_values((array) old('problems', $record?->problemItems() ?? [['problem' => '', 'finding' => '']]));
    $problemErrors = collect($errors->get('problems'))->merge(collect($errors->get('problems.*'))->flatten())->unique();
@endphp

<fieldset class="grid gap-3"
    x-data="{
        options: @js($findingOptions),
        rows: @js($problemRows).map((row, i) => ({ key: i, problem: row.problem ?? '', finding: row.finding ?? '' })),
        next: {{ count($problemRows) }},
    }">
    <legend class="form-label mb-1">Gearbox Problems <span class="text-danger" aria-hidden="true">*</span></legend>

    <template x-for="(row, index) in rows" :key="row.key">
        <div class="grid gap-3 rounded-card border border-border p-3 sm:grid-cols-[1fr_1fr_auto] sm:items-end">
            <div class="grid gap-1.5">
                <label class="form-label mb-0" :for="'gb-problem-' + row.key">Problem</label>
                <select class="select" :id="'gb-problem-' + row.key" :name="'problems[' + index + '][problem]'" required
                    x-model="row.problem" @change="row.finding = ''">
                    <option value="">Select problem</option>
                    <template x-for="name in Object.keys(options)" :key="name">
                        <option :value="name" :selected="name === row.problem" x-text="name"></option>
                    </template>
                </select>
            </div>
            <div class="grid gap-1.5">
                <label class="form-label mb-0" :for="'gb-finding-' + row.key">Finding</label>
                <select class="select" :id="'gb-finding-' + row.key" :name="'problems[' + index + '][finding]'" required
                    x-model="row.finding" :disabled="! row.problem">
                    <option value="" x-text="row.problem ? 'Select finding' : 'Select a problem first'"></option>
                    <template x-for="finding in (options[row.problem] ?? [])" :key="row.problem + finding">
                        <option :value="finding" :selected="finding === row.finding" x-text="finding"></option>
                    </template>
                </select>
            </div>
            <x-ui.button variant="ghost" x-show="rows.length > 1" @click="rows.splice(index, 1)"
                x-bind:aria-label="'Remove problem row ' + (index + 1)">Remove</x-ui.button>
        </div>
    </template>

    <div>
        <x-ui.button variant="outline" x-show="rows.length < 10" @click="rows.push({ key: next++, problem: '', finding: '' })">Add Another Problem</x-ui.button>
    </div>

    @foreach ($problemErrors as $message)
        <p class="form-error" role="alert">{{ $message }}</p>
    @endforeach
</fieldset>

<x-ui.field label="Remarks" for="gb-remarks" error="remarks" hint="Optional. For example the action taken or parts replaced.">
    <textarea id="gb-remarks" name="remarks" rows="3" maxlength="2000" @class(['input', 'is-invalid' => $errors->has('remarks')])>{{ old('remarks', $record?->remarks) }}</textarea>
</x-ui.field>
