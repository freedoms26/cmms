<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AiMlRun extends Model
{
    public const TRAINED = 'TRAINED';

    public const INSUFFICIENT = 'INSUFFICIENT_DATA';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'released' => 'boolean',
            'dataset_generated_on' => 'date',
            'readiness' => 'array',
            'split' => 'array',
            'candidates' => 'array',
            'cv' => 'array',
            'metrics' => 'array',
            'gate' => 'array',
            'vs_statistical' => 'array',
            'importance' => 'array',
        ];
    }

    public function isTrained(): bool
    {
        return $this->status === self::TRAINED;
    }

    public function datasetRows(): HasMany
    {
        return $this->hasMany(AiMlDatasetRow::class, 'run_id');
    }

    public function predictions(): HasMany
    {
        return $this->hasMany(AiMlPrediction::class, 'run_id');
    }
}
