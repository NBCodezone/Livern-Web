<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Nami has no "list my places" API, so LIVERN staff register each Place ID here
 * and assign it to the account that may link it. Users then pick it from a list.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('nami_place_registrations', function (Blueprint $table) {
            $table->id();
            $table->string('place_id', 120)->unique();
            $table->string('label', 120);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nami_place_registrations');
    }
};
