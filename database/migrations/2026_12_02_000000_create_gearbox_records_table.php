<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Manual entries only. PM-sourced gearbox rows are read live from pm_schedules.
        Schema::create('gearbox_records', function (Blueprint $table) {
            $table->id();
            $table->string('order_number', 100)->nullable()->index();
            $table->foreignId('machine_id')->nullable()->constrained()->nullOnDelete();
            $table->string('machine_number');
            $table->string('machine_type')->nullable();
            $table->date('action_date')->index();
            $table->string('pic');
            $table->text('problem');
            $table->text('remarks')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gearbox_records');
    }
};
