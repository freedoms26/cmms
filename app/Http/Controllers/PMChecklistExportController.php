<?php

namespace App\Http\Controllers;

use App\Models\MachineChecklist;
use App\Models\PMChecklist;
use App\Models\PMSchedule;
use App\Support\AreaAuthorizationScope;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use Throwable;

/**
 * PM checklist as a printable PDF laid out like the desktop fill table: one
 * box per action. Filled from a PM schedule, or blank per machine type for
 * filling in by hand. Routes are ADMIN / KOORDINATOR only.
 */
class PMChecklistExportController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();

        $machineTypes = MachineChecklist::query()
            ->distinct()
            ->orderBy('machine_type')
            ->pluck('machine_type');

        $query = PMSchedule::query()->whereHas('checklists');
        AreaAuthorizationScope::apply($query, $user, 'area', 'pic');

        if ($request->filled('search')) {
            $search = $request->string('search')->trim()->value();
            $query->where(fn ($q) => $q
                ->where('machine_number', 'like', "%{$search}%")
                ->orWhere('order_number', 'like', "%{$search}%"));
        }

        $schedules = $query
            ->orderByDesc('plan_date')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        return view('machine-checklists.export', compact('machineTypes', 'schedules'));
    }

    public function schedule(Request $request, PMSchedule $pmSchedule): JsonResponse
    {
        abort_unless($pmSchedule->isAccessibleBy($request->user()), 403);

        $results = PMChecklist::where('pm_schedule_id', $pmSchedule->id)
            ->get()
            ->keyBy('machine_checklist_id');

        $date = $pmSchedule->actual_date ?? $pmSchedule->plan_date;

        return $this->pdf([
            'items' => $this->items($pmSchedule->machine_type),
            'results' => $results,
            'header' => [
                'Machine Number' => $pmSchedule->machine_number,
                'Machine Type' => $pmSchedule->machine_type,
                'Order Number' => $pmSchedule->order_number,
                'PIC' => $pmSchedule->pic,
                'PM Date' => $date ? Carbon::parse($date)->format('d-m-Y') : null,
                'Status' => $pmSchedule->status ? ucwords(strtolower(str_replace('_', ' ', $pmSchedule->status))) : null,
            ],
            'blank' => false,
        ], 'Checklist_'.$this->slug($pmSchedule->machine_number).'_'.$this->slug($pmSchedule->order_number).'_'
            .($date ? Carbon::parse($date)->format('Y-m-d') : now()->format('Y-m-d')).'.pdf', [
                'pm_schedule_id' => $pmSchedule->id,
            ]);
    }

    public function blank(Request $request): JsonResponse
    {
        $machineType = $request->string('machine_type')->trim()->value();
        $items = $this->items($machineType);
        abort_if($items->isEmpty(), 404, 'No checklist item is set up for this machine type.');

        return $this->pdf([
            'items' => $items,
            'results' => collect(),
            'header' => [
                'Machine Number' => null,
                'Machine Type' => $machineType,
                'Order Number' => null,
                'PIC' => null,
                'PM Date' => null,
            ],
            'blank' => true,
        ], 'Checklist_Blank_'.$this->slug($machineType).'.pdf', [
            'machine_type' => $machineType,
        ]);
    }

    /** @return Collection<int, MachineChecklist> */
    private function items(?string $machineType): Collection
    {
        return MachineChecklist::where('machine_type', $machineType)
            ->orderBy('section_order')
            ->orderBy('item_order')
            ->get();
    }

    /**
     * JSON {filename, content: base64} instead of a raw PDF response, same as
     * PMScheduleController::exportPdf(), so download managers do not hijack it.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $logContext
     */
    private function pdf(array $data, string $filename, array $logContext): JsonResponse
    {
        try {
            $pdf = Pdf::loadView('pm-schedules.checklist-pdf', $data + [
                'generatedAt' => now()->format('d-m-Y H:i'),
            ])->setPaper('a4', 'portrait');

            return response()->json([
                'filename' => $filename,
                'content' => base64_encode($pdf->output()),
            ]);
        } catch (Throwable $e) {
            Log::error('Failed to generate PM checklist PDF', $logContext + ['error' => $e->getMessage()]);

            abort(500, 'Failed to generate PDF. Please try again later.');
        }
    }

    private function slug(?string $value): string
    {
        $clean = preg_replace('/[^A-Za-z0-9_-]/', '', (string) $value);

        return $clean !== '' ? $clean : 'NA';
    }
}
