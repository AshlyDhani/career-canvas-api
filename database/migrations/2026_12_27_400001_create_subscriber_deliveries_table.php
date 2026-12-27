<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The send log of the job alerts: one row per message sent (or refused) to a
 * subscriber, so an admin can see that the newsletter went out, to whom, with
 * how many jobs, and what went wrong when it did not.
 *
 * `subscribers.source` records how a contact got onto the list: the site's own
 * form, an admin adding them by hand, or an imported list.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscriber_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('subscriber_id')->constrained('subscribers')->cascadeOnDelete();
            $table->string('channel', 20);                        // email|whatsapp
            $table->string('kind', 20);                           // digest|welcome
            $table->string('status', 20);                         // sent|failed
            $table->string('subject')->nullable();
            $table->unsignedInteger('jobs_count')->default(0);    // jobs listed in the message
            $table->unsignedInteger('matched_count')->default(0); // every job that matched
            $table->text('error')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['subscriber_id', 'created_at']);
            $table->index(['created_at', 'status']);
        });

        Schema::table('subscribers', function (Blueprint $table) {
            $table->string('source', 20)->nullable();             // site|admin|import
        });
    }

    public function down(): void
    {
        Schema::table('subscribers', function (Blueprint $table) {
            $table->dropColumn('source');
        });

        Schema::dropIfExists('subscriber_deliveries');
    }
};
