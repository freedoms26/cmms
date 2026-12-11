@extends('layouts.app')

@php
    $fullWidth = true;
    $machine = $detail['machine'];
@endphp

@section('content')
    <div id="oil-detail-app" class="space-y-6">
        <x-ui.page-header
            :title="'Detail Oil Level: ' . $machine['machine_number']"
            :description="$machine['area'] . ' · ' . $machine['machine_type'] . ($machine['description'] ? ' · ' . $machine['description'] : '')">
            <x-slot:actions>
                <div class="flex flex-wrap items-center gap-2">
                    <x-ui.button id="backToOverviewBtn" variant="outline" href="{{ route('oil-level-monitoring.index', ['area' => $machine['area'], 'refresh' => $selectedRefresh]) }}">
                        Kembali ke Overview
                    </x-ui.button>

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
                </div>
            </x-slot:actions>
        </x-ui.page-header>

        {{-- Loading & Error states (R-27) --}}
        <div id="monitoringLoadingBanner" class="hidden items-center gap-2 rounded-control border border-info/30 bg-info-light px-4 py-2.5 text-sm text-info" role="status" aria-live="polite">
            <span class="h-2.5 w-2.5 rounded-full bg-info" aria-hidden="true"></span>
            <span>Memuat data sensor terbaru...</span>
        </div>

        <div id="monitoringErrorBanner" class="hidden flex-wrap items-center justify-between gap-3 rounded-control border border-danger/40 bg-danger-light px-4 py-3 text-sm text-danger-text" role="alert">
            <span id="monitoringErrorMessage">Gagal mengambil data sensor dari server.</span>
            <x-ui.button type="button" id="retryFetchBtn" size="sm" variant="danger">Coba muat ulang</x-ui.button>
        </div>

        {{-- Offline / Anomaly Banner --}}
        <div id="statusNoticeBanner" class="hidden rounded-control border px-4 py-3 text-sm" role="status"></div>

        {{-- Period & Interval Controls --}}
        <section class="card p-4 sm:p-5" aria-label="Kontrol periode dan resolusi grafik">
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div>
                    <label for="periodSelector" class="mb-1.5 block text-xs font-semibold text-text-muted">Periode Grafik &amp; Regresi</label>
                    <select id="periodSelector"
                        class="min-h-11 w-full rounded-control border border-border-strong bg-surface px-3 text-sm text-text lg:min-h-9">
                        @foreach ($periods as $key => $cfg)
                            <option value="{{ $key }}" {{ $detail['period'] === $key ? 'selected' : '' }}>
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
                            <option value="{{ $key }}" {{ $detail['interval'] === $key ? 'selected' : '' }}>
                                {{ $cfg['label'] }}
                            </option>
                        @endforeach
                    </select>
                </div>
            </div>
        </section>

        {{-- Main Detail Grid --}}
        <div class="grid grid-cols-1 gap-6 xl:grid-cols-12">
            {{-- Left: Vertical Tank Indicator --}}
            <section class="card flex flex-col justify-between p-5 xl:col-span-4" aria-labelledby="tank-card-heading">
                <div class="flex flex-wrap items-start justify-between gap-2">
                    <div class="min-w-0">
                        <h2 id="tank-card-heading" class="text-base font-semibold text-text">
                            Indikator Tangki <span class="font-signage text-lg">{{ $machine['machine_number'] }}</span>
                        </h2>
                        <p class="mt-0.5 text-xs text-text-muted">Timeout offline: {{ $detail['offline_timeout_minutes'] }} menit</p>
                    </div>
                    <span id="detailStatusBadge" class="badge badge-neutral">Belum Ada Data</span>
                </div>

                <div id="tankVisualSection" class="my-5 flex flex-col items-center gap-5 sm:flex-row sm:items-stretch sm:justify-center">
                    <div class="relative flex flex-col items-center">
                        <div class="relative h-64 w-36 overflow-hidden rounded-control border-2 border-border-strong bg-surface-sunken">
                            <div id="tankFluidBar"
                                class="absolute inset-x-0 bottom-0 bg-primary transition-[height,background-color] duration-500 ease-out motion-reduce:transition-none"
                                style="height: 0%;">
                                <div class="h-1.5 w-full bg-white/30"></div>
                            </div>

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
                        <span id="tankCapacityLabel" class="mt-2 text-xs tabular-nums text-text-muted">Skala tangki: 0 - 60 cm</span>
                    </div>

                    <div class="flex flex-1 flex-col justify-between gap-3">
                        <div class="rounded-control border border-border bg-surface-sunken p-3.5">
                            <p class="text-xs font-medium text-text-muted">Pembacaan Terakhir</p>
                            <p class="mt-1 flex items-baseline gap-1.5">
                                <span id="detailOilLevelValue" class="font-signage text-5xl font-semibold leading-none tabular-nums text-text">-</span>
                                <span id="detailOilUnit" class="text-base font-medium text-text-muted">cm</span>
                            </p>
                            <p id="detailValidFallback" class="mt-1.5 hidden text-xs font-medium text-info"></p>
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

            {{-- Right: Linear Regression dx/dt & Line Chart --}}
            <div class="space-y-6 xl:col-span-8">
                <section class="card p-5" aria-labelledby="regression-heading">
                    <div class="flex flex-wrap items-start justify-between gap-2">
                        <div>
                            <h2 id="regression-heading" class="text-base font-semibold text-text">Analisis Laju Penurunan (dx/dt)</h2>
                            <p class="text-xs text-text-muted">Regresi linear sederhana dari pembacaan valid (log anomali bak miring otomatis dikecualikan).</p>
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            <span id="regressionAnomalyBadge" class="badge badge-info hidden">0 anomali dikecualikan</span>
                            <span id="regressionSampleBadge" class="badge badge-neutral">0 sampel valid</span>
                        </div>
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

                <section class="card p-5" aria-labelledby="oil-chart-heading">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <h2 id="oil-chart-heading" class="text-base font-semibold text-text">
                                Grafik Perubahan Level Oli
                            </h2>
                            <p id="oilChartSubtitle" class="text-xs text-text-muted">
                                Garis biru adalah data valid, garis putus-putus hitam adalah tren regresi dx/dt, titik biru berongga adalah anomali yang dikecualikan.
                            </p>
                        </div>
                        <div class="flex flex-wrap items-center gap-3 text-xs text-text-muted">
                            <span class="inline-flex items-center gap-1.5">
                                <span class="h-0.5 w-4 bg-primary" aria-hidden="true"></span>Data Valid
                            </span>
                            <span class="inline-flex items-center gap-1.5">
                                <span class="h-0.5 w-4 border-t-2 border-dashed border-text" aria-hidden="true"></span>Tren dx/dt
                            </span>
                            <span class="inline-flex items-center gap-1.5">
                                <span class="h-0.5 w-4 border-t-2 border-dashed border-danger" aria-hidden="true"></span>Batas Critical
                            </span>
                            <span class="inline-flex items-center gap-1.5">
                                <span class="h-2.5 w-2.5 rounded-full border-2 border-info bg-surface" aria-hidden="true"></span>Anomali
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
        <x-ui.card title="Riwayat Pembacaan Sensor Terbaru" description="25 log terakhir untuk verifikasi kalibrasi sensor, status, dan catatan anomali bak miring." :padded="false">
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
                            <th>Device ID</th>
                            <th>Level Oli</th>
                            <th>Raw Sensor</th>
                            <th>Status</th>
                            <th>Keterangan</th>
                        </tr>
                    </thead>
                    <tbody id="recentLogsTbody"></tbody>
                </x-ui.table>
            </div>
        </x-ui.card>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const dataEndpoint = @json(route('oil-level-monitoring.data', ['machine' => $machine['machine_number']]));
            let state = {
                detail: @json($detail),
                period: @json($detail['period']),
                interval: @json($detail['interval']),
                refreshSeconds: @json($selectedRefresh),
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
                backToOverviewBtn: document.getElementById('backToOverviewBtn'),
                periodSelector: document.getElementById('periodSelector'),
                intervalSelector: document.getElementById('intervalSelector'),
                statusNoticeBanner: document.getElementById('statusNoticeBanner'),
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
                detailValidFallback: document.getElementById('detailValidFallback'),
                detailRawValue: document.getElementById('detailRawValue'),
                detailDeviceId: document.getElementById('detailDeviceId'),
                detailRecordedAt: document.getElementById('detailRecordedAt'),
                regressionAnomalyBadge: document.getElementById('regressionAnomalyBadge'),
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

            function badgeClassForTone(tone) {
                return `badge badge-${tone || 'neutral'}`;
            }

            function badgeToneForStatus(status) {
                if (status === 'NORMAL') return 'success';
                if (status === 'WARNING') return 'warning';
                if (status === 'CRITICAL') return 'danger';
                if (status === 'ANOMALY' || status === 'ANOMALI') return 'info';
                return 'neutral';
            }

            function fluidColorClassForStatus(status) {
                if (status === 'NORMAL') return 'bg-success';
                if (status === 'WARNING') return 'bg-warning';
                if (status === 'CRITICAL') return 'bg-danger';
                if (status === 'ANOMALY') return 'bg-info';
                if (status === 'OFFLINE') return 'bg-neutral-400';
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
                els.errorMessage.textContent = message || 'Gagal mengambil data sensor dari server.';
                els.errorBanner.classList.remove('hidden');
                els.errorBanner.classList.add('flex');
            }

            function hideError() {
                els.errorBanner.classList.add('hidden');
                els.errorBanner.classList.remove('flex');
            }

            function syncUrlParams() {
                const url = new URL(window.location.href);
                url.searchParams.set('period', state.period);
                url.searchParams.set('interval', state.interval);
                url.searchParams.set('refresh', String(state.refreshSeconds));
                window.history.replaceState({}, '', url.toString());

                if (els.backToOverviewBtn) {
                    const backUrl = new URL(els.backToOverviewBtn.getAttribute('href'), window.location.origin);
                    backUrl.searchParams.set('refresh', String(state.refreshSeconds));
                    els.backToOverviewBtn.setAttribute('href', backUrl.toString());
                }
            }

            function renderDetail() {
                const detail = state.detail;
                const latest = detail.latest;
                const thresholds = detail.thresholds;
                const unit = detail.unit || 'cm';

                const capacity = Math.max(Number(thresholds.tank_capacity || 60), 1);
                const normalPct = Math.min(96, Math.max(4, (Number(thresholds.normal_min) / capacity) * 100));
                const critPct = Math.min(92, Math.max(4, (Number(thresholds.warning_min) / capacity) * 100));

                els.tankNormalLine.style.bottom = `${normalPct}%`;
                els.tankNormalLabel.textContent = `Normal >= ${thresholds.normal_min} ${unit}`;
                els.tankCriticalLine.style.bottom = `${critPct}%`;
                els.tankCriticalLabel.textContent = `Critical < ${thresholds.warning_min} ${unit}`;
                els.tankCapacityLabel.textContent = `Skala tangki acuan: 0 - ${capacity} ${unit}`;

                els.statusNoticeBanner.classList.add('hidden');
                els.detailValidFallback.classList.add('hidden');

                if (latest) {
                    els.tankVisualSection.classList.remove('hidden');
                    els.tankNoDataHint.classList.add('hidden');

                    els.detailStatusBadge.className = badgeClassForTone(latest.badge_tone);
                    els.detailStatusBadge.textContent = latest.status_label;

                    els.tankFluidBar.className = [
                        'absolute inset-x-0 bottom-0 transition-[height,background-color] duration-500 ease-out motion-reduce:transition-none',
                        fluidColorClassForStatus(latest.effective_status),
                    ].join(' ');
                    els.tankFluidBar.style.height = `${latest.fill_percent}%`;

                    els.detailOilLevelValue.textContent = latest.oil_level;
                    els.detailOilUnit.textContent = latest.unit;
                    els.detailRawValue.textContent = latest.raw_value !== null ? `${latest.raw_value}` : '-';
                    els.detailDeviceId.textContent = latest.device_id || '-';
                    els.detailRecordedAt.textContent = latest.recorded_at_human || '-';

                    if (latest.is_offline) {
                        els.statusNoticeBanner.className = 'rounded-control border border-border-strong bg-surface-muted px-4 py-3 text-sm text-text';
                        els.statusNoticeBanner.textContent = `Sensor OFFLINE: ${latest.offline_since_text}.`;
                        els.statusNoticeBanner.classList.remove('hidden');
                    } else if (latest.is_anomaly) {
                        const validNote = latest.valid_oil_level !== null
                            ? ` Level valid terakhir: ${latest.valid_oil_level} ${latest.valid_unit} (${latest.valid_recorded_at_human}).`
                            : '';
                        els.statusNoticeBanner.className = 'alert alert-info';
                        els.statusNoticeBanner.textContent = `ANOMALI terdeteksi (tidak memicu alarm CRITICAL): ${latest.anomaly_reason}${validNote}`;
                        els.statusNoticeBanner.classList.remove('hidden');

                        if (latest.valid_oil_level !== null) {
                            els.detailValidFallback.textContent = `Level valid terakhir: ${latest.valid_oil_level} ${latest.valid_unit}`;
                            els.detailValidFallback.classList.remove('hidden');
                        }
                    }
                } else {
                    els.tankVisualSection.classList.add('hidden');
                    els.tankNoDataHint.classList.remove('hidden');
                    els.detailStatusBadge.className = 'badge badge-neutral';
                    els.detailStatusBadge.textContent = 'NO DATA';
                }

                renderRegression(detail.regression);
                renderChart(detail);
                renderRecentLogs(detail.recent_logs || []);
            }

            function renderRegression(reg) {
                els.regressionSampleBadge.textContent = `${reg.sample_count ?? 0} sampel valid`;

                const excluded = Number(reg.excluded_anomaly_count || 0);
                els.regressionAnomalyBadge.classList.toggle('hidden', excluded === 0);
                if (excluded > 0) {
                    els.regressionAnomalyBadge.textContent = `${excluded} anomali dikecualikan`;
                }

                if (!reg.has_regression) {
                    els.regRatePerHour.textContent = '-';
                    els.regRatePerDay.textContent = '-';
                    els.regDaysToCritical.textContent = '-';
                    els.regDaysToCritical.className = 'mt-1 font-signage text-3xl font-semibold tabular-nums text-text';
                    els.regEstimateDescription.textContent = reg.estimate_label || '';
                    return;
                }

                const unit = reg.unit || 'cm';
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
                const anomalies = detail.anomalies || [];
                const reg = detail.regression || {};
                const thresholds = detail.thresholds || {};
                const unit = detail.unit || 'cm';

                els.oilChartHeading.textContent = `Perubahan level oli ${detail.machine.machine_number} (${detail.period_label})`;
                els.oilChartSubtitle.textContent = `Resolusi: ${detail.interval_label}. Garis solid adalah pembacaan valid; titik berongga biru adalah anomali yang dikecualikan dari regresi.`;

                const hasData = series.length > 0 || anomalies.length > 0;
                els.oilChartEmpty.classList.toggle('hidden', hasData);
                els.oilChartCanvasWrapper.classList.toggle('hidden', !hasData);
                els.oilChartTooltip.classList.add('hidden');
                chartHitPoints = [];

                if (!hasData) return;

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
                const padLeft = 50;
                const padRight = 16;
                const padTop = 20;
                const padBottom = 34;

                const colors = {
                    primary: cssVar('--color-primary', '#0369a1'),
                    info: cssVar('--color-info', '#1e40af'),
                    danger: cssVar('--color-danger', '#d32f2f'),
                    warning: cssVar('--color-warning', '#ed6c02'),
                    grid: cssVar('--color-border', '#e2e8f0'),
                    axis: cssVar('--color-text-muted', '#5b6b80'),
                    ink: cssVar('--color-text', '#1e293b'),
                    surface: cssVar('--color-surface', '#ffffff'),
                    font: '"Instrument Sans", ui-sans-serif, system-ui, sans-serif',
                };

                ctx.clearRect(0, 0, w, h);

                const allValues = [
                    ...series.map((p) => Number(p.oil_level)),
                    ...anomalies.map((a) => Number(a.oil_level)),
                ];
                const critVal = Number(thresholds.warning_min ?? 5);
                const maxCandidate = Math.max(...allValues, Number(thresholds.normal_min ?? 10), critVal);
                const minCandidate = Math.min(...allValues, 0);
                const yMax = Math.ceil(maxCandidate * 1.15);
                const yMin = Math.floor(Math.min(0, minCandidate));
                const yRange = Math.max(yMax - yMin, 1);

                const plotW = w - padLeft - padRight;
                const plotH = h - padTop - padBottom;
                const yOf = (v) => padTop + ((yMax - v) / yRange) * plotH;

                const allTimestamps = [
                    ...series.map((p) => Date.parse(p.timestamp)),
                    ...anomalies.map((a) => Date.parse(a.timestamp)),
                ].filter((t) => !Number.isNaN(t));

                const tMin = Math.min(...allTimestamps);
                const tMax = Math.max(...allTimestamps);
                const tRange = tMax - tMin;

                const xOfTs = (iso) => {
                    const t = Date.parse(iso);
                    if (Number.isNaN(t) || tRange <= 0) return padLeft + plotW / 2;
                    return padLeft + ((t - tMin) / tRange) * plotW;
                };

                // Gridlines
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

                // Critical line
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

                // Regression trendline over valid series
                if (reg.has_regression && reg.trend_start_y !== null && reg.trend_end_y !== null && series.length >= 2) {
                    ctx.save();
                    ctx.strokeStyle = colors.ink;
                    ctx.lineWidth = 1.5;
                    ctx.setLineDash([4, 4]);
                    ctx.beginPath();
                    ctx.moveTo(xOfTs(series[0].timestamp), yOf(Number(reg.trend_start_y)));
                    ctx.lineTo(xOfTs(series[series.length - 1].timestamp), yOf(Number(reg.trend_end_y)));
                    ctx.stroke();
                    ctx.restore();
                }

                // Valid data polyline
                if (series.length > 0) {
                    ctx.strokeStyle = colors.primary;
                    ctx.lineWidth = 2.25;
                    ctx.lineJoin = 'round';
                    ctx.lineCap = 'round';
                    ctx.beginPath();
                    series.forEach((p, idx) => {
                        const x = xOfTs(p.timestamp);
                        const y = yOf(Number(p.oil_level));
                        if (idx === 0) ctx.moveTo(x, y);
                        else ctx.lineTo(x, y);
                    });
                    ctx.stroke();
                }

                // Valid points
                const showDots = series.length <= 60;
                series.forEach((p, idx) => {
                    const x = xOfTs(p.timestamp);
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

                // Excluded anomaly markers (hollow info circles)
                anomalies.forEach((a) => {
                    const x = xOfTs(a.timestamp);
                    const y = yOf(Number(a.oil_level));
                    chartHitPoints.push({ x, y, point: a });

                    ctx.beginPath();
                    ctx.arc(x, y, 4.5, 0, Math.PI * 2);
                    ctx.fillStyle = colors.surface;
                    ctx.fill();
                    ctx.strokeStyle = colors.info;
                    ctx.lineWidth = 2;
                    ctx.stroke();
                });

                // X-axis labels
                const axisPoints = series.length > 0 ? series : anomalies;
                const maxTicks = w < 480 ? 3 : 5;
                const tickStep = Math.max(1, Math.floor((axisPoints.length - 1) / Math.max(maxTicks - 1, 1)));
                ctx.fillStyle = colors.axis;
                ctx.font = '11px ' + colors.font;
                ctx.textAlign = 'center';

                for (let idx = 0; idx < axisPoints.length; idx += tickStep) {
                    const x = xOfTs(axisPoints[idx].timestamp);
                    ctx.fillText(axisPoints[idx].label, x, h - 10);
                }
                if (axisPoints.length > 1 && (axisPoints.length - 1) % tickStep !== 0) {
                    const last = axisPoints[axisPoints.length - 1];
                    ctx.textAlign = 'right';
                    ctx.fillText(last.label, xOfTs(last.timestamp), h - 10);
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

                const unit = state.detail.unit || 'cm';
                const p = nearest.point;
                const statusLabel = p.status === 'ANOMALY' ? 'ANOMALI (Dikecualikan)' : p.status;
                const rawLine = p.raw_value !== null ? `<div>Raw: ${escapeHtml(p.raw_value)}</div>` : '';
                const reasonLine = p.anomaly_reason ? `<div class="text-info">${escapeHtml(p.anomaly_reason)}</div>` : '';

                els.oilChartTooltip.innerHTML = `
                    <div class="font-semibold text-text">${escapeHtml(p.oil_level)} ${escapeHtml(unit)} (${escapeHtml(statusLabel)})</div>
                    ${rawLine}
                    ${reasonLine}
                    <div class="text-text-muted">${escapeHtml(p.label)}</div>
                `;
                els.oilChartTooltip.classList.remove('hidden');

                const left = Math.min(Math.max(8, nearest.x + 10), Math.max(8, rect.width - 190));
                const top = Math.max(8, nearest.y - 48);
                els.oilChartTooltip.style.left = `${left}px`;
                els.oilChartTooltip.style.top = `${top}px`;
            }

            function renderRecentLogs(logs) {
                const hasLogs = logs.length > 0;
                els.recentLogsEmpty.classList.toggle('hidden', hasLogs);
                els.recentLogsTableWrapper.classList.toggle('hidden', !hasLogs);
                els.recentLogsTbody.innerHTML = '';

                logs.forEach((log) => {
                    const tone = badgeToneForStatus(log.status);
                    const statusLabel = log.status === 'ANOMALY' ? 'ANOMALI' : log.status;
                    const note = log.is_anomaly ? (log.anomaly_reason || 'Anomali bak miring (dikecualikan dari regresi)') : 'Normal tracking';
                    const tr = document.createElement('tr');
                    tr.innerHTML = `
                        <td class="whitespace-nowrap">${escapeHtml(log.recorded_at_human || '-')}</td>
                        <td>${escapeHtml(log.device_id || '-')}</td>
                        <td class="font-semibold tabular-nums">${escapeHtml(log.oil_level)} ${escapeHtml(log.unit)}</td>
                        <td class="tabular-nums">${log.raw_value !== null ? escapeHtml(log.raw_value) : '-'}</td>
                        <td><span class="${badgeClassForTone(tone)}">${escapeHtml(statusLabel)}</span></td>
                        <td class="text-xs ${log.is_anomaly ? 'text-info font-medium' : 'text-text-muted'}">${escapeHtml(note)}</td>
                    `;
                    els.recentLogsTbody.appendChild(tr);
                });
            }

            async function fetchDetailData() {
                if (activeAbortController) {
                    activeAbortController.abort();
                }
                activeAbortController = new AbortController();

                setLoading(true);
                hideError();

                try {
                    const params = new URLSearchParams();
                    params.set('period', state.period);
                    params.set('interval', state.interval);

                    const res = await fetch(`${dataEndpoint}?${params.toString()}`, {
                        headers: { 'Accept': 'application/json' },
                        signal: activeAbortController.signal,
                    });

                    if (!res.ok) {
                        throw new Error(`HTTP ${res.status}`);
                    }

                    state.detail = await res.json();
                    state.period = state.detail.period;
                    state.interval = state.detail.interval;
                    syncUrlParams();
                    renderDetail();
                } catch (err) {
                    if (err && err.name === 'AbortError') return;
                    showError('Gagal memperbarui data sensor. Periksa koneksi jaringan lalu coba lagi.');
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
                    refreshTimer = setInterval(fetchDetailData, state.refreshSeconds * 1000);
                }
            }

            els.periodSelector.addEventListener('change', (e) => {
                state.period = e.target.value;
                fetchDetailData();
            });

            els.intervalSelector.addEventListener('change', (e) => {
                state.interval = e.target.value;
                fetchDetailData();
            });

            els.refreshSelect.addEventListener('change', (e) => {
                state.refreshSeconds = Number(e.target.value) || 0;
                syncUrlParams();
                setupRefreshTimer();
            });

            els.manualRefreshBtn.addEventListener('click', fetchDetailData);
            els.retryFetchBtn.addEventListener('click', fetchDetailData);

            els.oilChartCanvas.addEventListener('mousemove', (e) => handleChartPointer(e.clientX, e.clientY));
            els.oilChartCanvas.addEventListener('click', (e) => handleChartPointer(e.clientX, e.clientY));
            els.oilChartCanvas.addEventListener('mouseleave', () => els.oilChartTooltip.classList.add('hidden'));

            (document.fonts ? document.fonts.ready : Promise.resolve()).then(() => {
                renderDetail();
                syncUrlParams();
                setupRefreshTimer();
            });

            let resizeTimer;
            window.addEventListener('resize', () => {
                clearTimeout(resizeTimer);
                resizeTimer = setTimeout(() => renderChart(state.detail), 150);
            });
        });
    </script>
@endsection
