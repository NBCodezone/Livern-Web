<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Nami's own rest tracking (Rest Insights API and rest_insight push events):
 * one insight per night per zone (algorithm v2) or WiDAR device (v1), plus the
 * rest intervals behind it. Kept apart from household_events so activity and
 * event counts are not affected.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rest_insights', function (Blueprint $table) {
            $table->id();
            $table->foreignId('household_id')->constrained()->cascadeOnDelete();
            $table->date('day');                      // the morning the night ends on
            $table->string('algorithm', 8);           // v1 (WiDAR) or v2 (zone Wi-Fi sensing)
            $table->string('source_key', 120);        // zone_id (v2) or device_id (v1)
            $table->string('room_id', 120)->nullable();
            $table->unsignedInteger('total_rest_minutes');
            $table->unsignedInteger('interruptions')->default(0);
            $table->timestamp('went_to_bed_at')->nullable();
            $table->timestamp('out_of_bed_at')->nullable();
            $table->string('nami_id', 120)->nullable();
            $table->string('received_via', 10);       // api or push
            $table->timestamps();
            $table->unique(['household_id', 'day', 'algorithm', 'source_key']);
        });

        Schema::create('rest_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('household_id')->constrained()->cascadeOnDelete();
            $table->string('nami_id', 120);
            $table->string('algorithm', 8);
            $table->string('source_key', 120);
            $table->timestamp('started_at');
            $table->timestamp('ended_at')->nullable();
            $table->timestamps();
            $table->unique(['household_id', 'nami_id']);
            $table->index(['household_id', 'started_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rest_events');
        Schema::dropIfExists('rest_insights');
    }
};
