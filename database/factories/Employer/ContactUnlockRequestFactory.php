<?php

namespace Database\Factories\Employer;

use App\Domains\Employer\Enums\UnlockStatus;
use App\Domains\Employer\Models\ContactUnlockRequest;
use App\Domains\Employer\Models\EmployerProfile;
use App\Domains\Shared\Enums\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ContactUnlockRequest>
 */
class ContactUnlockRequestFactory extends Factory
{
    protected $model = ContactUnlockRequest::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'employer_profile_id' => EmployerProfile::factory(),
            'candidate_user_id' => User::factory()->state(['role' => Role::Candidate->value]),
            'status' => UnlockStatus::Pending->value,
            'message' => fake()->sentence(),
        ];
    }

    public function accepted(): static
    {
        return $this->state(fn () => [
            'status' => UnlockStatus::Accepted->value,
            'responded_at' => now(),
        ]);
    }

    public function declined(): static
    {
        return $this->state(fn () => [
            'status' => UnlockStatus::Declined->value,
            'responded_at' => now(),
        ]);
    }
}
