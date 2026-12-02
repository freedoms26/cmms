<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AiProblemMachine extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['has_evidence' => 'boolean'];
    }
}
