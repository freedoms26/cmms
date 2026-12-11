<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('oil_logs', function (Blueprint $table) {
            $table->boolean('is_anomaly')->default(false)->after('status');
            $table->string('anomaly_reason')->nullable()->after('is_anomaly');

            $table->index(['machine_id', 'is_anomaly', 'recorded_at']);
        });
    }

    public function down(): void
    {
        Schema::table('oil_logs', function (Blueprint $table) {
            $table->dropIndex(['machine_id', 'is_anomaly', 'recorded_at']);
            $table->dropColumn(['is_anomaly', 'anomaly_reason']);
        });
    }
};
