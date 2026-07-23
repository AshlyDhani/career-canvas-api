<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Stream A2 — Aggregation. Staging table: the raw item as fetched, before it is
 * normalized and promoted into Stream A's `job_listings` via JobIngestionService.
 * A2 OWNS this table.
 *
 * Dedup key: `fingerprint` = sha1(normalized title | company | location)
 * (docs/BACKEND_PLAN.md §5 "title+company+location hash"). Unique per source so
 * a re-run updates rather than duplicates; also indexed globally so the same job
 * seen across two sources collapses onto one promoted listing.
 *
 * `job_listing_id` is a loose reference (no FK) to the promoted listing — the
 * platform's cross-stream convention (Stream B/C never FK across streams), so
 * this table never depends on A's schema at migrate time and A can never break
 * our migrations. It is the attribution back-link used by expiry.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('raw_listings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('source_id')->constrained('sources')->cascadeOnDelete();
            $table->foreignId('source_run_id')->nullable()->constrained('source_runs')->nullOnDelete();

            $table->string('external_id')->nullable();       // source guid/permalink id
            $table->string('fingerprint', 40)->index();      // sha1 of title|company|location
            $table->string('content_hash', 40)->nullable();  // sha1 of raw payload → detect changes

            // Extracted, human-readable fields (also kept raw in `payload`).
            $table->string('title')->nullable();
            $table->string('company')->nullable();
            $table->string('location')->nullable();
            $table->string('url')->nullable();               // source listing URL (attribution)
            $table->string('apply_url')->nullable();

            $table->json('payload')->nullable();             // full raw item as fetched

            $table->string('status')->default('pending');    // pending | promoted | duplicate | ignored
            $table->unsignedBigInteger('job_listing_id')->nullable()->index();

            $table->timestamp('fetched_at')->nullable();     // last time this item was seen (last-checked)
            $table->timestamp('promoted_at')->nullable();

            $table->timestamps();

            $table->unique(['source_id', 'fingerprint']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('raw_listings');
    }
};
