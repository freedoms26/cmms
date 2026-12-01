<?php

use App\Models\OilAuditFollowUp;
use App\Models\PMSchedule;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('oil_audit_follow_ups', function (Blueprint $table) {
            $table->string('gearbox_problem')->default('NO')->after('full_check');
        });

        // Flag the follow-ups saved before this column existed.
        $ids = DB::table('oil_audit_follow_up_problems as p')
            ->join('oil_audit_follow_up_findings as f', 'f.oil_audit_follow_up_problem_id', '=', 'p.id')
            ->where('p.problem', OilAuditFollowUp::GEARBOX_PROBLEM)
            ->where(function ($query) {
                foreach (PMSchedule::GEARBOX_KEYWORDS as $keyword) {
                    $query->orWhere('f.finding', 'like', "%{$keyword}%");
                }
            })
            ->pluck('p.oil_audit_follow_up_id');

        DB::table('oil_audit_follow_ups')->whereIn('id', $ids)->update(['gearbox_problem' => 'YES']);
    }

    public function down(): void
    {
        Schema::table('oil_audit_follow_ups', function (Blueprint $table) {
            $table->dropColumn('gearbox_problem');
        });
    }
};
