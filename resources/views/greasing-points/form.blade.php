@extends('layouts.app')

@php
    $fullWidth = true;
    $editing = $point->exists;
@endphp

@section('content')
    <div class="mx-auto max-w-3xl">
        <x-ui.form-page
            :title="$editing ? 'Edit greasing point' : 'Add greasing point'"
            :description="$editing ? $point->part_name . ' · ' . $point->machine_type : 'One part of one machine type, greased on a fixed interval.'"
            :action="$editing ? route('greasing-points.update', $point) : route('greasing-points.store')"
            :method="$editing ? 'PUT' : 'POST'"
            :back="route('greasing-points.index', ['group_id' => $point->group_id])"
            back-label="Back to Greasing Points"
            :submit="$editing ? 'Save changes' : 'Add point'">

            @if ($errors->any())
                <x-ui.alert tone="danger" title="Not saved yet">Check the fields marked below.</x-ui.alert>
            @endif

            <div class="grid gap-4 sm:grid-cols-2">
                <x-ui.field label="Group" for="gp-group" error="group_id" required>
                    <select id="gp-group" name="group_id" required class="select">
                        <option value="">Select group</option>
                        @foreach ($groups as $group)
                            <option value="{{ $group->id }}" @selected(old('group_id', $point->group_id) == $group->id)>{{ $group->name }}</option>
                        @endforeach
                    </select>
                </x-ui.field>

                <x-ui.field label="Machine type" for="gp-type" error="machine_type" required hint="As on the form, e.g. BF OLD, UKO 95, SHUIXING.">
                    <input id="gp-type" type="text" name="machine_type" required maxlength="255" value="{{ old('machine_type', $point->machine_type) }}" class="input">
                </x-ui.field>
            </div>

            <x-ui.field label="Machine numbers" for="gp-range" error="machine_range" hint="Optional. The machines of this type, e.g. 1001-1016, 2001-2016.">
                <textarea id="gp-range" name="machine_range" rows="2" maxlength="2000" class="textarea">{{ old('machine_range', $point->machine_range) }}</textarea>
            </x-ui.field>

            <x-ui.field label="Part" for="gp-part" error="part_name" required>
                <input id="gp-part" type="text" name="part_name" required maxlength="255" value="{{ old('part_name', $point->part_name) }}" placeholder="e.g. Mainshaft" class="input">
            </x-ui.field>

            <div class="grid gap-4 sm:grid-cols-2">
                <x-ui.field label="Interval (weeks)" for="gp-interval" error="interval_weeks" required>
                    <input id="gp-interval" type="number" name="interval_weeks" required min="1" max="52" value="{{ old('interval_weeks', $point->interval_weeks) }}" class="input">
                </x-ui.field>
                <x-ui.field label="Start week" for="gp-start" error="start_week" hint="First planned week, used only when the point has no earlier plan.">
                    <input id="gp-start" type="number" name="start_week" min="1" max="53" value="{{ old('start_week', $point->start_week) }}" class="input">
                </x-ui.field>
            </div>

            <div class="grid gap-4 sm:grid-cols-3">
                <x-ui.field label="Amount (gr)" for="gp-amount" error="amount" hint="e.g. 3, 1.5 or 3+5.">
                    <input id="gp-amount" type="text" name="amount" maxlength="50" value="{{ old('amount', $point->amount) }}" class="input">
                </x-ui.field>
                <x-ui.field label="Method" for="gp-method" error="method">
                    <input id="gp-method" type="text" name="method" maxlength="50" list="gp-methods" value="{{ old('method', $point->method) }}" class="input">
                    <datalist id="gp-methods">
                        @foreach (\App\Models\GreasingPoint::METHODS as $method)
                            <option value="{{ $method }}">
                        @endforeach
                    </datalist>
                </x-ui.field>
                <x-ui.field label="Lubricant" for="gp-lubricant" error="lubricant_type" hint="e.g. Mobil 28, EP 2.">
                    <input id="gp-lubricant" type="text" name="lubricant_type" maxlength="100" value="{{ old('lubricant_type', $point->lubricant_type) }}" class="input">
                </x-ui.field>
            </div>

            <label class="flex min-h-11 cursor-pointer items-start gap-3">
                <input type="hidden" name="is_active" value="0">
                <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $point->is_active)) class="mt-0.5 size-5 cursor-pointer accent-primary">
                <span>
                    <span class="block font-medium text-text">Active</span>
                    <span class="block text-sm text-text-muted">Inactive points stay on the plan grid in grey and get no weekly checklist line.</span>
                </span>
            </label>
        </x-ui.form-page>
    </div>
@endsection
