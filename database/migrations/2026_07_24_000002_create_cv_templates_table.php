<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Stream B — cv_templates (Module 4).
 *
 * The three canonical ATS-friendly templates are seeded here (idempotent) so the
 * CV builder + PDF download work immediately after `migrate`, in tests, and in
 * CI — without depending on the shared DatabaseSeeder (parallel-safety, §3).
 * Premium templates are flagged for Stream D monetization but always available
 * to build with in this stream.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cv_templates', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();          // stable slug used by the PDF renderer
            $table->string('name');
            $table->string('description')->nullable();
            $table->boolean('is_premium')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        $now = now();

        DB::table('cv_templates')->insert([
            [
                'key' => 'ats-classic',
                'name' => 'ATS Classic',
                'description' => 'Single-column serif layout with clear section headings. Maximum applicant-tracking-system compatibility.',
                'is_premium' => false,
                'is_active' => true,
                'sort_order' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'key' => 'ats-modern',
                'name' => 'ATS Modern',
                'description' => 'Clean sans-serif layout with a subtle accent rule. ATS-safe single column, contemporary look.',
                'is_premium' => false,
                'is_active' => true,
                'sort_order' => 2,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'key' => 'ats-minimal',
                'name' => 'ATS Minimal',
                'description' => 'Compact, high-density single-column layout for experienced candidates with a lot to fit on one page.',
                'is_premium' => false,
                'is_active' => true,
                'sort_order' => 3,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('cv_templates');
    }
};
