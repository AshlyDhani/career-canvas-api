<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Stream C — Employer. Applications inbox for direct job posts.
 * Status pipeline: new → reviewed → shortlisted → rejected/hired.
 *
 * `candidate_user_id` FKs to `users` (the applicant), never to Stream B's
 * candidate tables — Stream C stays self-contained (BACKEND_PLAN §3).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('applications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_post_id')->constrained()->cascadeOnDelete();
            $table->foreignId('candidate_user_id')->constrained('users')->cascadeOnDelete();

            $table->string('status')->default('new');          // new|reviewed|shortlisted|rejected|hired
            $table->text('cover_letter')->nullable();
            $table->json('answers')->nullable();               // screening answers snapshot
            $table->timestamp('applied_at');

            $table->timestamps();

            // A candidate may apply to a given post once.
            $table->unique(['job_post_id', 'candidate_user_id']);
            $table->index(['job_post_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('applications');
    }
};
