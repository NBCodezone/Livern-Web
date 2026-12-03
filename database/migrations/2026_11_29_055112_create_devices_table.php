<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('household_id')->constrained()->cascadeOnDelete();
            $table->string('external_id');
            $table->string('name')->nullable();
            $table->string('type', 120)->nullable();
            $table->string('zone_name')->nullable();
            $table->string('room_name')->nullable();
            $table->boolean('online')->nullable();
            $table->json('state')->nullable();
            $table->timestamp('state_checked_at')->nullable();
            $table->timestamps();
            $table->unique(['household_id', 'external_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('devices');
    }
};
