<?php

namespace Database\Factories\Admin;

use App\Domains\Admin\Models\Promotion;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Promotion>
 */
class PromotionFactory extends Factory
{
    protected $model = Promotion::class;

    /** @return array<string, mixed> A live affiliate card that fits every position. */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->words(3, true),
            'partner' => 'Acme',
            'kind' => Promotion::KIND_CARD,
            'is_affiliate' => true,
            'is_active' => true,
            'weight' => 1,
            'headline' => 'Study online for a degree',
            'body' => 'Scholarships are available.',
            'cta' => 'Apply now',
            'target_url' => 'https://partner.example/offer?ref=abc',
        ];
    }

    public function image(): static
    {
        return $this->state([
            'kind' => Promotion::KIND_IMAGE,
            'image_path' => 'images/partners/interserver/vps-blue-w728h90.gif',
            'width' => 728,
            'height' => 90,
            'headline' => null,
        ]);
    }

    public function widget(): static
    {
        return $this->state([
            'kind' => Promotion::KIND_WIDGET,
            'embed_url' => 'https://widgets.example/search?partner=1',
            'height' => 200,
            'headline' => null,
            'target_url' => null,
        ]);
    }

    /** A client's paid placement: it has its positions outright. */
    public function booked(): static
    {
        return $this->state(['is_booked' => true]);
    }

    /** The site's own link: not sponsored, not counted. */
    public function own(): static
    {
        return $this->state(['is_affiliate' => false]);
    }
}
