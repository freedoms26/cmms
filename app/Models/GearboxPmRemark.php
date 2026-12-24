<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

/** Report-only remarks for a PM row in Gearbox Report Data, unrelated to the Fill PM remarks. */
class GearboxPmRemark extends Model
{
    use Auditable;

    protected $fillable = [
        'pm_schedule_id',
        'remarks',
        'updated_by',
    ];
}
