<?php

use App\Domains\Candidate\Enums\Hub;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Stream B — candidate_profiles (Module 3).
 *
 * CONSENT-CRITICAL (docs/BACKEND_PLAN.md §5): contact columns live here but are
 * kept in the model's $hidden set and are only ever emitted by the owner's
 * private resource. Public/anonymous representations must never include them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('candidate_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();

            // Public professional fields (safe to expose).
            $table->string('headline')->nullable();
            $table->string('category')->nullable();
            $table->string('level')->nullable();       // Entry|Mid|Senior|Executive (Stream A vocab)
            $table->string('location')->nullable();
            $table->unsignedSmallInteger('years_experience')->nullable();
            $table->string('availability')->nullable(); // Immediately|1 month|3 months|Open to offers
            $table->string('education')->nullable();
            $table->json('work_modes')->nullable();     // ["Remote","Hybrid",...]
            $table->json('employment_types')->nullable();
            $table->json('skills')->nullable();         // ["TypeScript","React",...]
            $table->text('summary')->nullable();
            $table->unsignedInteger('salary_min')->nullable();
            $table->unsignedInteger('salary_max')->nullable();
            $table->string('salary_currency', 3)->default('USD');
            $table->string('preferred_hub')->default(Hub::Zimbabwe->value);

            // CONTACT — private. Never serialized in public/anonymous responses.
            $table->string('contact_name')->nullable();
            $table->string('contact_email')->nullable();
            $table->string('contact_phone')->nullable();
            $table->string('contact_whatsapp')->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('candidate_profiles');
    }
};
