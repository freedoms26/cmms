@extends('layouts.app')

@section('title', 'PIC Discipline Report')

@section('content')
    @php
        $fullWidth = true;
        $label = 'text-xs font-medium text-text-muted';
        $cell = fn ($data) => $data ?? ['achieved' => 0, 'breach' => 0, 'percentage' => 0.0];
        $tone = fn ($percent) => $percent >= 90 ? 'success' : ($percent >= 75 ? 'warning' : 'danger');
        $fmt = fn ($d) => $d ? \Carbon\Carbon::parse($d)->format('d-m-Y') : '-';
    @endphp

    <div class="space-y-5">
        <x-ui.page-header title="PIC Discipline Report" description="Kedisiplinan PIC melengkapi administrasi PM — Pasang Tag, Fill PM, Checklist Kertas, WO Process, Create WO Rep, Closing WO SAP — per quarter. Buka tiap item untuk lihat detail dan isi tanggal selesai." />

        <form method="GET" class="card flex flex-col gap-3 p-4 sm:flex-row sm:flex-wrap sm:items-end">
            @if ($isAdmin)
                <div class="grid gap-1.5 sm:w-36">
                    <label for="rpd-area" class="{{ $label }}">Area</label>
                    <select id="rpd-area" name="area" class="select lg:min-h-9">
                        <option value="">Semua Area</option>
                        @foreach ($areas as $a)
                            <option value="{{ $a }}" @selected($selectedArea === $a)>{{ $a }}</option>
                        @endforeach
                    </select>
                </div>
            @endif
            <div class="grid gap-1.5 sm:w-32">
                <label for="rpd-year" class="{{ $label }}">Tahun</label>
                <select id="rpd-year" name="year" class="select lg:min-h-9">
                    @foreach ($years as $y)
                        <option value="{{ $y }}" @selected($selectedYear == $y)>{{ $y }}</option>
                    @endforeach
                </select>
            </div>
            <div class="grid gap-1.5 sm:w-32">
                <label for="rpd-quarter" class="{{ $label }}">Quarter</label>
                <select id="rpd-quarter" name="quarter" class="select lg:min-h-9">
                    @foreach ($quarters as $q)
                        <option value="{{ $q }}" @selected($selectedQuarter == $q)>Q{{ $q }}</option>
                    @endforeach
                </select>
            </div>
            <div class="grid gap-1.5 sm:w-44">
                <label for="rpd-pic" class="{{ $label }}">PIC</label>
                <select id="rpd-pic" name="pic" class="select lg:min-h-9">
                    <option value="">Semua PIC</option>
                    @foreach ($picOptions as $p)
                        <option value="{{ $p }}" @selected($selectedPic === $p)>{{ \Illuminate\Support\Str::title(strtolower($p)) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="flex gap-2 sm:ml-auto">
                <x-ui.button type="submit" class="flex-1 sm:flex-none lg:min-h-9">Filter</x-ui.button>
                <x-ui.button variant="ghost" href="{{ route('reports.pic-discipline') }}" class="lg:min-h-9">Reset</x-ui.button>
                <x-ui.button variant="outline" href="{{ route('reports.pic-discipline.export', request()->query()) }}" class="lg:min-h-9">Export</x-ui.button>
            </div>
        </form>

        @if (! $canEdit)
            <x-ui.alert tone="info">Mode lihat saja (read-only) — hanya ADMIN dan KOORDINATOR yang bisa mengisi tanggal selesai item manual.</x-ui.alert>
        @endif

        @if ($pics->isEmpty())
            <x-ui.empty-state title="Belum ada data." description="Belum ada PM Schedule yang selesai pada periode Q{{ $selectedQuarter }} {{ $selectedYear }} ini." />
        @else
            @foreach ($pics as $pic)
                @php $average = $cell($overall[$pic->id] ?? null); @endphp
                <div class="card overflow-hidden">
                    <div class="flex items-center justify-between gap-3 border-b border-border p-4">
                        <h2 class="font-semibold text-text">{{ \Illuminate\Support\Str::title(strtolower($pic->name)) }}</h2>
                        <div class="flex items-center gap-2 text-sm">
                            <span class="{{ $label }}">Average</span>
                            <x-ui.badge
                                tone="{{ $tone($average['percentage']) }}"
                                class="pd-average-badge"
                                data-pic-id="{{ $pic->id }}"
                                data-achieved="{{ $average['achieved'] }}"
                                data-breach="{{ $average['breach'] }}"
                            >
                                {{ $average['percentage'] }}%
                            </x-ui.badge>
                        </div>
                    </div>
                    <div class="divide-y divide-border">
                        @foreach ($itemTypes as $itemType)
                            @php
                                $row = $cell($perItem[$pic->id][$itemType->id] ?? null);
                                $itemEntries = $detail[$pic->id][$itemType->id] ?? collect();
                            @endphp
                            <details data-pic-id="{{ $pic->id }}" data-item-id="{{ $itemType->id }}">
                                <summary class="flex cursor-pointer list-none items-center justify-between gap-3 px-4 py-3 text-sm marker:content-none">
                                    <span class="font-medium text-text">{{ $itemType->name }}</span>
                                    <span class="flex items-center gap-2 text-xs text-text-muted">
                                        <span class="pd-item-achieved">{{ $row['achieved'] }}</span>A ·
                                        <span class="pd-item-breach">{{ $row['breach'] }}</span>B ·
                                        <x-ui.badge tone="{{ $tone($row['percentage']) }}" class="pd-item-percent-badge">
                                            <span class="pd-item-percent">{{ $row['percentage'] }}</span>%
                                        </x-ui.badge>
                                    </span>
                                </summary>
                                <div class="overflow-x-auto border-t border-border">
                                    @if ($itemEntries->isEmpty())
                                        <p class="p-4 text-sm text-text-muted">Belum ada PM Schedule pada periode ini.</p>
                                    @else
                                        <table class="data-table min-w-full">
                                            <thead>
                                                <tr>
                                                    <th scope="col">Machine Number</th>
                                                    <th scope="col">Action Date</th>
                                                    <th scope="col">Due Date</th>
                                                    <th scope="col">Completed</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                @foreach ($itemEntries as $entry)
                                                    <tr>
                                                        <td class="whitespace-nowrap font-semibold text-text">{{ $entry->pmSchedule?->machine_number ?? '-' }}</td>
                                                        <td class="whitespace-nowrap">{{ $fmt($entry->pmSchedule?->actual_date) }}</td>
                                                        <td class="whitespace-nowrap">{{ $fmt($entry->due_date) }}</td>
                                                        <td>
                                                            @include('pic-discipline.entries.partials.entry-cell', [
                                                                'entry' => $entry,
                                                                'canEdit' => $canEdit,
                                                                'showInput' => ! $itemType->is_auto,
                                                            ])
                                                        </td>
                                                    </tr>
                                                @endforeach
                                            </tbody>
                                        </table>
                                    @endif
                                </div>
                            </details>
                        @endforeach
                    </div>
                </div>
            @endforeach
        @endif
    </div>

    @if ($canEdit)
        @include('pic-discipline.entries.partials.entry-script', ['baseUrl' => '/pic-discipline/entries'])
    @endif
@endsection
