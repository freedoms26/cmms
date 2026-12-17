<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pm_pending_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pm_schedule_id')->constrained('pm_schedules')->cascadeOnDelete();
            // No FK to pm_checklists: saving a checklist deletes and recreates those rows.
            $table->foreignId('machine_checklist_id')->nullable()->constrained('machine_checklists')->nullOnDelete();
            // "pm" or "checklist:{machine_checklist_id}". Unique with pm_schedule_id,
            // since a nullable machine_checklist_id would let duplicates through.
            $table->string('source_key', 64);
            $table->foreignId('machine_id')->nullable()->constrained('machines')->nullOnDelete();
            $table->string('machine_number')->nullable();
            $table->string('area')->nullable();
            $table->text('remark_snapshot');
            $table->text('description');
            $table->string('status', 20)->default('OPEN');
            $table->string('pr_number', 64)->nullable();
            $table->foreignId('sparepart_id')->nullable()->constrained('spareparts')->nullOnDelete();
            $table->unsignedInteger('qty')->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('pr_submitted_at')->nullable();
            $table->timestamp('part_received_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['pm_schedule_id', 'source_key']);
            $table->index(['area', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pm_pending_items');
    }
};
