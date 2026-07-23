<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Stream A — Jobs core (docs/BACKEND_PLAN.md §5).
 *
 * Hubs are the three fixed top-level surfaces of the platform:
 * `zimbabwe`, `cruise-ship`, `remote`. They are seeded, not user-created, so
 * every job belongs to exactly one hub and hub-scoped endpoints stay stable.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hubs', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();      // zimbabwe | cruise-ship | remote
            $table->string('name');
            $table->string('tagline')->nullable();
            $table->text('description')->nullable();
            $table->unsignedSmallInteger('position')->default(0); // display order
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hubs');
    }
};
