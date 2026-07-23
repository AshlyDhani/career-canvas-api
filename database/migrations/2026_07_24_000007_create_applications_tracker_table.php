<?php

use App\Domains\Candidate\Enums\ApplicationStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Stream B — applications_tracker (Module 5). The candidate's PERSONAL kanban:
 * Saved → Applied → Interview → Offer → Rejected. Distinct from Stream C's
 * `applications` table (employer-side inbox); this is the candidate's own copy
 * and may include jobs applied to off-platform (hence nullable job_id + snapshot).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('applications_tracker', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('job_id')->nullable(); // no FK — see saved_jobs note
            $table->string('hub')->nullable();
            $table->string('status')->default(ApplicationStatus::Saved->value);

            // Snapshot so an entry is meaningful without the canonical job record.
            $table->string('job_title');
            $table->string('company_name')->nullable();
            $table->string('location')->nullable();
            $table->string('job_url')->nullable();

            $table->text('notes')->nullable();
            $table->timestamp('applied_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('applications_tracker');
    }
};
