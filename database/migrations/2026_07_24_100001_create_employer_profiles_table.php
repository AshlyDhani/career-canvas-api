<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Stream C — Employer. Company profile, verification, and the embed widget
 * token/settings (BACKEND_PLAN §5 + §5.1). One profile per employer user.
 *
 * FKs point at `users` only (owned by Session 0); this stream never alters
 * another stream's tables (BACKEND_PLAN §3).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employer_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();

            $table->string('company_name');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->string('website')->nullable();
            $table->string('logo_path')->nullable();
            $table->string('location')->nullable();
            $table->string('industry')->nullable();
            $table->string('size')->nullable();               // e.g. "1-10", "11-50"

            // Public company contact (distinct from the owner's account email).
            $table->string('contact_email')->nullable();
            $table->string('contact_phone')->nullable();

            // Admin approval / verified badge.
            $table->string('verification_status')->default('pending'); // pending|verified|rejected
            $table->timestamp('verified_at')->nullable();

            // §5.1 Embed widget — opaque revocable token + per-employer settings.
            $table->string('embed_token')->nullable()->unique();
            $table->json('embed_settings')->nullable();

            $table->timestamps();

            $table->index('verification_status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employer_profiles');
    }
};
