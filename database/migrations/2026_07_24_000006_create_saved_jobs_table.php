<?php

use App\Domains\Candidate\Enums\JobSource;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Stream B — saved_jobs (Module 5, "saved/recently-viewed by hub").
 *
 * A saved job is a polymorphic reference `(job_source, job_id)` to either
 * `job_listings` (Stream A, aggregated) or `job_posts` (Stream C, direct posts).
 * There is NO database-level FK: both target tables are owned by other streams
 * (docs/BACKEND_PLAN.md §3) and may not both exist at migrate time. A
 * denormalised snapshot lets the "saved" list render regardless and survives an
 * upstream job being expired/removed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('saved_jobs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('job_source')->default(JobSource::Listing->value);
            $table->unsignedBigInteger('job_id');
            $table->string('hub');

            // Lightweight snapshot (the owning stream holds the canonical record).
            $table->string('job_title')->nullable();
            $table->string('company_name')->nullable();
            $table->string('location')->nullable();

            $table->timestamps();

            // A candidate saves a given job from a given source at most once.
            $table->unique(['user_id', 'job_source', 'job_id']);
            $table->index(['user_id', 'hub']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('saved_jobs');
    }
};
