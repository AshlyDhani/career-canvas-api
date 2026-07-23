<?php

namespace Database\Seeders;

use App\Domains\Employer\Enums\ApplicationStatus;
use App\Domains\Employer\Enums\VerificationStatus;
use App\Domains\Employer\Models\Application;
use App\Domains\Employer\Models\ContactUnlockRequest;
use App\Domains\Employer\Models\EmployerProfile;
use App\Domains\Employer\Models\JobPost;
use App\Domains\Shared\Enums\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Stream C demo data. Standalone so it never edits the shared DatabaseSeeder
 * (parallel-safety, BACKEND_PLAN §3):
 *
 *   php artisan db:seed --class=Database\\Seeders\\EmployerSeeder
 *
 * Builds a verified employer with an embed token, a spread of posts across the
 * lifecycle, one applicant, and one pending contact-unlock request — enough to
 * exercise the whole Stream C surface (dashboard + embed) by hand.
 */
class EmployerSeeder extends Seeder
{
    public function run(): void
    {
        $password = env('SEED_PASSWORD', 'password');

        $employerUser = User::firstOrCreate(
            ['email' => 'employer@semitaprint.co.zw'],
            ['name' => 'Demo Employer', 'password' => $password, 'role' => Role::Employer->value],
        );

        $profile = EmployerProfile::updateOrCreate(
            ['user_id' => $employerUser->id],
            [
                'company_name' => 'Sunrise Mining Ltd',
                'slug' => 'sunrise-mining-'.Str::lower(Str::random(6)),
                'description' => 'A Harare-based mining group hiring across Zimbabwe.',
                'website' => 'https://sunrise.example.co.zw',
                'location' => 'Harare, Zimbabwe',
                'industry' => 'Mining',
                'size' => '201-500',
                'contact_email' => 'careers@sunrise.example.co.zw',
                'verification_status' => VerificationStatus::Verified->value,
                'verified_at' => now(),
                'embed_token' => 'demo'.Str::lower(Str::random(36)),
                'embed_settings' => ['theme' => 'auto', 'max_jobs' => 20, 'branding' => true],
            ],
        );

        // A couple of live posts (served by the embed endpoint) + draft + pending.
        $live = JobPost::factory()->live()->create([
            'employer_profile_id' => $profile->id,
            'title' => 'Mining Site Engineer',
            'hub' => 'zimbabwe',
        ]);
        JobPost::factory()->live()->create([
            'employer_profile_id' => $profile->id,
            'title' => 'Remote Data Analyst',
            'hub' => 'remote',
            'is_featured' => true,
        ]);
        JobPost::factory()->create(['employer_profile_id' => $profile->id, 'title' => 'Draft: HR Officer']);
        JobPost::factory()->pending()->create(['employer_profile_id' => $profile->id, 'title' => 'Pending: Accountant']);

        // A candidate applies to the live post.
        $candidate = User::firstOrCreate(
            ['email' => 'candidate@semitaprint.co.zw'],
            ['name' => 'Demo Candidate', 'password' => $password, 'role' => Role::Candidate->value],
        );

        Application::updateOrCreate(
            ['job_post_id' => $live->id, 'candidate_user_id' => $candidate->id],
            ['status' => ApplicationStatus::New->value, 'cover_letter' => 'Keen to join Sunrise.', 'applied_at' => now()],
        );

        // A pending contact-unlock request — contact stays masked until accepted.
        ContactUnlockRequest::updateOrCreate(
            ['employer_profile_id' => $profile->id, 'candidate_user_id' => $candidate->id],
            ['status' => 'pending', 'message' => 'We would love to talk to you.'],
        );
    }
}
