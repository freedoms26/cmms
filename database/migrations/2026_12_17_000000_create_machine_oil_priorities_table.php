<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('machine_oil_priorities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('machine_id')->constrained('machines')->cascadeOnDelete();
            $table->string('type', 32);
            $table->foreignId('marked_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('marked_by_name');
            $table->timestamp('marked_at');
            $table->timestamp('cleared_at')->nullable();
            $table->string('cleared_by_name')->nullable();
            $table->string('cleared_reason', 32)->nullable();
            $table->timestamps();

            $table->index(['machine_id', 'cleared_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('machine_oil_priorities');
    }
};
