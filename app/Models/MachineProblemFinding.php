<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

class MachineProblemFinding extends Model
{
    use Auditable;

    protected $fillable = [
        'category',
        'finding',
    ];

    public function pmProblems()
    {
        return $this->hasMany(
            PMProblem::class,
            'machine_problem_finding_id'
        );
    }
}
