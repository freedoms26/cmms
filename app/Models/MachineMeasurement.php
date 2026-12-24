<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

class MachineMeasurement extends Model
{
    use Auditable;

    protected $fillable = [
        'machine_type',
        'measurement_item',
        'unit',
        'standard',
    ];
}
