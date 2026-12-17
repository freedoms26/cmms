<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** The list the module started with; edited afterwards from the Keywords tab. */
    private const DEFAULTS = ['pr', 'tunggu', 'menunggu', 'belum', 'pending', 'waiting', 'kosong', 'habis', 'next pm', 'pm berikutnya'];

    public function up(): void
    {
        Schema::create('pm_pending_keywords', function (Blueprint $table) {
            $table->id();
            $table->string('keyword', 40)->unique();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        $now = now();
        DB::table('pm_pending_keywords')->insert(array_map(
            fn (string $k) => ['keyword' => $k, 'created_at' => $now, 'updated_at' => $now],
            self::DEFAULTS,
        ));
    }

    public function down(): void
    {
        Schema::dropIfExists('pm_pending_keywords');
    }
};
