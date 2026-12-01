<?php

namespace App\Http\Controllers;

use App\Models\PicDisciplineEntry;
use Illuminate\Http\Request;

/**
 * AJAX save endpoint for a single manual Kedisiplinan PIC entry — called
 * from the inline date input on the combined report+input page (see
 * PicDisciplineReportController::index() and
 * resources/views/reports/pic-discipline/index.blade.php, which includes
 * resources/views/pic-discipline/entries/partials/entry-cell.blade.php and
 * entry-script.blade.php). ADMIN/KOORDINATOR only — SUPERVISOR and PIC are
 * excluded from this route entirely (see routes/web.php).
 */
class PicDisciplineEntryController extends Controller
{
    public function update(Request $request, PicDisciplineEntry $entry)
    {
        abort_unless(
            PicDisciplineEntry::query()->visibleToUser($request->user())->whereKey($entry->id)->exists(),
            403
        );

        $data = $request->validate([
            'completed_date' => ['nullable', 'date'],
        ]);

        $entry->completed_date = $data['completed_date'] ?: null;
        $entry->recorded_by = $request->user()->id;
        $entry->recomputeStatus();
        $entry->save();

        return response()->json([
            'success' => true,
            'status' => $entry->status,
        ]);
    }
}
