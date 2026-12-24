<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JobTypeAlias extends Model
{
    use Auditable;

    protected $fillable = ['job_type_id', 'alias'];

    public function jobType(): BelongsTo
    {
        return $this->belongsTo(JobType::class);
    }
}
