<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AiProblemRun extends Model
{
    public const RUNNING = 'RUNNING';

    public const COMPLETED = 'COMPLETED';

    public const FAILED = 'FAILED';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'parameters' => 'array',
            'summary' => 'array',
            'backtest' => 'array',
            'history_from' => 'date',
            'history_to' => 'date',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function machines(): HasMany
    {
        return $this->hasMany(AiProblemMachine::class, 'run_id');
    }

    public function predictions(): HasMany
    {
        return $this->hasMany(AiProblemPrediction::class, 'run_id');
    }
}
