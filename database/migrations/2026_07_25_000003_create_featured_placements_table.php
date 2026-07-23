<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Stream D — Monetization (Module 10). Featured / sponsored placements.
 *
 * The source of truth for a paid promotion window over a job. The job itself —
 * a Stream C `job_posts` row (direct) or a Stream A `job_listings` row
 * (aggregated) — is referenced BY VALUE via (placeable_type, placeable_id); no
 * FK, because Stream D never alters those tables (docs/BACKEND_PLAN.md §3).
 *
 * Activated by a confirmed payment or a credit spend. `hub` is denormalised so
 * placements can be queried per hub without joining the referenced job.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('featured_placements', function (Blueprint $table) {
            $table->id();

            $table->string('placement_type')->default('featured'); // featured|sponsored
            $table->string('placeable_type');                  // job_post|job_listing (by value)
            $table->unsignedBigInteger('placeable_id');

            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('payment_id')->nullable()->constrained()->nullOnDelete();

            $table->string('hub')->nullable();                 // zimbabwe|cruise-ship|remote (denormalised)
            $table->unsignedInteger('priority')->default(0);   // higher = shown first among sponsored

            $table->string('status')->default('active');       // active|expired|cancelled
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();

            $table->timestamps();

            $table->index(['placeable_type', 'placeable_id']);
            $table->index(['status', 'ends_at']);
            $table->index(['hub', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('featured_placements');
    }
};
