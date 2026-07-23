<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Stream D — Monetization (Module 10). The manual payment-confirmation ledger.
 *
 * Zimbabwe has no card-rail we can rely on, so every paid feature runs through a
 * human-confirmed workflow: the payer submits a reference (bank transfer / mobile
 * money / cash), an admin confirms it, and confirmation FULFILS the purchase
 * (grants credits, activates a featured placement, unlocks contact access, flips
 * white-label branding, …). See App\Domains\Monetization\Services\PaymentFulfillment.
 *
 * FKs point only at `users` (owned by Session 0). The optional `payable_*` pair
 * references another stream's row (a job_post, cv_template, …) BY VALUE — no
 * constraint — because Stream D never alters another stream's tables
 * (docs/BACKEND_PLAN.md §3).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();

            $table->string('purpose');                         // see App\Domains\Monetization\Enums\PaymentPurpose
            $table->string('method');                          // bank_transfer|mobile_money|cash|other
            $table->string('reference')->nullable();           // payer-supplied txn reference

            // Money as integer minor units + ISO-4217 currency (docs/API.md §2).
            $table->unsignedInteger('amount');
            $table->string('currency', 3)->default('USD');

            // Optional target of the payment, referenced by value (no cross-stream FK).
            $table->string('payable_type')->nullable();        // job_post|job_listing|cv_template|candidate_user
            $table->unsignedBigInteger('payable_id')->nullable();

            $table->string('status')->default('pending');      // pending|confirmed|rejected

            $table->foreignId('confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('confirmed_at')->nullable();
            $table->text('admin_note')->nullable();

            // Purpose-specific fulfilment hints (e.g. credits to grant, days to feature).
            $table->json('metadata')->nullable();

            $table->timestamps();

            $table->index(['user_id', 'status']);
            $table->index(['status', 'purpose']);
            $table->index(['payable_type', 'payable_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
