{{--
    Dashboard tab of the Oil Audit Report. Focus of the screen: findings per month.
    Everything here comes from App\Services\OilAuditDashboard; no number is computed in the view.
--}}
@php
    $d = $dashboard;
    $historyUrl = fn ($machineNumber) => route('oil-audits.history', [$machineNumber, 'from' => 'report', 'return' => request()->getQueryString() ?? '']);
    $monthly = $d['monthly'];
    $findingTotal = collect($monthly['months'])->sum('total');
    // Stack colours: validated categorical slots (dataviz validator, light surface: worst adjacent CVD dE 15.4).
    // The badge shades from OilAudit::conditionColor() are all red/orange and cannot be told apart when stacked.
    // Yellow and aqua sit below 3:1 on white, so the legend and the table view below carry every value too.
    $stackColors = ['HAMPIR_GARIS' => '#257de0', 'PAS_GARIS' => '#f2a600', 'KRITIS' => '#ec4647', 'OLI_KERUH' => '#6a4ce2', 'GLASS_BUREM' => '#00b894'];
    $followUp = $d['followUp'];
    $compliance = $d['compliance'];
    $complianceHasData = collect($compliance['weeks'])->sum('audited') > 0;
    $refills = $d['refills'];
    $cardHead = 'mb-4 flex items-start justify-between gap-3';
    $cardSub = 'mt-0.5 text-xs text-text-muted';
    $emptyBox = 'rounded-control border border-dashed border-border-strong px-4 py-8 text-center text-sm text-text-muted';
@endphp

<p class="text-sm text-text-muted">Period: <span class="font-semibold text-text">{{ $d['period'] }}</span></p>

{{-- 1. Machines per condition --}}
<section aria-labelledby="od-conditions" class="space-y-2">
    <div>
        <h2 id="od-conditions" class="font-semibold text-text">Machines per condition</h2>
        <p class="{{ $cardSub }}">Machines with at least one audit in that condition during the period. A machine audited in two conditions counts under both.</p>
    </div>
    @include('reports.partials.stats', ['cols' => 'grid-cols-2 sm:grid-cols-4 xl:grid-cols-8', 'items' => array_merge(
        [['label' => 'Machines in scope', 'value' => $compliance['total']]],
        collect($d['conditions'])->map(fn ($c, $code) => [
            'label' => $c['label'],
            'value' => $c['machines'],
            'hint' => $c['audits'].' '.\Illuminate\Support\Str::plural('audit', $c['audits']),
            'tone' => $code === 'KRITIS' && $c['machines'] > 0 ? 'danger' : null,
        ])->values()->all()
    )])
</section>

{{-- 2. Findings per month (focus) --}}
<section class="card p-5" aria-labelledby="od-monthly">
    <div class="{{ $cardHead }}">
        <div>
            <h2 id="od-monthly" class="font-signage text-2xl font-semibold text-text">How many findings each month?</h2>
            <p class="{{ $cardSub }}">Audits with a finding condition, stacked by condition. Oke and Pantau are not findings.</p>
        </div>
        <x-ui.badge tone="primary" class="shrink-0" id="odMonthlyCount">{{ $findingTotal }} {{ \Illuminate\Support\Str::plural('finding', $findingTotal) }}</x-ui.badge>
    </div>

    @if ($findingTotal === 0)
        <p class="{{ $emptyBox }}">No audit with a finding condition in this period. Pick another year or machine type to compare.</p>
    @else
        {{-- Follow-up status: all findings, only those still open (no action recorded), or only closed ones. Combines with the condition filter below. --}}
        <div class="mb-2 flex flex-wrap items-center gap-2">
            <span id="odStatusLabel" class="text-sm text-text-muted">Follow-up</span>
            <div role="group" aria-labelledby="odStatusLabel" class="inline-flex rounded-control border border-border-strong p-0.5">
                @foreach (['all' => 'All', 'open' => 'Open', 'closed' => 'Closed'] as $value => $text)
                    <button type="button" data-status="{{ $value }}" aria-pressed="{{ $value === 'all' ? 'true' : 'false' }}"
                        class="od-status inline-flex min-h-11 cursor-pointer items-center rounded-[calc(var(--radius-control)-2px)] px-4 text-sm text-text-muted transition-colors hover:bg-surface-muted hover:text-text aria-pressed:bg-primary aria-pressed:font-semibold aria-pressed:text-white aria-pressed:hover:bg-primary-hover lg:min-h-9">{{ $text }}</button>
                @endforeach
            </div>
        </div>

        {{-- Legend doubles as the condition filter: pick one to show only that condition, Ctrl/Cmd-click to add or remove more, pick the only one again (or Show all) to bring the rest back. --}}
        <div class="mb-3 flex flex-wrap items-center gap-x-1 gap-y-1">
            <div role="group" aria-label="Show one condition" class="flex flex-wrap gap-1">
                @foreach ($monthly['conditions'] as $code => $name)
                    <button type="button" data-condition="{{ $code }}" aria-pressed="false"
                        class="od-legend inline-flex min-h-11 cursor-pointer items-center gap-2 rounded-control border border-transparent px-2.5 text-sm text-text transition-colors hover:bg-surface-muted aria-pressed:border-border-strong aria-pressed:bg-surface-muted aria-pressed:font-semibold data-[dimmed]:text-text-muted">
                        <span class="h-3 w-3 shrink-0 rounded-sm transition-opacity" style="background: {{ $stackColors[$code] }}" aria-hidden="true"></span>{{ $name }}
                    </button>
                @endforeach
            </div>
            <span class="inline-flex min-h-11 items-center gap-2 px-2.5 text-sm text-text-muted">
                <span class="w-5 border-t-2 border-dashed border-text" aria-hidden="true"></span>Trend
            </span>
            <button type="button" id="odShowAll" hidden
                class="inline-flex min-h-11 cursor-pointer items-center px-2.5 text-sm font-medium text-primary hover:text-primary-hover hover:underline">Show all</button>
        </div>
        <p id="odMonthlyStatus" class="mb-2 text-xs text-text-muted" aria-live="polite">Showing all conditions. Select one to see it on its own; hold Ctrl (⌘ on Mac) to select more than one.</p>
        <div class="h-72">
            <canvas id="odMonthlyChart" role="img" aria-label="Findings per month by condition, with a trend line. The same numbers are in the table below."></canvas>
        </div>
        <p id="odTrendNote" class="mt-2 text-xs text-text-muted">Trend: straight line fitted to the shown total, from the first month with audits. The current month only counts audits so far.</p>
        <details class="mt-4">
            <summary class="inline-flex min-h-11 cursor-pointer items-center text-sm font-medium text-primary hover:text-primary-hover hover:underline">Show as table</summary>
            <x-ui.table class="mt-2">
                <thead>
                    <tr>
                        <th scope="col">Month</th>
                        @foreach ($monthly['conditions'] as $name)
                            <th scope="col" class="text-right">{{ $name }}</th>
                        @endforeach
                        <th scope="col" class="text-right">Total</th>
                        <th scope="col" class="text-right">Machines</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($monthly['months'] as $m)
                        <tr>
                            <td class="whitespace-nowrap font-medium text-text">{{ $m['label'] }}</td>
                            @foreach ($monthly['conditions'] as $code => $name)
                                <td class="text-right tabular-nums">{{ $m['by_condition'][$code] }}</td>
                            @endforeach
                            <td class="text-right font-semibold tabular-nums">{{ $m['total'] }}</td>
                            <td class="text-right tabular-nums">{{ $m['machines'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </x-ui.table>
        </details>
    @endif
</section>

{{-- 3. Follow-up | machines getting worse --}}
<div class="grid gap-4 lg:grid-cols-2">
    <section class="card min-w-0 p-5" aria-labelledby="od-followup">
        <div class="{{ $cardHead }}">
            <div>
                <h2 id="od-followup" class="font-semibold text-text">Are findings being followed up?</h2>
                <p class="{{ $cardSub }}">Findings in the period with a recorded follow-up, and the oldest still open.</p>
            </div>
        </div>

        @if ($followUp['total'] === 0)
            <p class="{{ $emptyBox }}">No findings in this period, so nothing to follow up.</p>
        @else
            <dl class="grid grid-cols-3 gap-3 text-center">
                <div class="rounded-control bg-surface-muted p-3">
                    <dt class="text-xs text-text-muted">Followed up</dt>
                    <dd class="font-signage text-2xl font-semibold tabular-nums text-text">{{ $followUp['closed_percent'] }}%</dd>
                </div>
                <div class="rounded-control bg-surface-muted p-3">
                    <dt class="text-xs text-text-muted">Closed</dt>
                    <dd class="font-signage text-2xl font-semibold tabular-nums text-text">{{ $followUp['closed'] }}</dd>
                </div>
                <div class="rounded-control bg-surface-muted p-3">
                    <dt class="text-xs text-text-muted">Open</dt>
                    <dd class="font-signage text-2xl font-semibold tabular-nums {{ $followUp['open'] > 0 ? 'text-danger' : 'text-text' }}">{{ $followUp['open'] }}</dd>
                </div>
            </dl>

            @if (! empty($followUp['avg_days']))
                <h3 class="mt-5 text-sm font-semibold text-text">Average days from audit to action</h3>
                <ul class="mt-2 flex flex-wrap gap-2 text-sm">
                    @foreach ($followUp['avg_days'] as $row)
                        <li class="rounded-control border border-border px-3 py-1.5">{{ $row['label'] }}: <span class="font-semibold tabular-nums text-text">{{ $row['days'] }}</span> {{ $row['days'] == 1 ? 'day' : 'days' }}</li>
                    @endforeach
                </ul>
            @endif

            <h3 class="mt-5 text-sm font-semibold text-text">Oldest open findings</h3>
            @if ($followUp['oldest_open']->isEmpty())
                <p class="mt-2 text-sm text-text-muted">Every finding in this period has a follow-up.</p>
            @else
                <ol class="mt-2 divide-y divide-border">
                    @foreach ($followUp['oldest_open'] as $row)
                        <li>
                            <a href="{{ $historyUrl($row->machine_number) }}" class="-mx-2 flex min-h-11 items-center justify-between gap-3 rounded-control px-2 py-1.5 text-sm hover:bg-surface-muted">
                                <span class="min-w-0">
                                    <span class="block break-words font-semibold text-text">{{ $row->machine_number }}</span>
                                    <span class="block text-xs text-text-muted">{{ $row->condition }} · audited {{ $row->audited_at->format('d-m-Y') }}</span>
                                </span>
                                <span class="shrink-0 font-semibold tabular-nums text-text">{{ $row->age_days }} {{ $row->age_days === 1 ? 'day' : 'days' }}</span>
                            </a>
                        </li>
                    @endforeach
                </ol>
            @endif
        @endif
    </section>

    <div class="grid min-w-0 content-start gap-4">
        <section class="card p-5" aria-labelledby="od-worse">
            <div class="{{ $cardHead }}">
                <div>
                    <h2 id="od-worse" class="font-semibold text-text">Which machines are getting worse?</h2>
                    <p class="{{ $cardSub }}">Latest oil level reading worse than the one before (Oke, Pantau, Hampir Garis, Pas Garis, Kritis). Current state, not limited to the period.</p>
                </div>
            </div>
            @if ($d['worsening']->isEmpty())
                <p class="text-sm text-text-muted">No machine's latest level reading is worse than its previous one.</p>
            @else
                <ol class="divide-y divide-border">
                    @foreach ($d['worsening'] as $row)
                        <li>
                            <a href="{{ $historyUrl($row->machine_number) }}" class="-mx-2 flex min-h-11 items-center justify-between gap-3 rounded-control px-2 py-1.5 text-sm hover:bg-surface-muted">
                                <span class="min-w-0">
                                    <span class="block break-words font-semibold text-text">{{ $row->machine_number }}</span>
                                    <span class="block text-xs text-text-muted">{{ $row->from }} to {{ $row->to }} · {{ $row->audited_at->format('d-m-Y') }}</span>
                                </span>
                                @if ($row->to_code === 'KRITIS')
                                    <x-ui.badge tone="danger" class="shrink-0">Kritis</x-ui.badge>
                                @endif
                            </a>
                        </li>
                    @endforeach
                </ol>
            @endif
        </section>

        <section class="card p-5" aria-labelledby="od-refill-due">
            <div class="{{ $cardHead }}">
                <div>
                    <h2 id="od-refill-due" class="font-semibold text-text">Due an oil refill</h2>
                    <p class="{{ $cardSub }}">{{ \App\Models\OilAudit::PANTAU_REFILL_REMINDER_AT }} or more Pantau audits in a row with no action recorded.</p>
                </div>
            </div>
            @if ($d['refillDue']->isEmpty())
                <p class="text-sm text-text-muted">No machine has a Pantau streak long enough to need a refill.</p>
            @else
                <ol class="divide-y divide-border">
                    @foreach ($d['refillDue'] as $row)
                        <li>
                            <a href="{{ $historyUrl($row->machine_number) }}" class="-mx-2 flex min-h-11 items-center justify-between gap-3 rounded-control px-2 py-1.5 text-sm hover:bg-surface-muted">
                                <span class="min-w-0 break-words font-semibold text-text">{{ $row->machine_number }}</span>
                                <span class="shrink-0 tabular-nums text-text">{{ $row->streak }}&times; Pantau</span>
                            </a>
                        </li>
                    @endforeach
                </ol>
            @endif
        </section>
    </div>
</div>

{{-- 4. Weekly audit coverage --}}
<section class="card p-5" aria-labelledby="od-weekly">
    <div class="{{ $cardHead }}">
        <div>
            <h2 id="od-weekly" class="font-semibold text-text">Share of machines audited each week</h2>
            <p class="{{ $cardSub }}">Last {{ \App\Services\OilAuditDashboard::COMPLIANCE_WEEKS }} weeks (Monday to Sunday), against today's {{ $compliance['total'] }} machines in scope. Not affected by Year and Month.</p>
        </div>
    </div>
    @if ($compliance['total'] === 0)
        <p class="{{ $emptyBox }}">No machine is in Oil Audit scope for this machine type.</p>
    @elseif (! $complianceHasData)
        <p class="{{ $emptyBox }}">No audit recorded in the last {{ \App\Services\OilAuditDashboard::COMPLIANCE_WEEKS }} weeks.</p>
    @else
        <div class="h-56">
            <canvas id="odWeeklyChart" role="img" aria-label="Percent of machines audited per week, last {{ \App\Services\OilAuditDashboard::COMPLIANCE_WEEKS }} weeks"></canvas>
        </div>
    @endif
</section>

{{-- 5. Machine type | refills and gearbox --}}
<div class="grid gap-4 lg:grid-cols-2">
    <section class="card min-w-0 p-5" aria-labelledby="od-type">
        <div class="{{ $cardHead }}">
            <div>
                <h2 id="od-type" class="font-semibold text-text">Which machine type has the most findings?</h2>
                <p class="{{ $cardSub }}">Share of each type's machines with at least one finding in the period.</p>
            </div>
        </div>
        @if ($d['byType']->isEmpty())
            <p class="{{ $emptyBox }}">No machine type is in Oil Audit scope.</p>
        @else
            <x-ui.table>
                <thead>
                    <tr>
                        <th scope="col">Machine Type</th>
                        <th scope="col" class="text-right">Machines</th>
                        <th scope="col" class="text-right">With finding</th>
                        <th scope="col" class="text-right">Findings</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($d['byType'] as $row)
                        <tr>
                            <td class="whitespace-nowrap font-medium text-text">{{ $row->machine_type }}</td>
                            <td class="text-right tabular-nums">{{ $row->machines }}</td>
                            <td class="whitespace-nowrap text-right tabular-nums"><span class="font-semibold text-text">{{ $row->with_finding }}</span> <span class="text-text-muted">({{ $row->percent ?? 0 }}%)</span></td>
                            <td class="text-right tabular-nums">{{ $row->findings }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </x-ui.table>
        @endif
    </section>

    <section class="card min-w-0 p-5" aria-labelledby="od-refills">
        <div class="{{ $cardHead }}">
            <div>
                <h2 id="od-refills" class="font-semibold text-text">Oil refills per month</h2>
                <p class="{{ $cardSub }}">Follow-ups with an oil refill, counted once per machine per day.</p>
            </div>
            <x-ui.badge tone="primary" class="shrink-0">{{ $refills['total_refills'] }} {{ \Illuminate\Support\Str::plural('refill', $refills['total_refills']) }}</x-ui.badge>
        </div>
        @if ($refills['total_refills'] === 0)
            <p class="{{ $emptyBox }}">No oil refill recorded in this period.</p>
        @else
            <div class="h-48">
                <canvas id="odRefillChart" role="img" aria-label="Oil refills per month"></canvas>
            </div>
        @endif
        <p class="mt-4 flex flex-wrap items-baseline justify-between gap-2 border-t border-border pt-4 text-sm">
            <span class="text-text">Gearbox findings in the period (Bearing Oblak on a shaft): <span class="font-semibold tabular-nums">{{ $refills['gearbox'] }}</span></span>
            <a href="{{ route('reports.gearbox') }}" class="inline-flex min-h-11 items-center font-medium text-primary hover:text-primary-hover hover:underline">Open Gearbox Report</a>
        </p>
    </section>
</div>

@if ($findingTotal > 0 || $complianceHasData || $refills['total_refills'] > 0)
    @include('reports.partials.chart-theme')
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const theme = window.reportChartTheme;
            // Flat labels: Chart.js skips some on narrow screens instead of tilting all of them.
            const monthScale = { grid: { display: false }, ticks: { maxRotation: 0, autoSkip: true } };
            const countScale = { beginAtZero: true, border: { display: false }, ticks: { precision: 0 } };

            const monthlyEl = document.getElementById('odMonthlyChart');
            if (monthlyEl) {
                const months = @json($monthly['months']);
                const conditions = @json($monthly['conditions']);
                const colors = @json($stackColors);
                const firstWithAudits = months.findIndex((m) => m.audits > 0);

                // Least-squares line over the shown totals, starting at the first month that had any audit,
                // so the empty months before the first audit do not drag the line.
                const linearTrend = (values) => {
                    const out = values.map(() => null);
                    if (firstWithAudits < 0) return out;
                    const xs = [];
                    const ys = [];
                    for (let i = firstWithAudits; i < values.length; i++) { xs.push(i); ys.push(values[i]); }
                    if (xs.length < 3) return out;
                    const n = xs.length;
                    const mx = xs.reduce((a, b) => a + b, 0) / n;
                    const my = ys.reduce((a, b) => a + b, 0) / n;
                    let num = 0;
                    let den = 0;
                    xs.forEach((x, i) => { num += (x - mx) * (ys[i] - my); den += (x - mx) ** 2; });
                    const slope = den === 0 ? 0 : num / den;
                    xs.forEach((x) => { out[x] = Math.max(0, Math.round((my + slope * (x - mx)) * 10) / 10); });
                    return out;
                };

                const codes = Object.keys(conditions);
                // Empty set = every condition shown.
                let selected = new Set();
                // 'all' | 'open' | 'closed': closed = a follow-up is recorded, open = the rest.
                let followStatus = 'all';
                const statusText = { all: '', open: 'open ', closed: 'closed ' };
                const isShown = (code) => selected.size === 0 || selected.has(code);
                const valueOf = (m, code) => followStatus === 'closed' ? m.closed_by_condition[code]
                    : followStatus === 'open' ? m.by_condition[code] - m.closed_by_condition[code]
                    : m.by_condition[code];
                const shownTotals = () => months.map((m) => codes.reduce((sum, c) => sum + (isShown(c) ? valueOf(m, c) : 0), 0));

                const chart = new Chart(monthlyEl, {
                    type: 'bar',
                    data: {
                        labels: months.map((m) => m.label),
                        datasets: [
                            ...codes.map((code) => ({
                                label: conditions[code],
                                code: code,
                                data: months.map((m) => m.by_condition[code]),
                                backgroundColor: colors[code],
                                borderColor: theme.surface,
                                borderWidth: { top: 2 },
                                borderSkipped: false,
                                maxBarThickness: 36,
                            })),
                            {
                                type: 'line',
                                label: 'Trend',
                                stack: 'trend',
                                data: linearTrend(shownTotals()),
                                borderColor: theme.ink,
                                borderWidth: 2,
                                borderDash: [6, 4],
                                pointRadius: 0,
                                pointHoverRadius: 0,
                                spanGaps: false,
                                order: -1,
                            },
                        ],
                    },
                    options: {
                        interaction: { mode: 'index', intersect: false },
                        scales: { x: { ...monthScale, stacked: true }, y: { ...countScale, stacked: true } },
                        plugins: {
                            legend: { display: false },
                            tooltip: {
                                filter: (item) => item.dataset.type === 'line' ? item.raw !== null : item.raw > 0,
                                callbacks: {
                                    label: (ctx) => ctx.dataset.type === 'line' ? 'Trend: ' + ctx.raw : ctx.dataset.label + ': ' + ctx.raw,
                                    footer: (items) => {
                                        const i = items[0].dataIndex;
                                        return 'Total ' + shownTotals()[i] + (selected.size === 0 && followStatus === 'all' ? ' · ' + months[i].machines + ' machines' : '');
                                    },
                                },
                            },
                        },
                    },
                });

                const buttons = document.querySelectorAll('.od-legend');
                const showAll = document.getElementById('odShowAll');
                const status = document.getElementById('odMonthlyStatus');
                const count = document.getElementById('odMonthlyCount');
                const trendNote = document.getElementById('odTrendNote');
                const statusButtons = document.querySelectorAll('.od-status');

                const applyFilter = (next) => {
                    selected = next;
                    // setDatasetVisibility (not dataset.hidden) so hidden conditions also leave the stack and bars start at 0.
                    chart.data.datasets.forEach((ds, i) => {
                        if (!ds.code) return;
                        ds.data = months.map((m) => valueOf(m, ds.code));
                        chart.setDatasetVisibility(i, isShown(ds.code));
                    });
                    const trend = linearTrend(shownTotals());
                    chart.data.datasets[codes.length].data = trend;
                    chart.update();

                    buttons.forEach((b) => {
                        const on = selected.has(b.dataset.condition);
                        b.setAttribute('aria-pressed', on ? 'true' : 'false');
                        b.toggleAttribute('data-dimmed', selected.size > 0 && !on);
                        b.querySelector('span').style.opacity = selected.size > 0 && !on ? '0.35' : '1';
                    });
                    showAll.hidden = selected.size === 0;

                    const total = shownTotals().reduce((a, b) => a + b, 0);
                    count.textContent = total + ' ' + statusText[followStatus] + (total === 1 ? 'finding' : 'findings');
                    statusButtons.forEach((b) => b.setAttribute('aria-pressed', b.dataset.status === followStatus ? 'true' : 'false'));
                    const names = codes.filter((c) => selected.has(c)).map((c) => conditions[c]).join(', ');
                    const scope = followStatus === 'all' ? '' : (followStatus === 'open' ? ' Only findings still open (no action yet).' : ' Only findings with an action recorded.');
                    status.textContent = (selected.size === 0
                        ? 'Showing all conditions. Select one to see it on its own; hold Ctrl (⌘ on Mac) to select more than one.'
                        : 'Showing ' + names + '. Hold Ctrl (⌘ on Mac) to add or remove a condition, or Show all.') + scope;
                    trendNote.textContent = trend.some((v) => v !== null)
                        ? 'Trend: straight line fitted to the shown total, from the first month with audits. The current month only counts audits so far.'
                        : 'Trend needs at least 3 months of audits.';
                };

                // Plain click: show only that condition (click it again to show all).
                // Ctrl/Cmd click: add it to, or take it out of, the current selection.
                const pick = (code, multi) => {
                    if (multi) {
                        const next = new Set(selected);
                        next.has(code) ? next.delete(code) : next.add(code);
                        applyFilter(next.size === codes.length ? new Set() : next);
                    } else {
                        applyFilter(selected.size === 1 && selected.has(code) ? new Set() : new Set([code]));
                    }
                };
                buttons.forEach((b) => {
                    b.addEventListener('click', (e) => pick(b.dataset.condition, e.ctrlKey || e.metaKey));
                    // A keyboard press does not pass Ctrl on to the click it triggers, so Ctrl+Enter / Ctrl+Space is handled here.
                    b.addEventListener('keydown', (e) => {
                        if ((e.key === 'Enter' || e.key === ' ') && (e.ctrlKey || e.metaKey)) {
                            e.preventDefault();
                            pick(b.dataset.condition, true);
                        }
                    });
                });
                statusButtons.forEach((b) => b.addEventListener('click', () => {
                    followStatus = b.dataset.status;
                    applyFilter(selected);
                }));
                showAll.addEventListener('click', () => { applyFilter(new Set()); buttons[0].focus(); });
                applyFilter(new Set());
            }

            const weeklyEl = document.getElementById('odWeeklyChart');
            if (weeklyEl) {
                const weeks = @json($compliance['weeks']);
                const total = @json($compliance['total']);
                new Chart(weeklyEl, {
                    type: 'bar',
                    data: {
                        labels: weeks.map((w) => w.label),
                        datasets: [{
                            label: 'Audited',
                            data: weeks.map((w) => w.percent),
                            backgroundColor: theme.bar,
                            borderRadius: 4,
                            maxBarThickness: 28,
                        }],
                    },
                    options: {
                        scales: {
                            x: monthScale,
                            y: { beginAtZero: true, max: 100, border: { display: false }, ticks: { callback: (v) => v + '%' } },
                        },
                        plugins: {
                            legend: { display: false },
                            tooltip: {
                                callbacks: {
                                    title: (items) => 'Week ' + weeks[items[0].dataIndex].range,
                                    label: (ctx) => weeks[ctx.dataIndex].percent + '% (' + weeks[ctx.dataIndex].audited + ' of ' + total + ' machines)',
                                },
                            },
                        },
                    },
                });
            }

            const refillEl = document.getElementById('odRefillChart');
            if (refillEl) {
                const refills = @json($refills['months']);
                new Chart(refillEl, {
                    type: 'bar',
                    data: {
                        labels: refills.map((r) => r.label),
                        datasets: [{
                            label: 'Refills',
                            data: refills.map((r) => r.refills),
                            backgroundColor: theme.bar,
                            borderRadius: 4,
                            maxBarThickness: 28,
                        }],
                    },
                    options: {
                        scales: { x: monthScale, y: countScale },
                        plugins: { legend: { display: false } },
                    },
                });
            }
        });
    </script>
@endif
