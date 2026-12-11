<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Results of the Python training job (machine learning version of the Machine Problem
     * Predictor). Additive and separate from the statistical ai_problem_* tables. Rows keep
     * machine numbers as snapshots so an old run stays readable.
     */
    public function up(): void
    {
        Schema::create('ai_ml_runs', function (Blueprint $table) {
            $table->id();
            $table->string('status', 24)->index(); // TRAINED | INSUFFICIENT_DATA
            $table->string('algorithm_version', 40);
            $table->string('champion', 60)->nullable();
            $table->date('dataset_generated_on')->nullable();
            $table->unsignedInteger('finished_pm_count')->default(0);
            $table->string('reason', 500)->nullable();
            $table->boolean('released')->default(false);
            $table->json('readiness');
            $table->json('split')->nullable();
            $table->json('candidates')->nullable();
            $table->json('cv')->nullable();
            $table->json('metrics')->nullable();
            $table->json('gate')->nullable();
            $table->json('vs_statistical')->nullable();
            $table->json('importance')->nullable();
            $table->timestamps();
        });

        // Every PM x catalog problem the model trained or was tested on.
        Schema::create('ai_ml_dataset_rows', function (Blueprint $table) {
            $table->id();
            $table->foreignId('run_id')->constrained('ai_ml_runs')->cascadeOnDelete();
            $table->string('split', 5); // TRAIN | TEST
            $table->unsignedBigInteger('pm_id');
            $table->unsignedBigInteger('machine_id');
            $table->string('machine_number');
            $table->string('machine_type');
            $table->date('pm_date');
            $table->string('problem_key');
            $table->string('problem');
            $table->string('finding')->nullable();
            $table->boolean('actual');
            $table->decimal('probability', 5, 4);
            $table->unsignedSmallInteger('rank');
            $table->unsignedSmallInteger('baseline_rank');
            $table->unsignedSmallInteger('statistical_rank');
            $table->index(['run_id', 'split', 'pm_id']);
        });

        // Today's top problems per machine, kept even while the release check is open.
        Schema::create('ai_ml_predictions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('run_id')->constrained('ai_ml_runs')->cascadeOnDelete();
            $table->unsignedBigInteger('machine_id');
            $table->string('machine_number');
            $table->string('machine_type');
            $table->unsignedBigInteger('problem_id');
            $table->string('problem_key');
            $table->string('problem');
            $table->unsignedBigInteger('finding_id')->nullable();
            $table->string('finding')->nullable();
            $table->decimal('probability', 5, 4);
            $table->unsignedSmallInteger('rank');
            $table->unsignedSmallInteger('baseline_rank');
            $table->unsignedInteger('type_hits');
            $table->unsignedInteger('type_pm_count');
            $table->json('oil_context')->nullable();
            $table->index(['run_id', 'machine_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_ml_predictions');
        Schema::dropIfExists('ai_ml_dataset_rows');
        Schema::dropIfExists('ai_ml_runs');
    }
};
