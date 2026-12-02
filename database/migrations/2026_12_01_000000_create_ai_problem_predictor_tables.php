<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * AI Machine Problem Predictor snapshots. Additive only: nothing here is read
     * by, or writes to, PM tables. A run is frozen so it can later be compared with
     * PMs that started after it; machine and catalog names are stored as snapshots.
     */
    public function up(): void
    {
        Schema::create('ai_problem_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 16)->index(); // RUNNING | COMPLETED | FAILED
            $table->string('algorithm_version', 32);
            $table->json('parameters');
            $table->unsignedInteger('history_pm_count')->default(0);
            $table->date('history_from')->nullable();
            $table->date('history_to')->nullable();
            $table->json('summary')->nullable();
            $table->json('backtest')->nullable();
            $table->text('error')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });

        Schema::create('ai_problem_machines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('run_id')->constrained('ai_problem_runs')->cascadeOnDelete();
            $table->unsignedBigInteger('machine_id')->index();
            $table->string('machine_number');
            $table->string('machine_type');
            $table->string('area');
            $table->string('status', 24); // SUFFICIENT | INSUFFICIENT_DATA
            $table->unsignedInteger('type_pm_count')->default(0);
            $table->boolean('has_evidence')->default(false);
            $table->timestamps();
            $table->unique(['run_id', 'machine_id']);
        });

        // Union of each ranking's top rows; a null rank means "not in that top list".
        Schema::create('ai_problem_predictions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('run_id')->constrained('ai_problem_runs')->cascadeOnDelete();
            $table->unsignedBigInteger('machine_id');
            $table->unsignedBigInteger('machine_problem_id');
            $table->string('problem_key');
            $table->string('problem');
            $table->unsignedSmallInteger('naive_rank')->nullable();
            $table->unsignedBigInteger('naive_finding_id')->nullable();
            $table->unsignedSmallInteger('engine_rank')->nullable();
            $table->unsignedBigInteger('finding_id')->nullable();
            $table->string('finding')->nullable();
            $table->unsignedSmallInteger('evidence_rank')->nullable();
            $table->unsignedBigInteger('evidence_finding_id')->nullable();
            $table->string('evidence_finding')->nullable();
            $table->json('evidence')->nullable();
            $table->decimal('score', 6, 4);
            $table->unsignedInteger('type_hits');
            $table->unsignedInteger('type_total');
            $table->unsignedInteger('pool_hits');
            $table->unsignedInteger('pool_total');
            $table->timestamps();
            $table->index(['run_id', 'machine_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_problem_predictions');
        Schema::dropIfExists('ai_problem_machines');
        Schema::dropIfExists('ai_problem_runs');
    }
};
