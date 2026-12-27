<?php

namespace Database\Factories;

use App\Domains\Candidate\Enums\Hub;
use App\Domains\Candidate\Models\CandidateProfile;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CandidateProfile>
 */
class CandidateProfileFactory extends Factory
{
    protected $model = CandidateProfile::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory()->candidate(),
            'headline' => fake()->jobTitle(),
            'category' => fake()->randomElement(['Technology', 'Accounting & Finance', 'Engineering', 'Healthcare & Medical']),
            'level' => fake()->randomElement(['Entry', 'Mid', 'Senior', 'Executive']),
            'location' => fake()->randomElement(['Harare', 'Bulawayo', 'Mutare', 'Remote']),
            'years_experience' => fake()->numberBetween(0, 20),
            'availability' => fake()->randomElement(['Immediately', '1 month', '3 months', 'Open to offers']),
            'education' => "Bachelor's Degree",
            'work_modes' => ['Remote', 'Hybrid'],
            'employment_types' => ['Full-time'],
            'skills' => fake()->randomElements(['PHP', 'Laravel', 'React', 'SQL', 'AWS', 'Python'], 3),
            'summary' => fake()->paragraph(),
            'salary_min' => 1500,
            'salary_max' => 3000,
            'salary_currency' => 'USD',
            'preferred_hub' => Hub::Zimbabwe->value,
            'contact_name' => fake()->name(),
            'contact_email' => fake()->safeEmail(),
            'contact_phone' => '+263 77 000 0000',
            'contact_whatsapp' => '+263 77 000 0000',
        ];
    }
}
