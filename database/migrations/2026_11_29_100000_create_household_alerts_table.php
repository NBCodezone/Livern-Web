<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('household_alerts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('household_id')->constrained()->cascadeOnDelete();
            $table->foreignId('device_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 40);
            // Makes each alert fire once (e.g. "morning:2026-11-29").
            $table->string('dedupe_key', 191);
            $table->string('title');
            $table->text('body');
            $table->json('data')->nullable();
            $table->timestamp('triggered_at');
            $table->timestamp('resolved_at')->nullable();
            $table->timestamp('notified_at')->nullable();
            $table->timestamps();
            $table->unique(['household_id', 'dedupe_key']);
            $table->index(['household_id', 'triggered_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('household_alerts');
    }
};
