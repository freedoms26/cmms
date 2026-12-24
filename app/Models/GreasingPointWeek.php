<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GreasingPointWeek extends Model
{
    use Auditable;

    protected $fillable = [
        'greasing_point_id',
        'year',
        'week',
    ];

    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'week' => 'integer',
        ];
    }

    public function point(): BelongsTo
    {
        return $this->belongsTo(GreasingPoint::class, 'greasing_point_id');
    }
}
