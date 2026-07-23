<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Stream A2 — Aggregation. One row per scrape execution of a source, for
 * observability and last-checked tracking. A2 OWNS this table.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('source_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('source_id')->constrained('sources')->cascadeOnDelete();

            $table->string('status')->default('queued');    // queued | running | success | failed

            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();

            // Outcome counters for one run.
            $table->unsignedInteger('listings_found')->default(0);
            $table->unsignedInteger('listings_created')->default(0);
            $table->unsignedInteger('listings_updated')->default(0);
            $table->unsignedInteger('listings_duplicated')->default(0);

            $table->text('error')->nullable();

            $table->timestamps();

            $table->index(['source_id', 'status']);
            $table->index('finished_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('source_runs');
    }
};
