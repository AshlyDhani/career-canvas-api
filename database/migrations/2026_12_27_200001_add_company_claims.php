<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Company ownership.
 *
 * Until now an employer's jobs were filed under whichever `companies` row had
 * the same slug as their profile, so typing a listed company's exact name was
 * enough to post on its page and replace its logo and website.
 *
 *  - `employer_profiles.company_id` - the public company page this employer
 *    publishes under: one they proved is theirs, or a row of their own.
 *  - `claimed_company_id` and the `claim_*` columns - a request to be linked
 *    to a company that is already listed, and how it was decided (a confirmed
 *    work email at the company's domain, or an admin).
 *  - `company_aliases` - the old address and name of a company that was merged
 *    into another, so links forward and new adverts under the old name are
 *    filed with the survivor instead of bringing the duplicate back.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employer_profiles', function (Blueprint $table) {
            $table->foreignId('company_id')->nullable()->constrained('companies')->nullOnDelete();
            $table->foreignId('claimed_company_id')->nullable()->constrained('companies')->nullOnDelete();
            $table->string('claim_status')->nullable();            // pending|approved|rejected
            $table->string('claim_email')->nullable();
            $table->timestamp('claim_email_verified_at')->nullable();
            $table->string('claim_method')->nullable();            // email_domain|admin
            $table->timestamp('claim_decided_at')->nullable();

            $table->index('claim_status');
        });

        Schema::create('company_aliases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->string('slug')->unique();
            $table->string('name')->nullable();
            $table->timestamps();
        });

        // Employers who already have listings keep the company those listings
        // sit under; the newest listing wins.
        DB::table('job_listings')
            ->join('job_posts', 'job_posts.id', '=', 'job_listings.job_post_id')
            ->whereNotNull('job_listings.company_id')
            ->orderBy('job_listings.id')
            ->get(['job_posts.employer_profile_id', 'job_listings.company_id'])
            ->each(function (object $row): void {
                DB::table('employer_profiles')
                    ->where('id', $row->employer_profile_id)
                    ->update(['company_id' => $row->company_id]);
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('company_aliases');

        Schema::table('employer_profiles', function (Blueprint $table) {
            $table->dropIndex(['claim_status']);
            $table->dropConstrainedForeignId('company_id');
            $table->dropConstrainedForeignId('claimed_company_id');
            $table->dropColumn(['claim_status', 'claim_email', 'claim_email_verified_at', 'claim_method', 'claim_decided_at']);
        });
    }
};
