<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('oil_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('machine_id')->constrained('machines')->cascadeOnDelete();

            // Snapshot kept so history remains readable if machine master changes.
            $table->string('machine_number');
            $table->string('device_id', 100)->nullable();

            $table->decimal('oil_level', 8, 2);
            $table->string('unit', 16)->default('L');
            $table->decimal('raw_value', 10, 2)->nullable();
            $table->string('status', 32);
            $table->json('payload')->nullable();

            $table->timestamp('recorded_at');
            $table->timestamps();

            $table->index(['machine_id', 'recorded_at']);
            $table->index(['status', 'recorded_at']);
            $table->index('machine_number');
            $table->index('device_id');
            $table->index('recorded_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('oil_logs');
    }
};
