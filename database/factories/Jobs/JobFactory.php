<?php

namespace Database\Factories\Jobs;

use App\Domains\Jobs\Enums\EmploymentType;
use App\Domains\Jobs\Enums\ExperienceLevel;
use App\Domains\Jobs\Enums\HubSlug;
use App\Domains\Jobs\Enums\JobStatus;
use App\Domains\Jobs\Enums\WorkMode;
use App\Domains\Jobs\Models\Category;
use App\Domains\Jobs\Models\Company;
use App\Domains\Jobs\Models\Hub;
use App\Domains\Jobs\Models\Job;
use App\Domains\Jobs\Models\Location;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Job>
 */
class JobFactory extends Factory
{
    protected $model = Job::class;

    public function definition(): array
    {
        $title = fake()->jobTitle();

        return [
            'slug' => Str::slug($title).'-'.fake()->unique()->numberBetween(1, 1_000_000),
            'hub_id' => fn () => self::hubId(HubSlug::Zimbabwe),
            'company_id' => Company::factory(),
            'category_id' => Category::factory(),
            'location_id' => Location::factory(),
            'title' => $title,
            'description' => fake()->paragraphs(2, true),
            'location_label' => fake()->city().', Zimbabwe',
            'is_remote' => false,
            'employment_type' => fake()->randomElement(EmploymentType::values()),
            'experience_level' => fake()->randomElement(ExperienceLevel::values()),
            'work_mode' => WorkMode::OnSite->value,
            'salary_display' => 'USD '.fake()->numberBetween(500, 3000).' – '.fake()->numberBetween(3000, 6000).' / month',
            'salary_min' => fake()->numberBetween(500, 3000) * 100,
            'salary_max' => fake()->numberBetween(3000, 6000) * 100,
            'salary_currency' => 'USD',
            'salary_period' => 'month',
            'salary_is_competitive' => false,
            'source_name' => fake()->randomElement(['Direct', 'Vacancy Mail', 'iHarare Jobs']),
            'source_url' => fake()->url(),
            'apply_url' => fake()->url(),
            'status' => JobStatus::Published->value,
            'is_featured' => false,
            'published_at' => fake()->dateTimeBetween('-2 weeks', 'now'),
            'deadline_at' => fake()->dateTimeBetween('+1 week', '+2 months'),
        ];
    }

    public function configure(): static
    {
        // Keep the search haystack in sync once relations (company/category/tags) exist.
        return $this->afterCreating(fn (Job $job) => $job->refreshSearchDocument());
    }

    /** Resolve (or create once) a fixed hub by slug, so many jobs share one hub row. */
    private static function hubId(HubSlug $slug): int
    {
        return Hub::firstOrCreate(
            ['slug' => $slug->value],
            ['name' => Str::title(str_replace('-', ' ', $slug->value))],
        )->id;
    }

    public function forHub(HubSlug $slug): static
    {
        return $this->state(fn () => ['hub_id' => self::hubId($slug)]);
    }

    public function featured(): static
    {
        return $this->state(fn () => ['is_featured' => true]);
    }

    public function draft(): static
    {
        return $this->state(fn () => ['status' => JobStatus::Draft->value]);
    }

    public function expired(): static
    {
        return $this->state(fn () => [
            'status' => JobStatus::Expired->value,
            'deadline_at' => fake()->dateTimeBetween('-1 month', '-1 day'),
        ]);
    }

    /** A published listing whose deadline is imminent (for closing-soon sort). */
    public function closingSoon(): static
    {
        return $this->state(fn () => [
            'status' => JobStatus::Published->value,
            'deadline_at' => fake()->dateTimeBetween('+1 day', '+5 days'),
        ]);
    }

    public function remote(): static
    {
        return $this->state(fn () => [
            'hub_id' => self::hubId(HubSlug::Remote),
            'is_remote' => true,
            'work_mode' => WorkMode::Remote->value,
            'location_label' => 'Remote',
            'location_id' => null,
            'remote_eligibility_label' => fake()->randomElement(['Open worldwide', 'Africa only', 'Zimbabwe only']),
            'remote_time_zone' => 'CAT (UTC+2)',
            'remote_salary_currency' => 'USD',
        ]);
    }

    public function cruise(): static
    {
        return $this->state(fn () => [
            'hub_id' => self::hubId(HubSlug::CruiseShip),
            'location_label' => 'Cruise ship',
            'location_id' => null,
            'cruise_line' => fake()->randomElement(['Royal Caribbean', 'Carnival', 'MSC Cruises']),
            'cruise_contract_duration' => fake()->randomElement(['4 months', '6 months', '8 months']),
            'cruise_certifications' => ['STCW Basic Safety Training', 'Valid Seaman’s Book'],
            'cruise_zw_eligible' => true,
        ]);
    }
}
