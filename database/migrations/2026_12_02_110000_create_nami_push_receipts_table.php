<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Every verified Nami Push API delivery, keyed by its jti: makes retries harmless
 * (Nami retries up to 4 times) and gives operations an audit trail. Kept 30 days.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('nami_push_receipts', function (Blueprint $table) {
            $table->id();
            $table->string('jti', 120)->unique();
            $table->string('event_type', 60);
            $table->string('place_id', 120)->nullable();
            $table->foreignId('household_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('event_time')->nullable();
            $table->json('payload');
            $table->string('outcome', 60);
            $table->timestamps();
            $table->index(['household_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nami_push_receipts');
    }
};
