{{-- Desktop row: the 12 data columns in PredictiveData::COLUMNS order, then WO and actions. --}}
<tr class="align-top">
    <td class="whitespace-nowrap font-medium text-text">{{ $row->machine_number }}</td>
    <td class="whitespace-nowrap">{{ $row->machine_type ?: '-' }}</td>
    <td class="whitespace-nowrap">{{ $row->periode ?: '-' }}</td>
    <td class="whitespace-nowrap">{{ $row->year ?: '-' }}</td>
    <td class="min-w-56">{{ $row->failure_description ?: '-' }}</td>
    <td class="whitespace-nowrap">
        @if ($row->isFault())
            <x-ui.badge tone="danger">{{ $row->grade }}</x-ui.badge>
        @else
            {{ $row->grade ?: '-' }}
        @endif
    </td>
    <td class="whitespace-nowrap">{{ $row->fault_id ?: '-' }}</td>
    <td class="min-w-56">{{ $row->recommendation ?: '-' }}</td>
    <td class="whitespace-nowrap">{{ $row->pic_analyze ?: '-' }}</td>
    <td class="whitespace-nowrap">{{ $row->date_measure->format('d-m-Y') }}</td>
    <td class="whitespace-nowrap">{{ $row->order_number ?: '-' }}</td>
    <td class="whitespace-nowrap">{{ $row->categoryLabel() }}</td>
    <td class="min-w-40">@include('predictive.partials.data-wo-status', ['row' => $row])</td>
    @if ($canManage)
        <td class="sticky right-0 whitespace-nowrap bg-surface shadow-[-10px_0_10px_-10px_rgb(15_23_42/0.25)]">
            @include('predictive.partials.data-buttons', ['row' => $row, 'size' => 'row'])
        </td>
    @endif
</tr>
