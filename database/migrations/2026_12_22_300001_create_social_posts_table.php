<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The social media queue and its history: one row per job per platform, so a
 * job can never go out twice on the same page. The flyer that goes with the
 * post is recorded on the row (the job's own flyer, or one of our templates).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('social_posts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_id')->constrained('job_listings')->cascadeOnDelete();
            $table->string('platform', 20);                 // facebook|linkedin
            $table->string('status', 20)->default('queued'); // queued|posted|failed|skipped
            $table->timestamp('scheduled_for')->nullable();
            $table->timestamp('posted_at')->nullable();
            $table->string('flyer_path')->nullable();        // on the public disk
            $table->string('flyer_url', 1000)->nullable();
            $table->boolean('flyer_original')->default(false); // the job's own flyer, not a template
            $table->string('template', 40)->nullable();
            $table->text('caption')->nullable();
            $table->string('external_id')->nullable();       // id the platform gave the post
            $table->string('external_url', 1000)->nullable();
            $table->text('error')->nullable();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->boolean('pinned')->default(false);      // queued by hand: the planner never drops it
            $table->timestamps();

            $table->unique(['job_id', 'platform']);
            $table->index(['platform', 'status', 'scheduled_for']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('social_posts');
    }
};
