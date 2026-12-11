<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreOilLogRequest;
use App\Models\Machine;
use App\Models\OilLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;

class OilLogController extends Controller
{
    public function store(StoreOilLogRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $machine = Machine::query()
            ->where('machine_number', $validated['machine_number'])
            ->firstOrFail();

        $unit = (string) ($validated['unit'] ?? config('oil_monitoring.default_unit', OilLog::DEFAULT_UNIT));
        $oilLevel = (float) $validated['oil_level'];
        $status = OilLog::resolveStatus($oilLevel, $unit);
        $recordedAt = isset($validated['recorded_at'])
            ? Carbon::parse((string) $validated['recorded_at'])
            : now();

        $anomaly = OilLog::evaluateAnomaly($machine, $oilLevel, $unit, $recordedAt);

        $oilLog = OilLog::create([
            'machine_id' => $machine->id,
            'machine_number' => $machine->machine_number,
            'device_id' => $validated['device_id'] ?? null,
            'oil_level' => $oilLevel,
            'unit' => $unit,
            'raw_value' => isset($validated['raw_value']) ? (float) $validated['raw_value'] : null,
            'status' => $status,
            'is_anomaly' => $anomaly['is_anomaly'],
            'anomaly_reason' => $anomaly['reason'],
            'payload' => $request->all(),
            'recorded_at' => $recordedAt,
        ]);

        return response()->json([
            'success' => true,
            'data' => [
                'id' => $oilLog->id,
                'machine_id' => $oilLog->machine_id,
                'machine_number' => $oilLog->machine_number,
                'device_id' => $oilLog->device_id,
                'oil_level' => $oilLog->oil_level,
                'unit' => $oilLog->unit,
                'raw_value' => $oilLog->raw_value,
                'status' => $oilLog->status,
                'is_anomaly' => $oilLog->is_anomaly,
                'anomaly_reason' => $oilLog->anomaly_reason,
                'recorded_at' => $oilLog->recorded_at->toIso8601String(),
            ],
        ], 201);
    }
}
