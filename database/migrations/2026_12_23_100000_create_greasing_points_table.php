<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    /**
     * Master list of greasing points for the weekly Greasing module: one row
     * per (group, machine type, machine part), as laid out in the
     * "SCHEDULE GREASING BUL & WWD" Excel form.
     *
     * `amount` is a string because the form holds values like "3+5".
     */
    public function up(): void
    {
        Schema::create('greasing_points', function (Blueprint $table) {
            $table->id();
            $table->foreignId('group_id')->constrained()->restrictOnDelete();
            $table->string('machine_type');
            $table->text('machine_range')->nullable();
            $table->string('part_name');
            $table->unsignedSmallInteger('interval_weeks');
            $table->string('amount')->nullable();
            $table->string('method')->nullable();
            $table->string('lubricant_type')->nullable();
            $table->unsignedTinyInteger('start_week')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['group_id', 'machine_type', 'part_name']);
        });

        Schema::create('greasing_point_weeks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('greasing_point_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('week');
            $table->timestamps();

            $table->unique(['greasing_point_id', 'year', 'week']);
            $table->index(['year', 'week']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('greasing_point_weeks');
        Schema::dropIfExists('greasing_points');
    }
};
