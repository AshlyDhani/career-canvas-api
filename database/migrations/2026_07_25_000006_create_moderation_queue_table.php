<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Stream D — Admin (Module 12). The moderation queue.
 *
 * One row per thing awaiting an admin decision: a pending employer, a pending
 * job post, a reported job, a flagged application, … The subject is referenced
 * BY VALUE via (subject_type, subject_id) so the queue can point at any stream's
 * row without an FK (docs/BACKEND_PLAN.md §3). Resolving an item optionally
 * mutates the subject through its OWNER's model — never this table's schema.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('moderation_queue', function (Blueprint $table) {
            $table->id();

            $table->string('type');                            // employer_verification|job_post|job_report|application
            $table->string('subject_type');                    // employer_profile|job_post|job_listing|… (by value)
            $table->unsignedBigInteger('subject_id');

            $table->string('status')->default('pending');      // pending|approved|rejected|resolved
            $table->unsignedTinyInteger('priority')->default(0);
            $table->string('reason')->nullable();
            $table->text('notes')->nullable();

            $table->foreignId('reported_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('resolved_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();

            $table->timestamps();

            $table->index(['status', 'type']);
            $table->index(['subject_type', 'subject_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('moderation_queue');
    }
};
