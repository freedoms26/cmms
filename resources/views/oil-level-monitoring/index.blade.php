@extends('layouts.app')

@php
    $fullWidth = true;
    $summary = $overview['summary'];
    $filters = $overview['filters'];
    $areaLabel = $overview['selected_area'] === 'ALL' ? 'Semua Area' : $overview['selected_area'];
@endphp

@section('content')
    <div id="oil-overview-app" class="space-y-6">
        <x-ui.page-header
            title="Oil Level Monitoring"
            :description="$areaLabel . ' · Ringkasan level oli sensor ESP32 (timeout offline ' . $overview['offline_timeout_minutes'] . ' menit)'">
            <x-slot:actions>
                <div class="flex flex-wrap items-center gap-2">
                    <div class="flex items-center gap-2">
                        <label for="overviewRefreshSelect" class="text-xs font-medium text-text-muted">Auto-refresh</label>
                        <select id="overviewRefreshSelect"
                            class="min-h-11 rounded-control border border-border-strong bg-surface px-2.5 text-sm text-text lg:min-h-9">
                            @foreach ($refreshOptions as $seconds => $label)
                                <option value="{{ $seconds }}" {{ $selectedRefresh === (int) $seconds ? 'selected' : '' }}>
                                    {{ $label }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <x-ui.button type="button" id="overviewManualRefreshBtn" variant="outline">
                        Muat Ulang
                    </x-ui.button>

                    @if (auth()->user()->hasArea('WWD'))
                        <x-ui.button variant="outline" href="{{ route('oil-audits.scan') }}">
                            Buka Oil Audit
                        </x-ui.button>
                    @endif
                </div>
            </x-slot:actions>
        </x-ui.page-header>

        <div id="overviewErrorBanner" class="hidden flex-wrap items-center justify-between gap-3 rounded-control border border-danger/40 bg-danger-light px-4 py-3 text-sm text-danger-text" role="alert">
            <span id="overviewErrorMessage">Gagal memperbarui data overview dari server.</span>
            <x-ui.button type="button" id="overviewRetryBtn" size="sm" variant="danger">Coba muat ulang</x-ui.button>
        </div>

        {{-- Summary Armada --}}
        <section class="card p-4 sm:p-5" aria-labelledby="fleet-summary-heading">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 id="fleet-summary-heading" class="text-sm font-semibold text-text">Status Armada Mesin</h2>
                <span class="text-xs text-text-muted">
                    Area aktif: <span id="overviewActiveArea">{{ $areaLabel }}</span>
                    <span id="overviewLastSync" class="ml-2 tabular-nums"></span>
                </span>
            </div>

            <dl class="mt-3 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
                <div class="rounded-control border border-border bg-surface-sunken p-3">
                    <dt class="text-xs font-medium text-text-muted">Total Mesin</dt>
                    <dd id="sumTotalMachines" class="mt-1 font-signage text-3xl font-semibold tabular-nums text-text">{{ $summary['total_machines'] }}</dd>
                </div>
                <div class="rounded-control border border-border bg-surface-sunken p-3">
                    <dt class="text-xs font-medium text-text-muted">Terpasang Sensor</dt>
                    <dd id="sumMonitored" class="mt-1 font-signage text-3xl font-semibold tabular-nums text-text">{{ $summary['monitored_count'] }}</dd>
                </div>
                <div class="rounded-control border border-border bg-surface-sunken p-3">
                    <dt class="flex items-center gap-2 text-xs font-medium text-text-muted">
                        <span class="h-2 w-2 rounded-full bg-success" aria-hidden="true"></span>Normal
                    </dt>
                    <dd id="sumNormal" class="mt-1 font-signage text-3xl font-semibold tabular-nums text-text">{{ $summary['normal_count'] }}</dd>
                </div>
                <div class="rounded-control border border-border bg-surface-sunken p-3">
                    <dt class="flex items-center gap-2 text-xs font-medium text-text-muted">
                        <span class="h-2 w-2 rounded-full bg-warning" aria-hidden="true"></span>Warning
                    </dt>
                    <dd id="sumWarning" class="mt-1 font-signage text-3xl font-semibold tabular-nums text-text">{{ $summary['warning_count'] }}</dd>
                </div>
                <div class="rounded-control border border-border bg-surface-sunken p-3">
                    <dt class="flex items-center gap-2 text-xs font-medium text-text-muted">
                        <span class="h-2 w-2 rounded-full bg-danger" aria-hidden="true"></span>Critical
                    </dt>
                    <dd id="sumCritical" class="mt-1 font-signage text-3xl font-semibold tabular-nums text-text">{{ $summary['critical_count'] }}</dd>
                </div>
                <div class="rounded-control border border-border bg-surface-sunken p-3">
                    <dt class="flex items-center gap-2 text-xs font-medium text-text-muted">
                        <span class="h-2 w-2 rounded-full bg-neutral-400" aria-hidden="true"></span>Offline / No Signal
                    </dt>
                    <dd id="sumOffline" class="mt-1 font-signage text-3xl font-semibold tabular-nums text-text">{{ $summary['offline_count'] }}</dd>
                </div>
            </dl>
        </section>

        {{-- Filter Bar --}}
        <section class="card p-4 sm:p-5" aria-label="Filter daftar mesin">
            <form method="GET" action="{{ route('oil-level-monitoring.index') }}" class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-6">
                <input type="hidden" id="filterRefreshHidden" name="refresh" value="{{ $selectedRefresh }}" />

                <div>
                    <label for="filterArea" class="mb-1 block text-xs font-semibold text-text-muted">Area</label>
                    @if ($overview['can_switch_area'])
                        <select id="filterArea" name="area" class="min-h-11 w-full rounded-control border border-border-strong bg-surface px-3 text-sm text-text lg:min-h-9">
                            <option value="ALL" {{ $filters['area'] === 'ALL' ? 'selected' : '' }}>Semua Area</option>
                            @foreach ($overview['areas'] as $areaOpt)
                                <option value="{{ $areaOpt }}" {{ $filters['area'] === $areaOpt ? 'selected' : '' }}>{{ $areaOpt }}</option>
                            @endforeach
                        </select>
                    @else
                        <input id="filterArea" type="text" value="{{ $filters['area'] }}" disabled
                            class="min-h-11 w-full rounded-control border border-border-strong bg-surface-muted px-3 text-sm text-text lg:min-h-9" />
                    @endif
                </div>

                <div>
                    <label for="filterType" class="mb-1 block text-xs font-semibold text-text-muted">Machine Type</label>
                    <select id="filterType" name="machine_type" class="min-h-11 w-full rounded-control border border-border-strong bg-surface px-3 text-sm text-text lg:min-h-9">
                        <option value="">Semua Tipe</option>
                        @foreach ($overview['machine_types'] as $typeOpt)
                            <option value="{{ $typeOpt }}" {{ $filters['machine_type'] === $typeOpt ? 'selected' : '' }}>{{ $typeOpt }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="filterRangeFrom" class="mb-1 block text-xs font-semibold text-text-muted">No. Mesin Dari</label>
                    <input id="filterRangeFrom" name="range_from" type="number" min="0" placeholder="1"
                        value="{{ $filters['range_from'] ?? '' }}"
                        class="min-h-11 w-full rounded-control border border-border-strong bg-surface px-3 text-sm text-text lg:min-h-9" />
                </div>

                <div>
                    <label for="filterRangeTo" class="mb-1 block text-xs font-semibold text-text-muted">No. Mesin Sampai</label>
                    <input id="filterRangeTo" name="range_to" type="number" min="0" placeholder="100"
                        value="{{ $filters['range_to'] ?? '' }}"
                        class="min-h-11 w-full rounded-control border border-border-strong bg-surface px-3 text-sm text-text lg:min-h-9" />
                </div>

                <div>
                    <label for="filterStatus" class="mb-1 block text-xs font-semibold text-text-muted">Status</label>
                    <select id="filterStatus" name="status" class="min-h-11 w-full rounded-control border border-border-strong bg-surface px-3 text-sm text-text lg:min-h-9">
                        <option value="ALL" {{ $filters['status'] === 'ALL' ? 'selected' : '' }}>Semua Status</option>
                        <option value="NORMAL" {{ $filters['status'] === 'NORMAL' ? 'selected' : '' }}>NORMAL</option>
                        <option value="WARNING" {{ $filters['status'] === 'WARNING' ? 'selected' : '' }}>WARNING</option>
                        <option value="CRITICAL" {{ $filters['status'] === 'CRITICAL' ? 'selected' : '' }}>CRITICAL</option>
                        <option value="OFFLINE" {{ $filters['status'] === 'OFFLINE' ? 'selected' : '' }}>OFFLINE</option>
                        <option value="ANOMALY" {{ $filters['status'] === 'ANOMALY' ? 'selected' : '' }}>ANOMALI</option>
                        <option value="NO_DATA" {{ $filters['status'] === 'NO_DATA' ? 'selected' : '' }}>Belum Ada Data</option>
                    </select>
                </div>

                <div class="flex flex-col justify-end gap-2 sm:flex-row lg:flex-col xl:flex-row">
                    <x-ui.button type="submit" class="w-full sm:w-auto">Terapkan</x-ui.button>
                    <x-ui.button variant="outline" href="{{ route('oil-level-monitoring.index') }}" class="w-full sm:w-auto">Reset</x-ui.button>
                </div>
            </form>
        </section>

        {{-- 4x4 Grid (16 machines per page) --}}
        <div id="overviewEmptyState" class="{{ $paginator->count() === 0 ? '' : 'hidden' }}">
            <x-ui.empty-state
                title="Tidak ada mesin ditemukan"
                description="Coba ubah filter Area, Tipe Mesin, Range Nomor Mesin, atau Status untuk menampilkan data monitoring.">
                <x-ui.button href="{{ route('oil-level-monitoring.index') }}" variant="outline">Reset Semua Filter</x-ui.button>
            </x-ui.empty-state>
        </div>

        <section id="overviewGridSection" class="{{ $paginator->count() === 0 ? 'hidden' : '' }}" aria-label="Grid indikator level oli mesin">
            <div id="fleetGrid" class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ($paginator->items() as $item)
                    @php
                        $fluidColor = match ($item['effective_status']) {
                            'NORMAL' => 'bg-success',
                            'WARNING' => 'bg-warning',
                            'CRITICAL' => 'bg-danger',
                            'ANOMALY' => 'bg-info',
                            'OFFLINE' => 'bg-neutral-400',
                            default => 'bg-primary',
                        };
                        $capacity = max((float) ($item['thresholds']['tank_capacity'] ?? 20), 1.0);
                        $critBottom = min(90, max(6, ((float) ($item['thresholds']['warning_min'] ?? 5) / $capacity) * 100));
                    @endphp
                    <a href="{{ route('oil-level-monitoring.show', ['machine' => $item['machine_number'], 'refresh' => $selectedRefresh]) }}"
                        data-machine-card="{{ $item['machine_number'] }}"
                        class="card group flex flex-col justify-between gap-3 p-4 transition-colors hover:border-primary hover:bg-surface-sunken focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary">
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                <h3 class="truncate text-sm font-semibold text-text group-hover:text-primary">{{ $item['machine_number'] }}</h3>
                                <p class="truncate text-xs text-text-muted">{{ $item['machine_type'] }} &middot; {{ $item['area'] }}</p>
                            </div>
                            <span data-role="badge" class="badge badge-{{ $item['badge_tone'] }}">{{ $item['status_label'] }}</span>
                        </div>

                        <div class="flex items-center gap-4">
                            {{-- Miniature vertical tank indicator --}}
                            <div class="relative h-24 w-11 shrink-0 overflow-hidden rounded-control border border-border-strong bg-surface-sunken" aria-hidden="true">
                                <div data-role="fluid" class="absolute inset-x-0 bottom-0 {{ $fluidColor }} transition-[height,background-color] duration-500 ease-out motion-reduce:transition-none" style="height: {{ $item['fill_percent'] }}%;"></div>
                                <div data-role="crit-line" class="absolute inset-x-0 border-t border-dashed border-danger/80" style="bottom: {{ $critBottom }}%;"></div>
                            </div>

                            <div data-role="reading" class="min-w-0 flex-1 space-y-1">
                                @if ($item['has_data'])
                                    <p class="flex items-baseline gap-1">
                                        <span class="font-signage text-3xl font-semibold leading-none tabular-nums text-text">{{ $item['oil_level'] }}</span>
                                        <span class="text-xs font-medium text-text-muted">{{ $item['unit'] }}</span>
                                    </p>
                                    @if ($item['is_anomaly'] && $item['valid_oil_level'] !== null)
                                        <p class="text-xs font-medium text-info">
                                            Level valid terakhir: {{ $item['valid_oil_level'] }} {{ $item['valid_unit'] }}
                                        </p>
                                    @elseif ($item['is_offline'])
                                        <p class="text-xs font-medium text-text-muted">{{ $item['offline_since_text'] }}</p>
                                    @elseif ($item['raw_value'] !== null)
                                        <p class="text-xs tabular-nums text-text-muted">Raw: {{ $item['raw_value'] }}</p>
                                    @endif
                                @else
                                    <p class="font-signage text-2xl font-semibold leading-none text-text-muted">-</p>
                                    <p class="text-xs text-text-muted">Belum ada pembacaan sensor</p>
                                @endif
                            </div>
                        </div>

                        <div class="flex items-center justify-between gap-2 border-t border-border pt-2.5 text-xs text-text-muted">
                            <span data-role="updated-at" class="truncate">{{ $item['has_data'] ? ($item['recorded_at_diff'] ?? $item['recorded_at_human']) : 'Menunggu data ESP32' }}</span>
                            <span class="shrink-0 font-medium text-primary group-hover:underline">Lihat detail</span>
                        </div>
                    </a>
                @endforeach
            </div>

            {{-- Pagination Prev / Next --}}
            <nav class="mt-5 flex flex-wrap items-center justify-between gap-3 rounded-card border border-border bg-surface px-4 py-3" aria-label="Navigasi halaman mesin">
                <p id="overviewPaginationInfo" class="text-sm text-text-muted">
                    Menampilkan <span class="font-semibold tabular-nums text-text">{{ $paginator->firstItem() }}</span>
                    sampai <span class="font-semibold tabular-nums text-text">{{ $paginator->lastItem() }}</span>
                    dari <span class="font-semibold tabular-nums text-text">{{ $paginator->total() }}</span> mesin
                    (Halaman {{ $paginator->currentPage() }} dari {{ $paginator->lastPage() }})
                </p>

                <div class="flex items-center gap-2">
                    @if ($paginator->onFirstPage())
                        <span class="btn btn-outline min-h-11 is-disabled lg:min-h-9" aria-disabled="true">Prev</span>
                    @else
                        <x-ui.button variant="outline" data-page-link href="{{ $paginator->previousPageUrl() }}">Prev</x-ui.button>
                    @endif

                    @if ($paginator->hasMorePages())
                        <x-ui.button variant="outline" data-page-link href="{{ $paginator->nextPageUrl() }}">Next</x-ui.button>
                    @else
                        <span class="btn btn-outline min-h-11 is-disabled lg:min-h-9" aria-disabled="true">Next</span>
                    @endif
                </div>
            </nav>
        </section>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const overviewEndpoint = @json(route('oil-level-monitoring.overview-data'));
            const detailUrlTemplate = @json(route('oil-level-monitoring.show', ['machine' => '__MACHINE__']));

            const activeFilters = {
                area: @json($filters['area']),
                machine_type: @json($filters['machine_type']),
                range_from: @json($filters['range_from']),
                range_to: @json($filters['range_to']),
                status: @json($filters['status']),
                search: @json($filters['search']),
                page: @json($paginator->currentPage()),
            };

            let refreshSeconds = @json($selectedRefresh);
            let refreshTimer = null;
            let activeAbortController = null;

            const els = {
                refreshSelect: document.getElementById('overviewRefreshSelect'),
                filterRefreshHidden: document.getElementById('filterRefreshHidden'),
                manualRefreshBtn: document.getElementById('overviewManualRefreshBtn'),
                retryBtn: document.getElementById('overviewRetryBtn'),
                errorBanner: document.getElementById('overviewErrorBanner'),
                errorMessage: document.getElementById('overviewErrorMessage'),
                lastSync: document.getElementById('overviewLastSync'),
                sumTotal: document.getElementById('sumTotalMachines'),
                sumMonitored: document.getElementById('sumMonitored'),
                sumNormal: document.getElementById('sumNormal'),
                sumWarning: document.getElementById('sumWarning'),
                sumCritical: document.getElementById('sumCritical'),
                sumOffline: document.getElementById('sumOffline'),
                emptyState: document.getElementById('overviewEmptyState'),
                gridSection: document.getElementById('overviewGridSection'),
                fleetGrid: document.getElementById('fleetGrid'),
                paginationInfo: document.getElementById('overviewPaginationInfo'),
            };

            function escapeHtml(str) {
                return String(str ?? '')
                    .replace(/&/g, '&amp;')
                    .replace(/</g, '&lt;')
                    .replace(/>/g, '&gt;')
                    .replace(/"/g, '&quot;')
                    .replace(/'/g, '&#39;');
            }

            function fluidColorForStatus(status) {
                if (status === 'NORMAL') return 'bg-success';
                if (status === 'WARNING') return 'bg-warning';
                if (status === 'CRITICAL') return 'bg-danger';
                if (status === 'ANOMALY') return 'bg-info';
                if (status === 'OFFLINE') return 'bg-neutral-400';
                return 'bg-primary';
            }

            function detailHref(machineNumber) {
                const url = new URL(detailUrlTemplate.replace('__MACHINE__', encodeURIComponent(machineNumber)));
                url.searchParams.set('refresh', String(refreshSeconds));
                return url.toString();
            }

            function buildReadingHtml(item) {
                if (!item.has_data) {
                    return `
                        <p class="font-signage text-2xl font-semibold leading-none text-text-muted">-</p>
                        <p class="text-xs text-text-muted">Belum ada pembacaan sensor</p>
                    `;
                }

                let extra = '';
                if (item.is_anomaly && item.valid_oil_level !== null) {
                    extra = `<p class="text-xs font-medium text-info">Level valid terakhir: ${escapeHtml(item.valid_oil_level)} ${escapeHtml(item.valid_unit)}</p>`;
                } else if (item.is_offline && item.offline_since_text) {
                    extra = `<p class="text-xs font-medium text-text-muted">${escapeHtml(item.offline_since_text)}</p>`;
                } else if (item.raw_value !== null) {
                    extra = `<p class="text-xs tabular-nums text-text-muted">Raw: ${escapeHtml(item.raw_value)}</p>`;
                }

                return `
                    <p class="flex items-baseline gap-1">
                        <span class="font-signage text-3xl font-semibold leading-none tabular-nums text-text">${escapeHtml(item.oil_level)}</span>
                        <span class="text-xs font-medium text-text-muted">${escapeHtml(item.unit)}</span>
                    </p>
                    ${extra}
                `;
            }

            function buildCardHtml(item) {
                const fluidColor = fluidColorForStatus(item.effective_status);
                const capacity = Math.max(Number(item.thresholds?.tank_capacity || 20), 1);
                const critBottom = Math.min(90, Math.max(6, (Number(item.thresholds?.warning_min || 5) / capacity) * 100));
                const updatedText = item.has_data
                    ? (item.recorded_at_diff || item.recorded_at_human || '')
                    : 'Menunggu data ESP32';

                return `
                    <a href="${escapeHtml(detailHref(item.machine_number))}"
                        data-machine-card="${escapeHtml(item.machine_number)}"
                        class="card group flex flex-col justify-between gap-3 p-4 transition-colors hover:border-primary hover:bg-surface-sunken focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary">
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                <h3 class="truncate text-sm font-semibold text-text group-hover:text-primary">${escapeHtml(item.machine_number)}</h3>
                                <p class="truncate text-xs text-text-muted">${escapeHtml(item.machine_type)} &middot; ${escapeHtml(item.area)}</p>
                            </div>
                            <span data-role="badge" class="badge badge-${escapeHtml(item.badge_tone)}">${escapeHtml(item.status_label)}</span>
                        </div>

                        <div class="flex items-center gap-4">
                            <div class="relative h-24 w-11 shrink-0 overflow-hidden rounded-control border border-border-strong bg-surface-sunken" aria-hidden="true">
                                <div data-role="fluid" class="absolute inset-x-0 bottom-0 ${fluidColor} transition-[height,background-color] duration-500 ease-out motion-reduce:transition-none" style="height: ${Number(item.fill_percent || 0)}%;"></div>
                                <div data-role="crit-line" class="absolute inset-x-0 border-t border-dashed border-danger/80" style="bottom: ${critBottom}%;"></div>
                            </div>

                            <div data-role="reading" class="min-w-0 flex-1 space-y-1">
                                ${buildReadingHtml(item)}
                            </div>
                        </div>

                        <div class="flex items-center justify-between gap-2 border-t border-border pt-2.5 text-xs text-text-muted">
                            <span data-role="updated-at" class="truncate">${escapeHtml(updatedText)}</span>
                            <span class="shrink-0 font-medium text-primary group-hover:underline">Lihat detail</span>
                        </div>
                    </a>
                `;
            }

            function updateCardInPlace(cardEl, item) {
                cardEl.setAttribute('href', detailHref(item.machine_number));

                const badgeEl = cardEl.querySelector('[data-role="badge"]');
                if (badgeEl) {
                    badgeEl.className = `badge badge-${item.badge_tone || 'neutral'}`;
                    badgeEl.textContent = item.status_label;
                }

                const fluidEl = cardEl.querySelector('[data-role="fluid"]');
                if (fluidEl) {
                    const fluidColor = fluidColorForStatus(item.effective_status);
                    fluidEl.className = `absolute inset-x-0 bottom-0 ${fluidColor} transition-[height,background-color] duration-500 ease-out motion-reduce:transition-none`;
                    fluidEl.style.height = `${Number(item.fill_percent || 0)}%`;
                }

                const critEl = cardEl.querySelector('[data-role="crit-line"]');
                if (critEl) {
                    const capacity = Math.max(Number(item.thresholds?.tank_capacity || 20), 1);
                    const critBottom = Math.min(90, Math.max(6, (Number(item.thresholds?.warning_min || 5) / capacity) * 100));
                    critEl.style.bottom = `${critBottom}%`;
                }

                const readingEl = cardEl.querySelector('[data-role="reading"]');
                if (readingEl) {
                    readingEl.innerHTML = buildReadingHtml(item);
                }

                const updatedEl = cardEl.querySelector('[data-role="updated-at"]');
                if (updatedEl) {
                    updatedEl.textContent = item.has_data
                        ? (item.recorded_at_diff || item.recorded_at_human || '')
                        : 'Menunggu data ESP32';
                }
            }

            function renderOverviewPayload(payload) {
                const summary = payload.summary || {};
                els.sumTotal.textContent = summary.total_machines ?? 0;
                els.sumMonitored.textContent = summary.monitored_count ?? 0;
                els.sumNormal.textContent = summary.normal_count ?? 0;
                els.sumWarning.textContent = summary.warning_count ?? 0;
                els.sumCritical.textContent = summary.critical_count ?? 0;
                els.sumOffline.textContent = summary.offline_count ?? 0;

                const items = payload.items || [];
                const hasItems = items.length > 0;
                els.emptyState.classList.toggle('hidden', hasItems);
                els.gridSection.classList.toggle('hidden', !hasItems);

                if (hasItems) {
                    const existingCards = Array.from(els.fleetGrid.querySelectorAll('[data-machine-card]'));
                    const existingOrder = existingCards.map((el) => el.getAttribute('data-machine-card'));
                    const incomingOrder = items.map((item) => item.machine_number);
                    const sameOrder = existingOrder.length === incomingOrder.length
                        && existingOrder.every((num, idx) => num === incomingOrder[idx]);

                    if (sameOrder) {
                        existingCards.forEach((cardEl, idx) => updateCardInPlace(cardEl, items[idx]));
                    } else {
                        const prevScrollY = window.scrollY;
                        els.fleetGrid.innerHTML = items.map(buildCardHtml).join('');
                        window.scrollTo({ top: prevScrollY });
                    }
                }

                const p = payload.pagination || {};
                if (els.paginationInfo && p.total > 0) {
                    els.paginationInfo.innerHTML = `Menampilkan <span class="font-semibold tabular-nums text-text">${escapeHtml(p.from)}</span> sampai <span class="font-semibold tabular-nums text-text">${escapeHtml(p.to)}</span> dari <span class="font-semibold tabular-nums text-text">${escapeHtml(p.total)}</span> mesin (Halaman ${escapeHtml(p.current_page)} dari ${escapeHtml(p.last_page)})`;
                }

                const nowStr = new Date().toLocaleTimeString('id-ID', { hour12: false });
                els.lastSync.textContent = `· Sinkronisasi ${nowStr}`;
            }

            function syncLinksWithRefresh() {
                const url = new URL(window.location.href);
                url.searchParams.set('refresh', String(refreshSeconds));
                window.history.replaceState({}, '', url.toString());

                if (els.filterRefreshHidden) {
                    els.filterRefreshHidden.value = String(refreshSeconds);
                }

                els.fleetGrid.querySelectorAll('[data-machine-card]').forEach((cardEl) => {
                    const num = cardEl.getAttribute('data-machine-card');
                    if (num) cardEl.setAttribute('href', detailHref(num));
                });

                document.querySelectorAll('[data-page-link]').forEach((linkEl) => {
                    const href = linkEl.getAttribute('href');
                    if (!href) return;
                    const pageUrl = new URL(href, window.location.origin);
                    pageUrl.searchParams.set('refresh', String(refreshSeconds));
                    linkEl.setAttribute('href', pageUrl.toString());
                });
            }

            async function fetchOverviewData() {
                if (activeAbortController) {
                    activeAbortController.abort();
                }
                activeAbortController = new AbortController();

                try {
                    const params = new URLSearchParams();
                    if (activeFilters.area) params.set('area', activeFilters.area);
                    if (activeFilters.machine_type) params.set('machine_type', activeFilters.machine_type);
                    if (activeFilters.range_from !== null && activeFilters.range_from !== '') params.set('range_from', String(activeFilters.range_from));
                    if (activeFilters.range_to !== null && activeFilters.range_to !== '') params.set('range_to', String(activeFilters.range_to));
                    if (activeFilters.status) params.set('status', activeFilters.status);
                    if (activeFilters.search) params.set('search', activeFilters.search);
                    params.set('page', String(activeFilters.page || 1));

                    const res = await fetch(`${overviewEndpoint}?${params.toString()}`, {
                        headers: { 'Accept': 'application/json' },
                        signal: activeAbortController.signal,
                    });

                    if (!res.ok) {
                        throw new Error(`HTTP ${res.status}`);
                    }

                    const payload = await res.json();
                    els.errorBanner.classList.add('hidden');
                    els.errorBanner.classList.remove('flex');
                    renderOverviewPayload(payload);
                } catch (err) {
                    if (err && err.name === 'AbortError') return;
                    els.errorMessage.textContent = 'Gagal memperbarui data overview dari server. Mencoba lagi sesuai jadwal polling.';
                    els.errorBanner.classList.remove('hidden');
                    els.errorBanner.classList.add('flex');
                }
            }

            function setupRefreshTimer() {
                if (refreshTimer) {
                    clearInterval(refreshTimer);
                    refreshTimer = null;
                }
                if (refreshSeconds > 0) {
                    refreshTimer = setInterval(fetchOverviewData, refreshSeconds * 1000);
                }
            }

            els.refreshSelect.addEventListener('change', (e) => {
                refreshSeconds = Number(e.target.value) || 0;
                syncLinksWithRefresh();
                setupRefreshTimer();
            });

            els.manualRefreshBtn.addEventListener('click', fetchOverviewData);
            els.retryBtn.addEventListener('click', fetchOverviewData);

            setupRefreshTimer();
        });
    </script>
@endsection
