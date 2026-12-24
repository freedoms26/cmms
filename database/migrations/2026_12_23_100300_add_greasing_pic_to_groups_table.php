<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    /**
     * Default PIC of a group's weekly greasing jobs, by name (the same way
     * greasings.pic stores it). New jobs start with this PIC; it can still
     * be changed per week.
     */
    public function up(): void
    {
        Schema::table('groups', function (Blueprint $table) {
            $table->string('greasing_pic')->nullable()->after('area_id');
        });
    }

    public function down(): void
    {
        Schema::table('groups', function (Blueprint $table) {
            $table->dropColumn('greasing_pic');
        });
    }
};
