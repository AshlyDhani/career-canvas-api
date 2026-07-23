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
     * Foundation seed only: one account per role so every stream has a login to
     * develop against. Domain seeders (jobs, articles, …) are added by their
     * own streams and called from here.
     */
    public function run(): void
    {
        User::factory()->create([
            'name' => 'Demo Admin',
            'email' => 'admin@career-canvas.test',
            'password' => 'password',
            'role' => Role::Admin->value,
        ]);

        User::factory()->create([
            'name' => 'Demo Candidate',
            'email' => 'candidate@career-canvas.test',
            'password' => 'password',
            'role' => Role::Candidate->value,
        ]);

        User::factory()->create([
            'name' => 'Demo Employer',
            'email' => 'employer@career-canvas.test',
            'password' => 'password',
            'role' => Role::Employer->value,
        ]);

        // Streams append their own seeders here, e.g.:
        // $this->call([JobSeeder::class, ArticleSeeder::class]);
    }
}
