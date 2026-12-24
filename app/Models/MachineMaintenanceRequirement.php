<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

class MachineMaintenanceRequirement extends Model
{
    use Auditable;

    protected $table = 'machine_maintenance_requirements';

    protected $fillable = [
        'machine_type',
        'requires_oil_change',
    ];

    protected $casts = [
        'requires_oil_change' => 'boolean',
    ];
}
