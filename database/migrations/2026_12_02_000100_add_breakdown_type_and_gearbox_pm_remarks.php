<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Nullable: records saved before this column existed have no type yet.
        Schema::table('gearbox_records', function (Blueprint $table) {
            $table->string('breakdown_type', 50)->nullable()->after('action_date');
        });

        // Kept apart from pm_schedules so Fill PM and these remarks never overwrite each other.
        Schema::create('gearbox_pm_remarks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pm_schedule_id')->unique()->constrained()->cascadeOnDelete();
            $table->text('remarks');
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gearbox_pm_remarks');

        Schema::table('gearbox_records', function (Blueprint $table) {
            $table->dropColumn('breakdown_type');
        });
    }
};
