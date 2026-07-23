<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Stream D — Monetization (Module 10). Employer credit ledger.
 *
 * An append-only ledger: every grant (+delta) or spend (-delta) is one row, and
 * `balance_after` carries the running total so a balance read is O(1) (latest
 * row) without summing history. Managed transactionally by
 * App\Domains\Monetization\Services\CreditLedger.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('credits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();

            $table->integer('delta');                          // +grant / -spend (whole credits)
            $table->integer('balance_after');                  // running balance after this entry

            $table->string('reason');                          // see App\Domains\Monetization\Enums\CreditReason
            $table->text('note')->nullable();

            // What caused this entry, referenced by value (payment id, job_post id, …).
            $table->string('source_type')->nullable();
            $table->unsignedBigInteger('source_id')->nullable();

            $table->timestamps();

            $table->index(['user_id', 'id']);                  // latest-per-user balance lookup
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('credits');
    }
};
