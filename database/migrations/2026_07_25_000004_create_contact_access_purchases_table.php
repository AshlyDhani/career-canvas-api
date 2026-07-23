<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Stream D — Monetization (Module 10). Contact-access purchases.
 *
 * The MONETISATION half of Stream C's consent flow. Two independent gates must
 * both be open before an employer sees a candidate's contact details:
 *   1. CONSENT  — the candidate accepted the employer's contact_unlock_request
 *                 (Stream C, `contact_unlock_requests.status = accepted`).
 *   2. PAYMENT  — the employer bought access (this table, `status = active`).
 *
 * This stream owns only gate 2. `contact_unlock_request_id` references the
 * Stream C row BY VALUE (no FK — we never alter their table, §3); consent is
 * verified at request time by reading their model. FKs here point only at
 * `users` and this stream's own `payments`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contact_access_purchases', function (Blueprint $table) {
            $table->id();

            $table->foreignId('user_id')->constrained()->cascadeOnDelete();          // the paying employer
            $table->foreignId('candidate_user_id')->constrained('users')->cascadeOnDelete();

            // The Stream C consent record this purchase unlocks (by value, no FK).
            $table->unsignedBigInteger('contact_unlock_request_id')->nullable();

            $table->foreignId('payment_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('credits_spent')->nullable();

            $table->unsignedInteger('amount')->nullable();     // minor units, when paid directly
            $table->string('currency', 3)->nullable();

            $table->string('status')->default('pending');      // pending|active|expired|refunded
            $table->timestamp('activated_at')->nullable();
            $table->timestamp('expires_at')->nullable();

            $table->timestamps();

            // An employer buys access to a given candidate at most once (re-buy re-activates).
            $table->unique(['user_id', 'candidate_user_id']);
            $table->index(['candidate_user_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contact_access_purchases');
    }
};
