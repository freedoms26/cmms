<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // area / machine_type are copied from the Machine master, the same way
        // predictive_work_orders does it.
        Schema::create('predictive_data', function (Blueprint $table) {
            $table->id();
            $table->foreignId('machine_id')->nullable()->constrained()->nullOnDelete();
            $table->string('machine_number');
            $table->string('area');
            $table->string('machine_type')->nullable();
            $table->string('periode', 50)->nullable();
            $table->unsignedSmallInteger('year')->nullable();
            $table->text('failure_description')->nullable();
            $table->string('grade', 50)->nullable();
            $table->string('fault_id', 100)->nullable();
            $table->text('recommendation')->nullable();
            $table->string('pic_analyze')->nullable();
            $table->date('date_measure');
            $table->string('order_number', 100)->nullable()->unique();
            $table->string('category', 20);
            $table->foreignId('work_order_id')->nullable()->constrained('predictive_work_orders')->nullOnDelete();
            // Stays set when the WO is deleted, so the row never recreates it.
            $table->timestamp('wo_created_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['machine_number', 'date_measure']);
            $table->index(['area', 'category']);
            $table->index('date_measure');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('predictive_data');
    }
};
