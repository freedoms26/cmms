<div x-show="dataImportOpen" x-cloak x-transition.opacity.duration.150ms
    @keydown.escape.window="dataImportOpen = false"
    class="fixed inset-0 z-50 flex items-end justify-center bg-neutral-900/40 p-0 sm:items-center sm:p-4"
    role="dialog" aria-modal="true" aria-labelledby="predictive-data-import-title">
    <div @click.outside="dataImportOpen = false" class="max-h-dvh w-full max-w-lg overflow-y-auto rounded-t-card border border-border bg-surface p-5 shadow-popover sm:rounded-card sm:p-6">
        <form method="POST" action="{{ route('predictive.data.import') }}" enctype="multipart/form-data" x-data="{ busy: false }" @submit="busy = true">
            @csrf
            <h3 id="predictive-data-import-title" class="text-lg font-semibold text-text">Import Data Predictive</h3>
            <p class="mt-1 text-sm text-text-muted">
                An .xlsx, .xls, or .csv file. The first sheet needs these headers in this order:
                <span class="font-medium text-text">{{ implode(', ', \App\Models\PredictiveData::COLUMNS) }}</span>.
            </p>
            <ul class="mt-2 list-disc space-y-1 pl-4 text-sm text-text-muted">
                <li>Rows are matched on Machine Number and Date measure. A match is updated.</li>
                <li>An empty cell keeps the value already saved.</li>
                <li>Date measure: an Excel date cell, or text as DD-MM-YY (24-02-26 is 24 February 2026).</li>
                <li>Machine Type comes from Machine Master.</li>
                <li>Grade Fault with an Order Number creates a WO. The Due Date is Date measure plus 14 days.</li>
            </ul>
            <a href="{{ route('import-templates.download', 'predictive-data') }}" class="mt-2 inline-flex min-h-11 items-center text-sm font-semibold text-primary underline-offset-2 hover:underline">Download template (Excel)</a>

            @if ($errors->dataImport->has('file'))
                <div class="alert alert-danger mt-3" role="alert">{{ $errors->dataImport->first('file') }}</div>
            @endif

            <div class="mt-4">
                <label for="pdi-file" class="form-label">File</label>
                <input id="pdi-file" name="file" type="file" required accept=".xlsx,.xls,.csv"
                    class="block min-h-11 w-full rounded-control border border-border-strong bg-surface text-sm text-text file:mr-3 file:min-h-11 file:border-0 file:bg-surface-muted file:px-3 file:text-sm file:font-semibold file:text-text">
            </div>

            <div class="mt-5 flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                <button type="button" @click="dataImportOpen = false" class="btn btn-ghost min-h-11">Cancel</button>
                <button type="submit" x-bind:disabled="busy" class="btn btn-primary min-h-11">
                    <span x-show="!busy">Import</span><span x-show="busy" x-cloak>Importing…</span>
                </button>
            </div>
        </form>
    </div>
</div>
