<?php

use App\Http\Controllers\Api\MlPredictorController;
use Illuminate\Support\Facades\Route;

// Machine-to-machine calls from the Python training job. Not session based: a bearer token only.
Route::middleware(['ml.token', 'throttle:20,1'])->prefix('ml/problem-predictor')->group(function () {
    Route::get('/dataset', [MlPredictorController::class, 'dataset'])->name('api.ml.dataset');
    Route::post('/results', [MlPredictorController::class, 'store'])->name('api.ml.results');
});
