<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Stream D — Trust & Safety (Module 13). Reported jobs.
 *
 * A user (or anonymous visitor) flags a listing as a scam / spam / expired /
 * misleading. The job — a Stream A `job_listings` or Stream C `job_posts` row —
 * is referenced BY VALUE via (job_type, job_id); no FK (§3). Creating a report
 * also enqueues a moderation_queue item so it surfaces in the admin queue.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('job_reports', function (Blueprint $table) {
            $table->id();

            $table->foreignId('reporter_user_id')->nullable()->constrained('users')->nullOnDelete();

            $table->string('job_type');                        // listing|post (by value)
            $table->unsignedBigInteger('job_id');

            $table->string('reason');                          // scam|spam|expired|misleading|duplicate|other
            $table->text('details')->nullable();

            $table->string('status')->default('pending');      // pending|reviewed|actioned|dismissed
            $table->foreignId('reviewed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();

            $table->timestamps();

            $table->index(['status', 'reason']);
            $table->index(['job_type', 'job_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('job_reports');
    }
};
