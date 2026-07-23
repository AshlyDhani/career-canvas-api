<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Stream D — Analytics (Module 13). Hub-segmented event log.
 *
 * A single append-only stream of product events — job views, searches,
 * applications, CV registrations/downloads, employer registrations, conversions
 * and CV-writing leads — each stamped with the `hub` it happened in so every
 * metric can be sliced per hub. The subject is referenced BY VALUE.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('analytics_events', function (Blueprint $table) {
            $table->id();

            $table->string('event_type');                      // job_view|search|application|cv_download|…
            $table->string('hub')->nullable();                 // zimbabwe|cruise-ship|remote (null = platform-wide)

            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();

            $table->string('subject_type')->nullable();        // by value
            $table->unsignedBigInteger('subject_id')->nullable();

            $table->json('metadata')->nullable();              // query text, lead contact, referrer, …
            $table->timestamp('occurred_at')->useCurrent();

            $table->timestamps();

            $table->index(['event_type', 'hub']);
            $table->index(['hub', 'occurred_at']);
            $table->index('occurred_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('analytics_events');
    }
};
