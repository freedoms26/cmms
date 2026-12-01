<?php

namespace App\Exports;

use App\Models\PredictiveData;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;

/**
 * Template for Action Predictive > Data Predictive > Import Data. The import
 * requires these headers in this order. Machine Type may stay empty because it
 * comes from the Machine Master. The sample rows use Grade values that create
 * no WO until an Order Number is added.
 */
class PredictiveDataTemplateExport implements FromArray, ShouldAutoSize
{
    public function array(): array
    {
        return [
            array_values(PredictiveData::COLUMNS),
            ['WWD-001', '', '1', '2026', 'High vibration on the motor side', 'Fault', 'F-001', 'Check the bearing', 'Your Name', '10-11-26', '', 'Vibration'],
            ['WWD-002', '', '1', '2026', 'Air leak at the hose joint', 'Fault', 'F-002', 'Replace the fitting', 'Your Name', '10-11-26', '', 'Air Leaked'],
        ];
    }
}
