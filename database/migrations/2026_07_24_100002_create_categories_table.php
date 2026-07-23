<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Stream A — Jobs core (docs/BACKEND_PLAN.md §5).
 *
 * The job-category taxonomy shared by the homepage tiles, the /categories page,
 * and the /jobs filters on the frontend (mirrors `JobCategory` in
 * src/lib/site-data.ts). Global — not hub-specific.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->string('name');
            $table->string('blurb')->nullable();        // short label for tiles
            $table->text('description')->nullable();
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('categories');
    }
};
