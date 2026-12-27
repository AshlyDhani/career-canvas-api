<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Stream A - Jobs core (docs/BACKEND_PLAN.md §5).
 *
 * Normalised places used for location filtering (the frontend filters by city;
 * see `cityOf()` in src/lib/site-data.ts). Zimbabwe cities carry a province;
 * cross-hub places (e.g. cruise "Cruise ship") may leave province/country null.
 * A job also stores a denormalised `location_label` for display, so remote /
 * cruise listings that have no fixed city still render.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('locations', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->string('name');                 // city / place, e.g. "Harare"
            $table->string('province')->nullable();  // e.g. "Harare Metropolitan"
            $table->string('country')->nullable()->default('Zimbabwe');
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('locations');
    }
};
