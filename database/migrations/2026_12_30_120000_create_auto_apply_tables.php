<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Auto apply: a job seeker's own CV and cover letter templates plus the rules
 * for which jobs to apply to, and one row per application written for them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('auto_apply_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            // An admin lets a person use it (each application costs the site money).
            $table->boolean('allowed')->default(false);
            $table->boolean('enabled')->default(false);
            // review: the person approves each application; auto: it is sent at once.
            $table->string('mode', 20)->default('review');

            $table->longText('cv_template')->nullable();
            $table->string('cv_template_name')->nullable();
            // How the template itself prints here: its pages, and boxes whose text is cut off.
            $table->unsignedSmallInteger('cv_pages')->nullable();
            $table->unsignedSmallInteger('cv_clipped')->nullable();
            $table->longText('cover_template')->nullable();
            $table->string('cover_template_name')->nullable();
            $table->unsignedSmallInteger('cover_pages')->nullable();
            $table->unsignedSmallInteger('cover_clipped')->nullable();
            // Pictures the templates use, by file name: [{name, path, mime}].
            $table->json('assets')->nullable();
            // Certificates and other documents sent with every application.
            $table->json('document_ids')->nullable();

            $table->json('hubs')->nullable();
            $table->json('categories')->nullable();
            $table->json('keywords')->nullable();
            $table->json('excluded_keywords')->nullable();
            $table->unsignedSmallInteger('daily_limit')->default(5);
            // Things the writer may say that the CV does not: notice period, salary, relocation.
            $table->text('about')->nullable();

            $table->string('sender_name')->nullable();
            $table->string('reply_to')->nullable();
            // Only jobs posted after this are considered: switching on never applies to old adverts.
            $table->timestamp('jobs_since')->nullable();
            $table->timestamp('last_checked_at')->nullable();
            $table->timestamps();
        });

        Schema::create('auto_applications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('job_listing_id')->nullable()->constrained('job_listings')->nullOnDelete();
            // The job as it was, kept after the listing is purged.
            $table->string('job_title');
            $table->string('company_name')->nullable();
            $table->string('job_url', 1000)->nullable();

            $table->string('status', 20)->index();
            $table->string('to_email')->nullable();
            $table->string('subject', 500)->nullable();
            $table->text('body')->nullable();
            $table->longText('cover_html')->nullable();
            $table->longText('cv_html')->nullable();
            $table->string('cover_path', 500)->nullable();
            $table->string('cv_path', 500)->nullable();
            $table->text('reason')->nullable();
            $table->json('warnings')->nullable();
            $table->text('error')->nullable();
            // What the person asked for when they had it written again.
            $table->text('note')->nullable();

            $table->string('model', 80)->nullable();
            $table->unsignedInteger('input_tokens')->default(0);
            $table->unsignedInteger('output_tokens')->default(0);

            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            // One application per person per vacancy, whatever became of it.
            $table->unique(['user_id', 'job_listing_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('auto_applications');
        Schema::dropIfExists('auto_apply_profiles');
    }
};
