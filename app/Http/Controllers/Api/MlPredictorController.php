<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreMlResultRequest;
use App\Services\ProblemPredictor\MlResultStore;
use App\Services\ProblemPredictor\PredictorData;
use Illuminate\Http\JsonResponse;

/**
 * Both calls are made by the Python training job and guarded by the `ml.token` middleware.
 */
class MlPredictorController extends Controller
{
    public function dataset(PredictorData $data): JsonResponse
    {
        return response()->json($data->dataset());
    }

    public function store(StoreMlResultRequest $request, MlResultStore $store): JsonResponse
    {
        $run = $store->store($request->validated());

        return response()->json(['run_id' => $run->id, 'status' => $run->status, 'released' => $run->released], 201);
    }
}
