<?php

namespace App\Http\Controllers;

use App\Models\GearboxPmRemark;
use App\Models\GearboxRecord;
use App\Models\PMSchedule;
use App\Services\GearboxReportQuery;
use Illuminate\Http\Request;

/** Remarks are the only editable field on a PM row of Gearbox Report Data. */
class GearboxPmRemarkController extends Controller
{
    public function edit(Request $request, PMSchedule $pmSchedule, GearboxReportQuery $report)
    {
        $row = $this->reportRow($request, $pmSchedule, $report);

        return view('gearbox-records.pm-remarks', [
            'row' => $row,
            'problem' => $report->pmProblemText([$pmSchedule->id])->get($pmSchedule->id),
        ]);
    }

    public function update(Request $request, PMSchedule $pmSchedule, GearboxReportQuery $report)
    {
        $this->reportRow($request, $pmSchedule, $report);

        $remarks = $request->validate(['remarks' => ['nullable', 'string', 'max:2000']])['remarks'] ?? null;

        if ($remarks === null) {
            GearboxPmRemark::where('pm_schedule_id', $pmSchedule->id)->delete();
        } else {
            GearboxPmRemark::updateOrCreate(
                ['pm_schedule_id' => $pmSchedule->id],
                ['remarks' => $remarks, 'updated_by' => $request->user()->id]
            );
        }

        return redirect()->route('reports.gearbox')->with('success', 'Remarks saved.');
    }

    /** 404 when the PM is not listed in the report, 403 when the user may not edit it. */
    private function reportRow(Request $request, PMSchedule $pmSchedule, GearboxReportQuery $report): object
    {
        $row = $report->pmRow($pmSchedule->id);
        abort_if($row === null, 404);
        abort_unless(GearboxRecord::allowsEditingPmRemarks($request->user(), $row->pic), 403);

        return $row;
    }
}
