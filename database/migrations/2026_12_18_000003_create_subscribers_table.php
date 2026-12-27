<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Public job-alert subscribers (no account needed): the footer email box and
 * the WhatsApp alert box. One row per (channel, contact, hub); a re-subscribe
 * reactivates the same row. `token` powers the one-click unsubscribe link.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscribers', function (Blueprint $table) {
            $table->id();
            $table->string('channel');                  // email|whatsapp
            $table->string('contact');                  // email address or E.164-ish phone
            $table->string('hub')->nullable();          // null = all hubs
            $table->string('topic')->default('jobs');   // jobs|cv_builder (launch waitlist)
            $table->string('token', 64)->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_sent_at')->nullable();
            $table->timestamp('unsubscribed_at')->nullable();
            $table->timestamps();

            $table->unique(['channel', 'contact', 'hub', 'topic']);
            $table->index(['channel', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subscribers');
    }
};
