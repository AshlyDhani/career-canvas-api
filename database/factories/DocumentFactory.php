<?php

namespace Database\Factories;

use App\Domains\Candidate\Enums\DocumentType;
use App\Domains\Candidate\Models\Document;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Document>
 */
class DocumentFactory extends Factory
{
    protected $model = Document::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory()->candidate(),
            'type' => DocumentType::CvUpload->value,
            'disk' => 'local',
            'path' => 'candidate/documents/'.fake()->uuid().'.pdf',
            'original_name' => 'cv.pdf',
            'mime_type' => 'application/pdf',
            'size' => fake()->numberBetween(1000, 500000),
        ];
    }
}
