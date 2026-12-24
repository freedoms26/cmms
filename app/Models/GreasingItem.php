<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GreasingItem extends Model
{
    use Auditable;

    protected $fillable = [
        'greasing_id',
        'greasing_point_id',
        'machine_type',
        'part_name',
        'amount',
        'method',
        'lubricant_type',
        'is_done',
        'action_date',
    ];

    protected function casts(): array
    {
        return [
            'is_done' => 'boolean',
            'action_date' => 'date',
        ];
    }

    public function greasing(): BelongsTo
    {
        return $this->belongsTo(Greasing::class);
    }

    public function point(): BelongsTo
    {
        return $this->belongsTo(GreasingPoint::class, 'greasing_point_id');
    }
}
