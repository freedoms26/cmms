<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * grace_days now means "offset in days from the PM's actual_date" rather
 * than strictly "days of grace after" — negative means the target due_date
 * falls BEFORE actual_date (e.g. Pasang Tag, done the day before the PM:
 * grace_days = -1). SQLite has no real column type enforcement (and no
 * UNSIGNED concept at all), so it already accepts negative integers without
 * a schema change; only MySQL's actual UNSIGNED constraint needs altering.
 * Raw SQL because doctrine/dbal (required by Schema::table()->change()) is
 * not installed in this project.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::getConnection()->getDriverName() === 'sqlite') {
            return;
        }

        DB::statement('ALTER TABLE pic_discipline_item_types MODIFY grace_days INT NOT NULL DEFAULT 5');
    }

    public function down(): void
    {
        if (Schema::getConnection()->getDriverName() === 'sqlite') {
            return;
        }

        DB::statement('ALTER TABLE pic_discipline_item_types MODIFY grace_days INT UNSIGNED NOT NULL DEFAULT 5');
    }
};
