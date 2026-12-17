<?php

namespace Database\Seeders;

use App\Domains\Shared\Enums\Role;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     *
     * Foundation seed only: the primary owner account plus one demo account per
     * role, so every stream has a login to develop against. Domain seeders
     * (jobs, articles, …) are added by their own streams and called from here.
     *
     * The shared password comes from SEED_PASSWORD in .env (never hardcoded —
     * this repo is public). Falls back to "password" if the env var is unset.
     */
    public function run(): void
    {
        $password = env('SEED_PASSWORD', 'password');

        // Primary owner / admin login.
        User::factory()->create([
            'name' => 'Ashly Dhani',
            'email' => 'ashly@semitaprint.co.zw',
            'password' => $password,
            'role' => Role::Admin->value,
        ]);

        // Demo accounts exist for local development only: production must never
        // ship with well-known logins.
        if (app()->isProduction()) {
            $this->call(SeoContentSeeder::class);

            return;
        }

        // Demo accounts — one per remaining role, same @semitaprint.co.zw domain.
        User::factory()->create([
            'name' => 'Demo Candidate',
            'email' => 'candidate@semitaprint.co.zw',
            'password' => $password,
            'role' => Role::Candidate->value,
        ]);

        User::factory()->create([
            'name' => 'Demo Employer',
            'email' => 'employer@semitaprint.co.zw',
            'password' => $password,
            'role' => Role::Employer->value,
        ]);

        // Streams append their own seeders here, e.g.:
        // $this->call([JobSeeder::class, ArticleSeeder::class]);

        // Stream E — SEO & content: launch blog categories + articles.
        $this->call(SeoContentSeeder::class);
    }
}
