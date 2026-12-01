<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Report-only remarks for a PM row in Gearbox Report Data, unrelated to the Fill PM remarks. */
class GearboxPmRemark extends Model
{
    protected $fillable = [
        'pm_schedule_id',
        'remarks',
        'updated_by',
    ];
}
