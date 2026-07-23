<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Stream A — Jobs core (docs/BACKEND_PLAN.md §5).
 *
 * Employers/companies that jobs are attributed to. Carries the brand-tile
 * fields the frontend job cards render (initials + logo colours), so the
 * mock `FeaturedJob` logo data in src/lib/site-data.ts can be dropped for this.
 *
 * NOTE: this is the aggregation/attribution company record. Stream C owns the
 * distinct `employer_profiles` for registered, self-serve employers.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('companies', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->string('name');
            $table->string('logo', 8)->nullable();          // short initials, e.g. "OM"
            $table->string('logo_bg', 32)->nullable();      // tile background colour
            $table->string('logo_fg', 32)->nullable();      // tile foreground colour
            $table->boolean('logo_bordered')->default(false);
            $table->string('industry')->nullable();
            $table->string('size')->nullable();             // e.g. "51–200"
            $table->string('location')->nullable();         // display HQ location
            $table->string('website')->nullable();
            $table->text('description')->nullable();
            $table->boolean('is_featured')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('companies');
    }
};
