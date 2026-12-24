<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    /**
     * Checklist lines of a weekly greasing job. The point's details are
     * copied in so a finished job keeps what was actually planned even if
     * the master point is edited or deleted later.
     */
    public function up(): void
    {
        Schema::create('greasing_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('greasing_id')->constrained()->cascadeOnDelete();
            $table->foreignId('greasing_point_id')->nullable()->constrained()->nullOnDelete();
            $table->string('machine_type');
            $table->string('part_name');
            $table->string('amount')->nullable();
            $table->string('method')->nullable();
            $table->string('lubricant_type')->nullable();
            $table->boolean('is_done')->default(false);
            $table->date('action_date')->nullable();
            $table->timestamps();

            $table->unique(['greasing_id', 'greasing_point_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('greasing_items');
    }
};
