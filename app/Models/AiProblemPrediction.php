<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AiProblemPrediction extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'evidence' => 'array',
            'score' => 'float',
            'naive_rank' => 'integer',
            'engine_rank' => 'integer',
            'evidence_rank' => 'integer',
        ];
    }
}
