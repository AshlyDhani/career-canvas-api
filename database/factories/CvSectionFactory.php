<?php

namespace Database\Factories;

use App\Domains\Candidate\Enums\CvSectionType;
use App\Domains\Candidate\Models\Cv;
use App\Domains\Candidate\Models\CvSection;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CvSection>
 */
class CvSectionFactory extends Factory
{
    protected $model = CvSection::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'cv_id' => Cv::factory(),
            'type' => CvSectionType::Summary->value,
            'heading' => 'Professional Summary',
            'content' => ['text' => fake()->paragraph()],
            'sort_order' => 0,
        ];
    }

    public function experience(): static
    {
        return $this->state(fn () => [
            'type' => CvSectionType::Experience->value,
            'heading' => 'Experience',
            'content' => ['items' => [[
                'title' => 'Senior Engineer',
                'company' => 'Acme Ltd',
                'start' => '2020',
                'end' => 'Present',
                'bullets' => ['Led a team of five', 'Shipped a payments platform'],
            ]]],
        ]);
    }
}
