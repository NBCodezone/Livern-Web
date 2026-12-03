<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('households', function (Blueprint $table) {
            // Latest zone status from Nami (/v1/place + /v1/sensing-configuration), refreshed on each sync.
            $table->json('nami_zones')->nullable();
            $table->timestamp('nami_zones_synced_at')->nullable();
        });
        Schema::table('devices', function (Blueprint $table) {
            $table->string('zone_external_id')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('households', function (Blueprint $table) {
            $table->dropColumn(['nami_zones', 'nami_zones_synced_at']);
        });
        Schema::table('devices', function (Blueprint $table) {
            $table->dropColumn('zone_external_id');
        });
    }
};
