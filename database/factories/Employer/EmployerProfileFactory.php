<?php

namespace Database\Factories\Employer;

use App\Domains\Employer\Enums\VerificationStatus;
use App\Domains\Employer\Models\EmployerProfile;
use App\Domains\Shared\Enums\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<EmployerProfile>
 */
class EmployerProfileFactory extends Factory
{
    protected $model = EmployerProfile::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        $company = fake()->unique()->company();

        return [
            'user_id' => User::factory()->state(['role' => Role::Employer->value]),
            'company_name' => $company,
            'slug' => Str::slug($company).'-'.Str::lower(Str::random(6)),
            'description' => fake()->paragraph(),
            'website' => 'https://'.fake()->domainName(),
            'location' => fake()->city().', Zimbabwe',
            'industry' => fake()->randomElement(['Technology', 'Mining', 'Agriculture', 'Finance', 'NGO']),
            'size' => fake()->randomElement(['1-10', '11-50', '51-200', '201-500']),
            'contact_email' => fake()->companyEmail(),
            'contact_phone' => '+263'.fake()->numerify('#########'),
            'verification_status' => VerificationStatus::Pending->value,
        ];
    }

    public function verified(): static
    {
        return $this->state(fn () => [
            'verification_status' => VerificationStatus::Verified->value,
            'verified_at' => now(),
        ]);
    }

    public function withEmbedToken(): static
    {
        return $this->state(fn () => ['embed_token' => EmployerProfile::newEmbedToken()]);
    }
}
