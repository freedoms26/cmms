@extends('layouts.app')

@php
    $fullWidth = true;
@endphp

@section('content')
    <div id="oil-monitoring-app" class="space-y-6">
        <x-ui.page-header
            title="Oil Level Monitoring"
            description="WWD · Pemantauan level oli mesin kontinu dari sensor ESP32">
            <x-slot:actions>
                <div class="flex flex-wrap items-center gap-2">
                    <div class="flex items-center gap-2">
                        <label for="refreshIntervalSelect" class="text-xs font-medium text-text-muted">Auto-refresh</label>
                        <select id="refreshIntervalSelect"
                            class="min-h-11 rounded-control border border-border-strong bg-surface px-2.5 text-sm text-text lg:min-h-9">
                            @foreach ($refreshOptions as $seconds => $label)
                                <option value="{{ $seconds }}" {{ $selectedRefresh === (int) $seconds ? 'selected' : '' }}>
                                    {{ $label }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <x-ui.button type="button" id="manualRefreshBtn" variant="outline">
                        Muat Ulang
                    </x-ui.button>

                    <x-ui.button variant="outline" href="{{ route('oil-audits.scan') }}">
                        Buka Oil Audit
                    </x-ui.button>
                </div>
            </x-slot:actions>
        </x-ui.page-header>

        {{-- Loading & Error feedback banners (R-27) --}}
        <div id="monitoringLoadingBanner" class="hidden items-center gap-2 rounded-control border border-info/30 bg-info-light px-4 py-2.5 text-sm text-info" role="status" aria-live="polite">
            <span class="h-2.5 w-2.5 rounded-full bg-info" aria-hidden="true"></span>
            <span>Memuat data sensor oli terbaru...</span>
        </div>

        <div id="monitoringErrorBanner" class="hidden flex-wrap items-center justify-between gap-3 rounded-control border border-danger/40 bg-danger-light px-4 py-3 text-sm text-danger-text" role="alert">
            <span id="monitoringErrorMessage">Gagal mengambil data sensor oli dari server.</span>
            <x-ui.button type="button" id="retryFetchBtn" size="sm" variant="danger">Coba muat ulang</x-ui.button>
        </div>

        {{-- Summary & Expandable Machine Fleet --}}
        <x-ui.card title="Status Armada Mesin WWD" description="Pilih mesin untuk memeriksa indikator tangki, grafik penurunan, dan estimasi batas CRITICAL.">
            <x-slot:actions>
                <div class="flex flex-wrap items-center gap-2">
                    <label for="fleetSearchInput" class="sr-only">Cari nomor mesin</label>
                    <input id="fleetSearchInput" type="search" placeholder="Cari nomor mesin..."
                        class="min-h-11 w-full rounded-control border border-border-strong bg-surface px-3 text-sm text-text sm:w-48 lg:min-h-9" />

                    <label for="fleetStatusFilter" class="sr-only">Filter status mesin</label>
                    <select id="fleetStatusFilter"
                        class="min-h-11 rounded-control border border-border-strong bg-surface px-2.5 text-sm text-text lg:min-h-9">
                        <option value="ALL">Semua Status</option>
                        <option value="CRITICAL">CRITICAL</option>
                        <option value="WARNING">WARNING</option>
                        <option value="NORMAL">NORMAL</option>
                        <option value="NO_DATA">Belum Ada Data</option>
                    </select>
                </div>
            </x-slot:actions>

            {{-- Fleet real-data counters --}}
            <dl id="fleetSummaryStats" class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5">
                <div class="rounded-control border border-border bg-surface-sunken p-3">
                    <dt class="text-xs font-medium text-text-muted">Total Mesin WWD</dt>
                    <dd id="sumTotalMachines" class="mt-1 font-signage text-3xl font-semibold tabular-nums text-text">{{ $dashboard['summary']['total_machines'] }}</dd>
                </div>
                <div class="rounded-control border border-border bg-surface-sunken p-3">
                    <dt class="text-xs font-medium text-text-muted">Terpasang Sensor</dt>
                    <dd id="sumMonitored" class="mt-1 font-signage text-3xl font-semibold tabular-nums text-text">{{ $dashboard['summary']['monitored_count'] }}</dd>
                </div>
                <div class="rounded-control border border-border bg-surface-sunken p-3">
                    <dt class="flex items-center gap-2 text-xs font-medium text-text-muted">
                        <span class="h-2 w-2 rounded-full bg-success" aria-hidden="true"></span>Normal
                    </dt>
                    <dd id="sumNormal" class="mt-1 font-signage text-3xl font-semibold tabular-nums text-text">{{ $dashboard['summary']['normal_count'] }}</dd>
                </div>
                <div class="rounded-control border border-border bg-surface-sunken p-3">
                    <dt class="flex items-center gap-2 text-xs font-medium text-text-muted">
                        <span class="h-2 w-2 rounded-full bg-warning" aria-hidden="true"></span>Warning
                    </dt>
                    <dd id="sumWarning" class="mt-1 font-signage text-3xl font-semibold tabular-nums text-text">{{ $dashboard['summary']['warning_count'] }}</dd>
                </div>
                <div class="rounded-control border border-border bg-surface-sunken p-3">
                    <dt class="flex items-center gap-2 text-xs font-medium text-text-muted">
                        <span class="h-2 w-2 rounded-full bg-danger" aria-hidden="true"></span>Critical
                    </dt>
                    <dd id="sumCritical" class="mt-1 font-signage text-3xl font-semibold tabular-nums text-text">{{ $dashboard['summary']['critical_count'] }}</dd>
                </div>
            </dl>

            <div id="fleetGrid" class="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4"></div>

            <div id="fleetEmptyFilter" class="mt-4 hidden">
                <x-ui.empty-state
                    title="Tidak ada mesin yang cocok dengan filter"
                    description="Ubah kata kunci pencarian atau pilih Semua Status untuk melihat daftar mesin WWD.">
                    <x-ui.button type="button" id="resetFleetFilterBtn" size="sm" variant="outline">Reset Filter</x-ui.button>
                </x-ui.empty-state>
            </div>

            <div id="fleetExpandWrapper" class="mt-4 hidden justify-center">
                <x-ui.button type="button" id="toggleFleetExpandBtn" size="sm" variant="outline">
                    Tampilkan semua mesin
                </x-ui.button>
            </div>
        </x-ui.card>

        {{-- Selected Machine Detail Section --}}
        <div id="machineDetailContainer" class="space-y-6">
            {{-- Filter & Machine Selector Bar --}}
            <section class="card p-4 sm:p-5" aria-label="Kontrol mesin dan periode grafik">
                <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
                    <div>
                        <label for="machineSelector" class="mb-1.5 block text-xs font-semibold text-text-muted">Mesin Dipilih (WWD)</label>
                        <select id="machineSelector"
                            class="min-h-11 w-full rounded-control border border-border-strong bg-surface px-3 text-sm font-medium text-text lg:min-h-9">
                            @foreach ($dashboard['fleet'] as $item)
                                <option value="{{ $item['machine_number'] }}" {{ $dashboard['selected_machine_number'] === $item['machine_number'] ? 'selected' : '' }}>
                                    {{ $item['machine_number'] }} ({{ $item['machine_type'] }}){{ $item['has_data'] ? ' - ' . $item['oil_level'] . ' ' . $item['unit'] : ' - Belum ada data' }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label for="periodSelector" class="mb-1.5 block text-xs font-semibold text-text-muted">Periode Grafik &amp; Regresi</label>
                        <select id="periodSelector"
                            class="min-h-11 w-full rounded-control border border-border-strong bg-surface px-3 text-sm text-text lg:min-h-9">
                            @foreach ($periods as $key => $cfg)
                                <option value="{{ $key }}" {{ $dashboard['period'] === $key ? 'selected' : '' }}>
                                    {{ $cfg['label'] }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label for="intervalSelector" class="mb-1.5 block text-xs font-semibold text-text-muted">Interval Agregasi Titik</label>
                        <select id="intervalSelector"
                            class="min-h-11 w-full rounded-control border border-border-strong bg-surface px-3 text-sm text-text lg:min-h-9">
                            @foreach ($intervals as $key => $cfg)
                                <option value="{{ $key }}" {{ $dashboard['interval'] === $key ? 'selected' : '' }}>
                                    {{ $cfg['label'] }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                </div>
            </section>

            {{-- No machine in WWD at all --}}
            <div id="noMachinesEmptyState" class="{{ empty($dashboard['fleet']) ? '' : 'hidden' }}">
                <x-ui.empty-state
                    title="Belum ada mesin terdaftar di area WWD"
                    description="Tambahkan mesin area WWD di menu Master Data > Machine agar data sensor ESP32 bisa dipantau di sini.">
                    <x-ui.button href="{{ route('machines.index') }}">Buka Master Mesin</x-ui.button>
                </x-ui.empty-state>
            </div>

            {{-- Detail Grid: Tank Gauge (left) + Regression & Line Chart (right) --}}
            <div id="detailMainGrid" class="{{ empty($dashboard['fleet']) ? 'hidden' : 'grid grid-cols-1 gap-6 xl:grid-cols-12' }}">
                {{-- Left: Visual Tank / Vertical Oil Gauge --}}
                <section class="card flex flex-col justify-between p-5 xl:col-span-4" aria-labelledby="tank-card-heading">
                    <div class="flex flex-wrap items-start justify-between gap-2">
                        <div class="min-w-0">
                            <h2 id="tank-card-heading" class="text-base font-semibold text-text">
                                Indikator Tangki <span id="detailMachineNumber" class="font-signage text-lg">{{ $dashboard['selected_machine_number'] ?? '-' }}</span>
                            </h2>
                            <p id="detailMachineMeta" class="mt-0.5 text-xs text-text-muted"></p>
                        </div>
                        <span id="detailStatusBadge" class="badge badge-neutral">Belum Ada Data</span>
                    </div>

                    <div id="tankVisualSection" class="my-5 flex flex-col items-center gap-5 sm:flex-row sm:items-stretch sm:justify-center">
                        {{-- Vertical Tank SVG + Fluid Level --}}
                        <div class="relative flex flex-col items-center">
                            <div class="relative h-64 w-36 overflow-hidden rounded-control border-2 border-border-strong bg-surface-sunken">
                                {{-- Fluid fill bar --}}
                                <div id="tankFluidBar"
                                    class="absolute inset-x-0 bottom-0 bg-primary transition-[height,background-color] duration-500 ease-out motion-reduce:transition-none"
                                    style="height: 0%;">
                                    <div class="h-1.5 w-full bg-white/30"></div>
                                </div>

                                {{-- Reference lines for Normal & Critical thresholds --}}
                                <div id="tankNormalLine" class="pointer-events-none absolute inset-x-0 border-t border-dashed border-success/80" style="bottom: 50%;">
                                    <span id="tankNormalLabel" class="absolute right-1 -top-4 rounded bg-surface/90 px-1 text-[10px] font-semibold tabular-nums text-success">
                                        Normal
                                    </span>
                                </div>
                                <div id="tankCriticalLine" class="pointer-events-none absolute inset-x-0 border-t border-dashed border-danger" style="bottom: 25%;">
                                    <span id="tankCriticalLabel" class="absolute right-1 -top-4 rounded bg-surface/90 px-1 text-[10px] font-semibold tabular-nums text-danger-text">
                                        Critical
                                    </span>
                                </div>
                            </div>
                            <span id="tankCapacityLabel" class="mt-2 text-xs tabular-nums text-text-muted">Kapasitas acuan: 20 L</span>
                        </div>

                        {{-- Live Numeric Readouts --}}
                        <div class="flex flex-1 flex-col justify-between gap-3">
                            <div class="rounded-control border border-border bg-surface-sunken p-3.5">
                                <p class="text-xs font-medium text-text-muted">Level Oli Terkini</p>
                                <p class="mt-1 flex items-baseline gap-1.5">
                                    <span id="detailOilLevelValue" class="font-signage text-5xl font-semibold leading-none tabular-nums text-text">-</span>
                                    <span id="detailOilUnit" class="text-base font-medium text-text-muted">L</span>
                                </p>
                            </div>

                            <dl class="space-y-2 rounded-control border border-border p-3 text-xs">
                                <div class="flex items-center justify-between gap-2">
                                    <dt class="text-text-muted">Raw Sensor</dt>
                                    <dd id="detailRawValue" class="font-semibold tabular-nums text-text">-</dd>
                                </div>
                                <div class="flex items-center justify-between gap-2">
                                    <dt class="text-text-muted">Device ID</dt>
                                    <dd id="detailDeviceId" class="truncate font-medium text-text">-</dd>
                                </div>
                                <div class="flex items-center justify-between gap-2">
                                    <dt class="text-text-muted">Pembaruan</dt>
                                    <dd id="detailRecordedAt" class="text-right font-medium text-text">-</dd>
                                </div>
                            </dl>
                        </div>
                    </div>

                    <div id="tankNoDataHint" class="hidden">
                        <x-ui.empty-state
                            title="Belum ada pembacaan sensor"
                            description="Kirim data JSON dari ESP32 ke endpoint POST /api/oil-logs dengan machine_number mesin ini." />
                    </div>
                </section>

                {{-- Right: Linear Regression & Historical Line Chart --}}
                <div class="space-y-6 xl:col-span-8">
                    {{-- Regression dx/dt KPI Row --}}
                    <section class="card p-5" aria-labelledby="regression-heading">
                        <div class="flex flex-wrap items-start justify-between gap-2">
                            <div>
                                <h2 id="regression-heading" class="text-base font-semibold text-text">Analisis Laju Penurunan (dx/dt)</h2>
                                <p class="text-xs text-text-muted">Regresi linear sederhana di server PHP dari data historis pada periode yang dipilih.</p>
                            </div>
                            <span id="regressionSampleBadge" class="badge badge-neutral">0 sampel</span>
                        </div>

                        <dl class="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-3">
                            <div class="rounded-control border border-border bg-surface-sunken p-3.5">
                                <dt class="text-xs font-medium text-text-muted">Kecepatan per Jam</dt>
                                <dd id="regRatePerHour" class="mt-1 font-signage text-3xl font-semibold tabular-nums text-text">-</dd>
                            </div>
                            <div class="rounded-control border border-border bg-surface-sunken p-3.5">
                                <dt class="text-xs font-medium text-text-muted">Kecepatan per Hari</dt>
                                <dd id="regRatePerDay" class="mt-1 font-signage text-3xl font-semibold tabular-nums text-text">-</dd>
                            </div>
                            <div class="rounded-control border border-border bg-surface-sunken p-3.5">
                                <dt class="text-xs font-medium text-text-muted">Estimasi ke Batas CRITICAL</dt>
                                <dd id="regDaysToCritical" class="mt-1 font-signage text-3xl font-semibold tabular-nums text-text">-</dd>
                            </div>
                        </dl>

                        <p id="regEstimateDescription" class="mt-3 text-sm text-text-muted"></p>
                    </section>

                    {{-- Line Chart Card --}}
                    <section class="card p-5" aria-labelledby="oil-chart-heading">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <h2 id="oil-chart-heading" class="text-base font-semibold text-text">
                                    Grafik Perubahan Level Oli
                                </h2>
                                <p id="oilChartSubtitle" class="text-xs text-text-muted">
                                    Garis solid menampilkan pembacaan aktual; garis putus-putus menampilkan tren regresi linear dan ambang batas.
                                </p>
                            </div>
                            <div id="chartLegend" class="flex flex-wrap items-center gap-3 text-xs text-text-muted">
                                <span class="inline-flex items-center gap-1.5">
                                    <span class="h-0.5 w-4 bg-primary" aria-hidden="true"></span>Aktual
                                </span>
                                <span class="inline-flex items-center gap-1.5">
                                    <span class="h-0.5 w-4 border-t-2 border-dashed border-text" aria-hidden="true"></span>Tren dx/dt
                                </span>
                                <span class="inline-flex items-center gap-1.5">
                                    <span class="h-0.5 w-4 border-t-2 border-dashed border-danger" aria-hidden="true"></span>Batas Critical
                                </span>
                            </div>
                        </div>

                        <div id="oilChartEmpty" class="mt-4 hidden">
                            <x-ui.empty-state
                                title="Belum ada data grafik pada periode ini"
                                description="Coba ubah pilihan Periode Grafik ke rentang waktu lebih panjang atau kirim data baru dari ESP32." />
                        </div>

                        <div id="oilChartCanvasWrapper" class="relative mt-4 h-72 sm:h-80">
                            <canvas id="oilLevelLineChart" class="block h-full w-full" role="img" aria-label="Grafik garis perubahan level oli terhadap waktu"></canvas>
                            <div id="oilChartTooltip"
                                class="pointer-events-none absolute z-10 hidden rounded-control border border-border bg-surface px-2.5 py-1.5 text-xs shadow-raised">
                            </div>
                        </div>
                    </section>
                </div>
            </div>

            {{-- Recent Logs Table --}}
            <x-ui.card id="recentLogsCard" title="Riwayat Pembacaan Sensor Terbaru" description="25 log terakhir mesin terpilih untuk verifikasi kalibrasi raw sensor dan konversi level oli." :padded="false">
                <div id="recentLogsEmpty" class="hidden p-5">
                    <x-ui.empty-state
                        title="Belum ada log tercatat"
                        description="Log pembacaan dari ESP32 untuk mesin ini akan muncul di tabel ini secara otomatis." />
                </div>

                <div id="recentLogsTableWrapper">
                    <x-ui.table>
                        <thead>
                            <tr>
                                <th>Waktu Catat</th>
                                <th>Mesin</th>
                                <th>Device ID</th>
                                <th>Level Oli</th>
                                <th>Raw Sensor</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody id="recentLogsTbody"></tbody>
                    </x-ui.table>
                </div>
            </x-ui.card>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const dataEndpoint = @json(route('oil-level-monitoring.data'));
            let state = {
                dashboard: @json($dashboard),
                machine: @json($dashboard['selected_machine_number']),
                period: @json($dashboard['period']),
                interval: @json($dashboard['interval']),
                refreshSeconds: @json($selectedRefresh),
                fleetExpanded: false,
                fleetSearch: '',
                fleetStatus: 'ALL',
            };

            let refreshTimer = null;
            let activeAbortController = null;
            let chartHitPoints = [];

            const els = {
                loadingBanner: document.getElementById('monitoringLoadingBanner'),
                errorBanner: document.getElementById('monitoringErrorBanner'),
                errorMessage: document.getElementById('monitoringErrorMessage'),
                retryFetchBtn: document.getElementById('retryFetchBtn'),
                manualRefreshBtn: document.getElementById('manualRefreshBtn'),
                refreshSelect: document.getElementById('refreshIntervalSelect'),
                machineSelector: document.getElementById('machineSelector'),
                periodSelector: document.getElementById('periodSelector'),
                intervalSelector: document.getElementById('intervalSelector'),
                fleetSearchInput: document.getElementById('fleetSearchInput'),
                fleetStatusFilter: document.getElementById('fleetStatusFilter'),
                resetFleetFilterBtn: document.getElementById('resetFleetFilterBtn'),
                fleetGrid: document.getElementById('fleetGrid'),
                fleetEmptyFilter: document.getElementById('fleetEmptyFilter'),
                fleetExpandWrapper: document.getElementById('fleetExpandWrapper'),
                toggleFleetExpandBtn: document.getElementById('toggleFleetExpandBtn'),
                sumTotal: document.getElementById('sumTotalMachines'),
                sumMonitored: document.getElementById('sumMonitored'),
                sumNormal: document.getElementById('sumNormal'),
                sumWarning: document.getElementById('sumWarning'),
                sumCritical: document.getElementById('sumCritical'),
                noMachinesEmptyState: document.getElementById('noMachinesEmptyState'),
                detailMainGrid: document.getElementById('detailMainGrid'),
                detailMachineNumber: document.getElementById('detailMachineNumber'),
                detailMachineMeta: document.getElementById('detailMachineMeta'),
                detailStatusBadge: document.getElementById('detailStatusBadge'),
                tankVisualSection: document.getElementById('tankVisualSection'),
                tankNoDataHint: document.getElementById('tankNoDataHint'),
                tankFluidBar: document.getElementById('tankFluidBar'),
                tankNormalLine: document.getElementById('tankNormalLine'),
                tankNormalLabel: document.getElementById('tankNormalLabel'),
                tankCriticalLine: document.getElementById('tankCriticalLine'),
                tankCriticalLabel: document.getElementById('tankCriticalLabel'),
                tankCapacityLabel: document.getElementById('tankCapacityLabel'),
                detailOilLevelValue: document.getElementById('detailOilLevelValue'),
                detailOilUnit: document.getElementById('detailOilUnit'),
                detailRawValue: document.getElementById('detailRawValue'),
                detailDeviceId: document.getElementById('detailDeviceId'),
                detailRecordedAt: document.getElementById('detailRecordedAt'),
                regressionSampleBadge: document.getElementById('regressionSampleBadge'),
                regRatePerHour: document.getElementById('regRatePerHour'),
                regRatePerDay: document.getElementById('regRatePerDay'),
                regDaysToCritical: document.getElementById('regDaysToCritical'),
                regEstimateDescription: document.getElementById('regEstimateDescription'),
                oilChartHeading: document.getElementById('oil-chart-heading'),
                oilChartSubtitle: document.getElementById('oilChartSubtitle'),
                oilChartEmpty: document.getElementById('oilChartEmpty'),
                oilChartCanvasWrapper: document.getElementById('oilChartCanvasWrapper'),
                oilChartCanvas: document.getElementById('oilLevelLineChart'),
                oilChartTooltip: document.getElementById('oilChartTooltip'),
                recentLogsEmpty: document.getElementById('recentLogsEmpty'),
                recentLogsTableWrapper: document.getElementById('recentLogsTableWrapper'),
                recentLogsTbody: document.getElementById('recentLogsTbody'),
            };

            function cssVar(name, fallback) {
                const val = getComputedStyle(document.documentElement).getPropertyValue(name).trim();
                return val || fallback;
            }

            function badgeClassForStatus(status) {
                if (status === 'NORMAL') return 'badge badge-success';
                if (status === 'WARNING') return 'badge badge-warning';
                if (status === 'CRITICAL') return 'badge badge-danger';
                return 'badge badge-neutral';
            }

            function fluidColorClassForStatus(status) {
                if (status === 'NORMAL') return 'bg-success';
                if (status === 'WARNING') return 'bg-warning';
                if (status === 'CRITICAL') return 'bg-danger';
                return 'bg-primary';
            }

            function escapeHtml(str) {
                return String(str ?? '')
                    .replace(/&/g, '&amp;')
                    .replace(/</g, '&lt;')
                    .replace(/>/g, '&gt;')
                    .replace(/"/g, '&quot;')
                    .replace(/'/g, '&#39;');
            }

            function setLoading(isLoading) {
                els.loadingBanner.classList.toggle('hidden', !isLoading);
                els.loadingBanner.classList.toggle('flex', isLoading);
            }

            function showError(message) {
                els.errorMessage.textContent = message || 'Gagal mengambil data sensor oli dari server.';
                els.errorBanner.classList.remove('hidden');
                els.errorBanner.classList.add('flex');
            }

            function hideError() {
                els.errorBanner.classList.add('hidden');
                els.errorBanner.classList.remove('flex');
            }

            function syncUrlParams() {
                const url = new URL(window.location.href);
                if (state.machine) url.searchParams.set('machine', state.machine);
                else url.searchParams.delete('machine');
                url.searchParams.set('period', state.period);
                url.searchParams.set('interval', state.interval);
                url.searchParams.set('refresh', String(state.refreshSeconds));
                window.history.replaceState({}, '', url.toString());
            }

            function renderSummary(summary) {
                els.sumTotal.textContent = summary.total_machines ?? 0;
                els.sumMonitored.textContent = summary.monitored_count ?? 0;
                els.sumNormal.textContent = summary.normal_count ?? 0;
                els.sumWarning.textContent = summary.warning_count ?? 0;
                els.sumCritical.textContent = summary.critical_count ?? 0;
            }

            function renderMachineSelector(fleet, selectedMachine) {
                els.machineSelector.innerHTML = '';
                fleet.forEach((item) => {
                    const opt = document.createElement('option');
                    opt.value = item.machine_number;
                    const levelSuffix = item.has_data ? ` - ${item.oil_level} ${item.unit}` : ' - Belum ada data';
                    opt.textContent = `${item.machine_number} (${item.machine_type})${levelSuffix}`;
                    opt.selected = item.machine_number === selectedMachine;
                    els.machineSelector.appendChild(opt);
                });
            }

            function renderFleet() {
                const fleet = state.dashboard.fleet || [];
                const query = state.fleetSearch.trim().toLowerCase();
                const statusFilter = state.fleetStatus;

                const filtered = fleet.filter((item) => {
                    const matchesSearch = !query || item.machine_number.toLowerCase().includes(query) ||
                        (item.machine_type && item.machine_type.toLowerCase().includes(query));
                    const matchesStatus = statusFilter === 'ALL'
                        ? true
                        : statusFilter === 'NO_DATA'
                            ? !item.has_data
                            : item.status === statusFilter;
                    return matchesSearch && matchesStatus;
                });

                const collapseLimit = 8;
                const shouldShowToggle = filtered.length > collapseLimit;
                const visibleItems = (!state.fleetExpanded && shouldShowToggle)
                    ? filtered.slice(0, collapseLimit)
                    : filtered;

                els.fleetGrid.innerHTML = '';
                els.fleetEmptyFilter.classList.toggle('hidden', filtered.length > 0);
                els.fleetExpandWrapper.classList.toggle('hidden', !shouldShowToggle);
                els.fleetExpandWrapper.classList.toggle('flex', shouldShowToggle);

                if (shouldShowToggle) {
                    els.toggleFleetExpandBtn.textContent = state.fleetExpanded
                        ? 'Ringkas daftar mesin'
                        : `Tampilkan semua (${filtered.length} mesin)`;
                }

                visibleItems.forEach((item) => {
                    const isSelected = item.machine_number === state.machine;
                    const card = document.createElement('button');
                    card.type = 'button';
                    card.className = [
                        'flex w-full flex-col justify-between gap-2 rounded-control border p-3.5 text-left transition-colors min-h-11',
                        isSelected
                            ? 'border-primary bg-primary-light/60 ring-1 ring-primary'
                            : 'border-border bg-surface hover:bg-surface-sunken',
                    ].join(' ');

                    const badgeClass = badgeClassForStatus(item.status);
                    const statusText = item.has_data ? item.status : 'NO DATA';
                    const levelText = item.has_data ? `${item.oil_level} ${item.unit}` : '-';
                    const timeText = item.has_data ? (item.recorded_at_diff || item.recorded_at_human || '') : 'Belum ada log';

                    card.innerHTML = `
                        <div class="flex w-full items-start justify-between gap-2">
                            <div class="min-w-0">
                                <p class="truncate text-sm font-semibold text-text">${escapeHtml(item.machine_number)}</p>
                                <p class="truncate text-xs text-text-muted">${escapeHtml(item.machine_type || '')}</p>
                            </div>
                            <span class="${badgeClass}">${escapeHtml(statusText)}</span>
                        </div>
                        <div class="flex w-full items-end justify-between gap-2 pt-1">
                            <span class="font-signage text-2xl font-semibold leading-none tabular-nums text-text">${escapeHtml(levelText)}</span>
                            <span class="truncate text-xs text-text-muted">${escapeHtml(timeText)}</span>
                        </div>
                    `;

                    card.addEventListener('click', () => {
                        if (state.machine !== item.machine_number) {
                            state.machine = item.machine_number;
                            els.machineSelector.value = item.machine_number;
                            fetchDashboardData();
                        }
                    });

                    els.fleetGrid.appendChild(card);
                });
            }

            function renderDetail() {
                const fleet = state.dashboard.fleet || [];
                const detail = state.dashboard.detail;

                const hasMachines = fleet.length > 0 && detail !== null;
                els.noMachinesEmptyState.classList.toggle('hidden', hasMachines);
                els.detailMainGrid.classList.toggle('hidden', !hasMachines);
                if (!hasMachines) {
                    renderRecentLogs([]);
                    return;
                }

                const machine = detail.machine;
                const latest = detail.latest;
                const thresholds = detail.thresholds;
                const unit = detail.unit || 'L';

                els.detailMachineNumber.textContent = machine.machine_number;
                els.detailMachineMeta.textContent = [machine.machine_type, machine.description].filter(Boolean).join(' · ');

                const capacity = Math.max(Number(thresholds.tank_capacity || 20), 1);
                const normalPct = Math.min(96, Math.max(4, (Number(thresholds.normal_min) / capacity) * 100));
                const critPct = Math.min(92, Math.max(4, (Number(thresholds.warning_min) / capacity) * 100));

                els.tankNormalLine.style.bottom = `${normalPct}%`;
                els.tankNormalLabel.textContent = `Normal >= ${thresholds.normal_min} ${unit}`;
                els.tankCriticalLine.style.bottom = `${critPct}%`;
                els.tankCriticalLabel.textContent = `Critical < ${thresholds.warning_min} ${unit}`;
                els.tankCapacityLabel.textContent = `Skala tangki acuan: 0 - ${capacity} ${unit}`;

                if (latest) {
                    els.tankVisualSection.classList.remove('hidden');
                    els.tankNoDataHint.classList.add('hidden');

                    els.detailStatusBadge.className = badgeClassForStatus(latest.status);
                    els.detailStatusBadge.textContent = latest.status;

                    els.tankFluidBar.className = [
                        'absolute inset-x-0 bottom-0 transition-[height,background-color] duration-500 ease-out motion-reduce:transition-none',
                        fluidColorClassForStatus(latest.status),
                    ].join(' ');
                    els.tankFluidBar.style.height = `${latest.fill_percent}%`;

                    els.detailOilLevelValue.textContent = latest.oil_level;
                    els.detailOilUnit.textContent = latest.unit;
                    els.detailRawValue.textContent = latest.raw_value !== null ? `${latest.raw_value}` : '-';
                    els.detailDeviceId.textContent = latest.device_id || '-';
                    els.detailRecordedAt.textContent = latest.recorded_at_human || '-';
                } else {
                    els.tankVisualSection.classList.add('hidden');
                    els.tankNoDataHint.classList.remove('hidden');
                    els.detailStatusBadge.className = 'badge badge-neutral';
                    els.detailStatusBadge.textContent = 'Belum Ada Data';
                }

                renderRegression(detail.regression);
                renderChart(detail);
                renderRecentLogs(detail.recent_logs || []);
            }

            function renderRegression(reg) {
                els.regressionSampleBadge.textContent = `${reg.sample_count ?? 0} sampel`;

                if (!reg.has_regression) {
                    els.regRatePerHour.textContent = '-';
                    els.regRatePerDay.textContent = '-';
                    els.regDaysToCritical.textContent = '-';
                    els.regEstimateDescription.textContent = reg.estimate_label || '';
                    return;
                }

                const unit = reg.unit || 'L';
                const hourPrefix = reg.rate_per_hour > 0 ? '+' : '';
                const dayPrefix = reg.rate_per_day > 0 ? '+' : '';

                els.regRatePerHour.textContent = `${hourPrefix}${reg.rate_per_hour} ${unit}/jam`;
                els.regRatePerDay.textContent = `${dayPrefix}${reg.rate_per_day} ${unit}/hari`;

                if (reg.is_already_critical) {
                    els.regDaysToCritical.textContent = '0 hari';
                    els.regDaysToCritical.className = 'mt-1 font-signage text-3xl font-semibold tabular-nums text-danger-text';
                } else if (reg.days_to_critical !== null) {
                    els.regDaysToCritical.textContent = `${reg.days_to_critical} hari`;
                    els.regDaysToCritical.className = reg.days_to_critical <= 2
                        ? 'mt-1 font-signage text-3xl font-semibold tabular-nums text-warning-text'
                        : 'mt-1 font-signage text-3xl font-semibold tabular-nums text-text';
                } else {
                    els.regDaysToCritical.textContent = 'Stabil';
                    els.regDaysToCritical.className = 'mt-1 font-signage text-3xl font-semibold tabular-nums text-success';
                }

                els.regEstimateDescription.textContent =
                    `${reg.estimate_label} Rentang pengamatan ${reg.span_hours} jam (batas CRITICAL < ${reg.critical_limit} ${unit}).`;
            }

            function renderChart(detail) {
                const series = detail.series || [];
                const reg = detail.regression || {};
                const thresholds = detail.thresholds || {};
                const unit = detail.unit || 'L';

                els.oilChartHeading.textContent = `Perubahan level oli ${detail.machine.machine_number} (${state.dashboard.period_label})`;
                els.oilChartSubtitle.textContent = `Resolusi: ${state.dashboard.interval_label}. Garis solid adalah pembacaan aktual, garis putus-putus adalah tren regresi dx/dt dan batas CRITICAL.`;

                const hasData = series.length > 0;
                els.oilChartEmpty.classList.toggle('hidden', hasData);
                els.oilChartCanvasWrapper.classList.toggle('hidden', !hasData);
                els.oilChartTooltip.classList.add('hidden');
                chartHitPoints = [];

                if (!hasData) {
                    return;
                }

                const canvas = els.oilChartCanvas;
                const dpr = window.devicePixelRatio || 1;
                const rect = canvas.getBoundingClientRect();
                if (rect.width <= 0 || rect.height <= 0) return;

                canvas.width = rect.width * dpr;
                canvas.height = rect.height * dpr;
                const ctx = canvas.getContext('2d');
                ctx.scale(dpr, dpr);

                const w = rect.width;
                const h = rect.height;
                const padLeft = 48;
                const padRight = 16;
                const padTop = 20;
                const padBottom = 34;

                const colors = {
                    primary: cssVar('--color-primary', '#0369a1'),
                    danger: cssVar('--color-danger', '#d32f2f'),
                    warning: cssVar('--color-warning', '#ed6c02'),
                    success: cssVar('--color-success', '#047857'),
                    grid: cssVar('--color-border', '#e2e8f0'),
                    axis: cssVar('--color-text-muted', '#5b6b80'),
                    ink: cssVar('--color-text', '#1e293b'),
                    surface: cssVar('--color-surface', '#ffffff'),
                    font: '"Instrument Sans", ui-sans-serif, system-ui, sans-serif',
                };

                ctx.clearRect(0, 0, w, h);

                const values = series.map((p) => Number(p.oil_level));
                const critVal = Number(thresholds.warning_min ?? 5);
                const maxCandidate = Math.max(...values, Number(thresholds.normal_min ?? 10), critVal);
                const minCandidate = Math.min(...values, 0);
                const yMax = Math.ceil(maxCandidate * 1.15);
                const yMin = Math.floor(Math.min(0, minCandidate));
                const yRange = Math.max(yMax - yMin, 1);

                const plotW = w - padLeft - padRight;
                const plotH = h - padTop - padBottom;
                const yOf = (v) => padTop + ((yMax - v) / yRange) * plotH;
                const xOf = (idx) => series.length === 1
                    ? padLeft + plotW / 2
                    : padLeft + (idx / (series.length - 1)) * plotW;

                // Horizontal gridlines
                ctx.strokeStyle = colors.grid;
                ctx.lineWidth = 1;
                ctx.fillStyle = colors.axis;
                ctx.font = '11px ' + colors.font;
                ctx.textAlign = 'right';
                const steps = 4;
                for (let s = 0; s <= steps; s++) {
                    const val = yMin + (yRange * s) / steps;
                    const y = Math.round(yOf(val)) + 0.5;
                    ctx.beginPath();
                    ctx.moveTo(padLeft, y);
                    ctx.lineTo(w - padRight, y);
                    ctx.stroke();
                    ctx.fillText(`${Math.round(val * 10) / 10} ${unit}`, padLeft - 6, y + 4);
                }

                // Critical threshold reference line
                const critY = Math.round(yOf(critVal)) + 0.5;
                ctx.save();
                ctx.strokeStyle = colors.danger;
                ctx.lineWidth = 1.5;
                ctx.setLineDash([5, 4]);
                ctx.beginPath();
                ctx.moveTo(padLeft, critY);
                ctx.lineTo(w - padRight, critY);
                ctx.stroke();
                ctx.restore();

                // Regression trendline if available
                if (reg.has_regression && reg.trend_start_y !== null && reg.trend_end_y !== null && series.length >= 2) {
                    ctx.save();
                    ctx.strokeStyle = colors.ink;
                    ctx.lineWidth = 1.5;
                    ctx.setLineDash([4, 4]);
                    ctx.beginPath();
                    ctx.moveTo(xOf(0), yOf(Number(reg.trend_start_y)));
                    ctx.lineTo(xOf(series.length - 1), yOf(Number(reg.trend_end_y)));
                    ctx.stroke();
                    ctx.restore();
                }

                // Line path
                ctx.strokeStyle = colors.primary;
                ctx.lineWidth = 2.25;
                ctx.lineJoin = 'round';
                ctx.lineCap = 'round';
                ctx.beginPath();
                series.forEach((p, idx) => {
                    const x = xOf(idx);
                    const y = yOf(Number(p.oil_level));
                    if (idx === 0) ctx.moveTo(x, y);
                    else ctx.lineTo(x, y);
                });
                ctx.stroke();

                // Points & hit targets
                const showDots = series.length <= 60;
                series.forEach((p, idx) => {
                    const x = xOf(idx);
                    const y = yOf(Number(p.oil_level));
                    chartHitPoints.push({ x, y, point: p });

                    if (showDots || idx === series.length - 1) {
                        ctx.beginPath();
                        ctx.arc(x, y, idx === series.length - 1 ? 4 : 2.75, 0, Math.PI * 2);
                        ctx.fillStyle = p.status === 'CRITICAL'
                            ? colors.danger
                            : p.status === 'WARNING'
                                ? colors.warning
                                : colors.primary;
                        ctx.fill();
                        ctx.strokeStyle = colors.surface;
                        ctx.lineWidth = 1.25;
                        ctx.stroke();
                    }
                });

                // X-axis tick labels (max ~5 labels to prevent overlap on mobile)
                const maxTicks = w < 480 ? 3 : 5;
                const tickStep = Math.max(1, Math.floor((series.length - 1) / Math.max(maxTicks - 1, 1)));
                ctx.fillStyle = colors.axis;
                ctx.font = '11px ' + colors.font;
                ctx.textAlign = 'center';

                for (let idx = 0; idx < series.length; idx += tickStep) {
                    const x = xOf(idx);
                    ctx.fillText(series[idx].label, x, h - 10);
                }
                if (series.length > 1 && (series.length - 1) % tickStep !== 0) {
                    const lastX = xOf(series.length - 1);
                    ctx.textAlign = 'right';
                    ctx.fillText(series[series.length - 1].label, lastX, h - 10);
                }
            }

            function handleChartPointer(clientX, clientY) {
                if (chartHitPoints.length === 0) return;
                const rect = els.oilChartCanvas.getBoundingClientRect();
                const px = clientX - rect.left;
                const py = clientY - rect.top;

                let nearest = null;
                let minDist = Infinity;
                chartHitPoints.forEach((hp) => {
                    const d = Math.hypot(hp.x - px, hp.y - py);
                    if (d < minDist) {
                        minDist = d;
                        nearest = hp;
                    }
                });

                if (!nearest || minDist > 42) {
                    els.oilChartTooltip.classList.add('hidden');
                    return;
                }

                const unit = state.dashboard.detail?.unit || 'L';
                const p = nearest.point;
                const rawLine = p.raw_value !== null ? `<div>Raw: ${escapeHtml(p.raw_value)}</div>` : '';
                els.oilChartTooltip.innerHTML = `
                    <div class="font-semibold text-text">${escapeHtml(p.oil_level)} ${escapeHtml(unit)} (${escapeHtml(p.status)})</div>
                    ${rawLine}
                    <div class="text-text-muted">${escapeHtml(p.label)}</div>
                `;
                els.oilChartTooltip.classList.remove('hidden');

                const left = Math.min(Math.max(8, nearest.x + 10), Math.max(8, rect.width - 150));
                const top = Math.max(8, nearest.y - 44);
                els.oilChartTooltip.style.left = `${left}px`;
                els.oilChartTooltip.style.top = `${top}px`;
            }

            function renderRecentLogs(logs) {
                const hasLogs = logs.length > 0;
                els.recentLogsEmpty.classList.toggle('hidden', hasLogs);
                els.recentLogsTableWrapper.classList.toggle('hidden', !hasLogs);
                els.recentLogsTbody.innerHTML = '';

                logs.forEach((log) => {
                    const tr = document.createElement('tr');
                    tr.innerHTML = `
                        <td class="whitespace-nowrap">${escapeHtml(log.recorded_at_human || '-')}</td>
                        <td class="font-medium">${escapeHtml(log.machine_number)}</td>
                        <td>${escapeHtml(log.device_id || '-')}</td>
                        <td class="font-semibold tabular-nums">${escapeHtml(log.oil_level)} ${escapeHtml(log.unit)}</td>
                        <td class="tabular-nums">${log.raw_value !== null ? escapeHtml(log.raw_value) : '-'}</td>
                        <td><span class="${badgeClassForStatus(log.status)}">${escapeHtml(log.status)}</span></td>
                    `;
                    els.recentLogsTbody.appendChild(tr);
                });
            }

            function renderAll() {
                renderSummary(state.dashboard.summary || {});
                renderMachineSelector(state.dashboard.fleet || [], state.machine);
                renderFleet();
                renderDetail();
                syncUrlParams();
            }

            async function fetchDashboardData() {
                if (activeAbortController) {
                    activeAbortController.abort();
                }
                activeAbortController = new AbortController();

                setLoading(true);
                hideError();

                try {
                    const params = new URLSearchParams();
                    if (state.machine) params.set('machine', state.machine);
                    params.set('period', state.period);
                    params.set('interval', state.interval);

                    const res = await fetch(`${dataEndpoint}?${params.toString()}`, {
                        headers: { 'Accept': 'application/json' },
                        signal: activeAbortController.signal,
                    });

                    if (!res.ok) {
                        throw new Error(`HTTP ${res.status}`);
                    }

                    const payload = await res.json();
                    state.dashboard = payload;
                    state.machine = payload.selected_machine_number;
                    state.period = payload.period;
                    state.interval = payload.interval;

                    renderAll();
                } catch (err) {
                    if (err && err.name === 'AbortError') return;
                    showError('Gagal memperbarui data sensor oli. Periksa koneksi jaringan lalu coba lagi.');
                } finally {
                    setLoading(false);
                }
            }

            function setupRefreshTimer() {
                if (refreshTimer) {
                    clearInterval(refreshTimer);
                    refreshTimer = null;
                }
                if (state.refreshSeconds > 0) {
                    refreshTimer = setInterval(fetchDashboardData, state.refreshSeconds * 1000);
                }
            }

            els.machineSelector.addEventListener('change', (e) => {
                state.machine = e.target.value;
                fetchDashboardData();
            });

            els.periodSelector.addEventListener('change', (e) => {
                state.period = e.target.value;
                fetchDashboardData();
            });

            els.intervalSelector.addEventListener('change', (e) => {
                state.interval = e.target.value;
                fetchDashboardData();
            });

            els.refreshSelect.addEventListener('change', (e) => {
                state.refreshSeconds = Number(e.target.value) || 0;
                syncUrlParams();
                setupRefreshTimer();
            });

            els.manualRefreshBtn.addEventListener('click', fetchDashboardData);
            els.retryFetchBtn.addEventListener('click', fetchDashboardData);

            els.fleetSearchInput.addEventListener('input', (e) => {
                state.fleetSearch = e.target.value;
                renderFleet();
            });

            els.fleetStatusFilter.addEventListener('change', (e) => {
                state.fleetStatus = e.target.value;
                renderFleet();
            });

            els.resetFleetFilterBtn.addEventListener('click', () => {
                state.fleetSearch = '';
                state.fleetStatus = 'ALL';
                els.fleetSearchInput.value = '';
                els.fleetStatusFilter.value = 'ALL';
                renderFleet();
            });

            els.toggleFleetExpandBtn.addEventListener('click', () => {
                state.fleetExpanded = !state.fleetExpanded;
                renderFleet();
            });

            els.oilChartCanvas.addEventListener('mousemove', (e) => handleChartPointer(e.clientX, e.clientY));
            els.oilChartCanvas.addEventListener('click', (e) => handleChartPointer(e.clientX, e.clientY));
            els.oilChartCanvas.addEventListener('mouseleave', () => els.oilChartTooltip.classList.add('hidden'));

            (document.fonts ? document.fonts.ready : Promise.resolve()).then(() => {
                renderAll();
                setupRefreshTimer();
            });

            let resizeTimer;
            window.addEventListener('resize', () => {
                clearTimeout(resizeTimer);
                resizeTimer = setTimeout(() => {
                    if (state.dashboard.detail) {
                        renderChart(state.dashboard.detail);
                    }
                }, 150);
            });
        });
    </script>
@endsection
