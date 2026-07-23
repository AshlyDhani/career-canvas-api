<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Stream C — Employer. The consent gate for candidate contact details.
 *
 * CONSENT CONTRACT (BACKEND_PLAN §5, Stream C): employers NEVER auto-receive
 * candidate contact info. An employer opens a request (status=pending); the
 * candidate accepts or declines; contact is revealed to the employer ONLY while
 * status=accepted. This is enforced server-side — the resource layer masks
 * contact until acceptance.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contact_unlock_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employer_profile_id')->constrained()->cascadeOnDelete();
            $table->foreignId('candidate_user_id')->constrained('users')->cascadeOnDelete();

            $table->string('status')->default('pending');      // pending|accepted|declined
            $table->text('message')->nullable();               // employer's note to the candidate
            $table->timestamp('responded_at')->nullable();

            $table->timestamps();

            // One standing request per employer↔candidate pair (re-request updates it).
            $table->unique(['employer_profile_id', 'candidate_user_id']);
            $table->index(['candidate_user_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contact_unlock_requests');
    }
};
