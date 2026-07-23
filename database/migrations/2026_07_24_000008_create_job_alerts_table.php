<?php

use App\Domains\Candidate\Enums\AlertFrequency;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Stream B — job_alerts (Module 5). Per-hub saved searches delivered by email.
 * `filters` mirrors the frontend job-filter vocabulary (keywords, category,
 * location, type, level, mode) as flexible JSON. Actual dispatch is a scheduled
 * job (VPS worker per §7); this stream owns the storage + CRUD surface.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('job_alerts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('hub');
            $table->string('keywords')->nullable();
            $table->json('filters')->nullable();
            $table->string('frequency')->default(AlertFrequency::Daily->value);
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_sent_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'hub']);
            $table->index(['is_active', 'frequency']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('job_alerts');
    }
};
