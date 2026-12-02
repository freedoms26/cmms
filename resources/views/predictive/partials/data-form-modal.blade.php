{{--
    Add / Edit one Data Predictive row. The page root owns `dataForm` (null or
    {id, url, locked, values}). Fields follow PredictiveData::COLUMNS order.
    Machine Type is display only because the server reads it from Machine Master.
--}}
<div x-show="dataForm" x-cloak x-transition.opacity.duration.150ms
    @keydown.escape.window="dataForm = null"
    class="fixed inset-0 z-50 flex items-end justify-center bg-neutral-900/40 p-0 sm:items-center sm:p-4"
    role="dialog" aria-modal="true" aria-labelledby="predictive-data-title">
    <div @click.outside="dataForm = null" class="max-h-dvh w-full max-w-2xl overflow-y-auto rounded-t-card border border-border bg-surface p-5 shadow-popover sm:rounded-card sm:p-6">
        <template x-if="dataForm">
            <form method="POST" :action="dataForm.url" x-data="machinePicker(dataForm.values.machine_number, '', '')" @submit="submitted()">
                @csrf
                <template x-if="dataForm.id">
                    <input type="hidden" name="_method" value="PUT">
                </template>
                <input type="hidden" name="_data_form" :value="dataForm.id || 'new'">
                <h3 id="predictive-data-title" class="text-lg font-semibold text-text" x-text="dataForm.id ? 'Edit Data Predictive' : 'Add Data Predictive'"></h3>
                <p x-show="dataForm.locked" class="mt-1 text-sm text-text-muted">This row already created a WO, so Machine Number, Date measure, Order Number, and Predictive Type are locked.</p>

                @if ($errors->any() && old('_data_form'))
                    <div class="alert alert-danger mt-3" role="alert">
                        <ul class="list-disc space-y-0.5 pl-4">
                            @foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach
                        </ul>
                    </div>
                @endif

                <div class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2" x-data="{ f: { ...dataForm.values } }">
                    <div class="relative min-w-0">
                        <label for="pdf-machine" class="form-label">Machine Number</label>
                        <input id="pdf-machine" name="machine_number" type="text" required maxlength="255" autocomplete="off"
                            x-model="q" :readonly="dataForm.locked" @input="schedule()" @keydown.escape="results = []"
                            placeholder="Type to search machines" class="input">
                        <ul x-show="results.length && !dataForm.locked" x-cloak class="absolute z-10 mt-1 max-h-48 w-full overflow-y-auto rounded-control border border-border bg-surface py-1 text-sm shadow-popover">
                            <template x-for="m in results" :key="m.machine_number">
                                <li>
                                    <button type="button" @click="pick(m)" class="flex min-h-11 w-full items-center justify-between gap-3 px-3 text-left hover:bg-primary-light focus-visible:bg-primary-light focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-primary">
                                        <span class="font-medium text-text" x-text="m.machine_number"></span>
                                        <span class="truncate text-xs text-text-muted" x-text="(m.machine_type || '-') + ' · ' + m.area"></span>
                                    </button>
                                </li>
                            </template>
                        </ul>
                        <p x-show="loading" x-cloak class="form-hint mt-1">Searching machines…</p>
                        <p x-show="failed" x-cloak class="form-error mt-1">Machine search failed. Try again.</p>
                        <p x-show="searched && !loading && !failed && !results.length && !picked" x-cloak class="mt-1 text-xs text-warning-text">Machine not found in Machine Master.</p>
                    </div>
                    <div class="min-w-0">
                        <span class="form-label">Machine Type</span>
                        <div class="flex min-h-11 items-center rounded-control border border-border bg-surface-sunken px-3 text-sm" :class="picked ? 'text-text' : 'text-text-muted'" x-text="picked ? (picked.machine_type || '-') : 'From Machine Master'"></div>
                    </div>
                    <div>
                        <label for="pdf-periode" class="form-label">Periode</label>
                        <input id="pdf-periode" name="periode" type="text" maxlength="50" x-model="f.periode" class="input">
                    </div>
                    <div>
                        <label for="pdf-year" class="form-label">Year</label>
                        <input id="pdf-year" name="year" type="number" min="2000" max="2100" inputmode="numeric" x-model="f.year" class="input">
                    </div>
                    <div class="sm:col-span-2">
                        <label for="pdf-failure" class="form-label">Failure Description</label>
                        <textarea id="pdf-failure" name="failure_description" rows="2" maxlength="2000" x-model="f.failure_description" class="textarea resize-y"></textarea>
                    </div>
                    <div>
                        <label for="pdf-grade" class="form-label">Grade</label>
                        <input id="pdf-grade" name="grade" type="text" maxlength="50" x-model="f.grade" class="input">
                    </div>
                    <div>
                        <label for="pdf-fault" class="form-label">Fault ID</label>
                        <input id="pdf-fault" name="fault_id" type="text" maxlength="100" x-model="f.fault_id" class="input">
                    </div>
                    <div class="sm:col-span-2">
                        <label for="pdf-recommendation" class="form-label">Recommendation</label>
                        <textarea id="pdf-recommendation" name="recommendation" rows="2" maxlength="2000" x-model="f.recommendation" class="textarea resize-y"></textarea>
                    </div>
                    <div>
                        <label for="pdf-pic" class="form-label">PIC analyze</label>
                        <input id="pdf-pic" name="pic_analyze" type="text" maxlength="255" x-model="f.pic_analyze" class="input">
                    </div>
                    <div>
                        <label for="pdf-date" class="form-label">Date measure</label>
                        <input id="pdf-date" name="date_measure" type="date" required x-model="f.date_measure" :readonly="dataForm.locked" class="input">
                    </div>
                    <div>
                        <label for="pdf-order" class="form-label">Order Number</label>
                        <input id="pdf-order" name="order_number" type="text" maxlength="100" x-model="f.order_number" :readonly="dataForm.locked" class="input">
                    </div>
                    <div>
                        <label for="pdf-category" class="form-label">Predictive Type</label>
                        {{-- A select has no readonly: when locked it is disabled and the hidden input sends the value. --}}
                        <select id="pdf-category" name="category" required x-model="f.category" :disabled="dataForm.locked" class="select">
                            <option value="">Choose a type</option>
                            @foreach (\App\Models\PredictiveWorkOrder::CATEGORIES as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </select>
                        <template x-if="dataForm.locked">
                            <input type="hidden" name="category" :value="f.category">
                        </template>
                    </div>
                </div>

                <div class="mt-5 flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                    <button type="button" @click="dataForm = null" class="btn btn-ghost min-h-11">Cancel</button>
                    <button type="submit" x-bind:disabled="busy" class="btn btn-primary min-h-11">
                        <span x-show="!busy">Save data</span><span x-show="busy" x-cloak>Saving…</span>
                    </button>
                </div>
            </form>
        </template>
    </div>
</div>
