<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Stream A — Jobs core (docs/BACKEND_PLAN.md §5).
 *
 * Free-form tags/skills per listing — the `tags: string[]` on the frontend
 * FeaturedJob. Kept as child rows (a job hasMany tags) rather than a shared
 * vocabulary, matching the aggregated, source-driven nature of the data.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('job_tags', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_listing_id')->constrained('job_listings')->cascadeOnDelete();
            $table->string('label');
            $table->string('slug')->nullable();
            $table->timestamps();

            $table->unique(['job_listing_id', 'label']);
            $table->index('slug');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('job_tags');
    }
};
