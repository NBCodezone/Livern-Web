<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * How far back motion history has been loaded from Nami. Every sync pulls a few
 * older days until NAMI_HISTORY_DAYS is reached, so past data fills in by itself.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('nami_places', function (Blueprint $table) {
            $table->timestamp('history_from')->nullable()->after('last_sync_at');
        });
    }

    public function down(): void
    {
        Schema::table('nami_places', function (Blueprint $table) {
            $table->dropColumn('history_from');
        });
    }
};
