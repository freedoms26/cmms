<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AiMlDatasetRow extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['actual' => 'boolean', 'probability' => 'float', 'pm_date' => 'date'];
    }
}
