<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    /**
     * `year` + `week` (ISO week) mark a row as a weekly job of the new
     * Greasing module. Rows with week = null are the older per-date schedules
     * shown under "Greasing Old".
     */
    public function up(): void
    {
        Schema::table('greasings', function (Blueprint $table) {
            $table->unsignedSmallInteger('year')->nullable()->after('cycle');
            $table->unsignedTinyInteger('week')->nullable()->after('year');
            $table->index(['group_id', 'year', 'week']);
        });

        Schema::table('greasings', function (Blueprint $table) {
            $table->string('cycle')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('greasings', function (Blueprint $table) {
            $table->dropIndex(['group_id', 'year', 'week']);
            $table->dropColumn(['year', 'week']);
        });
    }
};
