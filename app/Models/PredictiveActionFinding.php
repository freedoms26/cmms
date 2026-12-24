<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PredictiveActionFinding extends Model
{
    use Auditable;

    protected $fillable = ['problem_id', 'finding_option_id', 'finding'];

    public function problem(): BelongsTo
    {
        return $this->belongsTo(PredictiveActionProblem::class, 'problem_id');
    }
}
