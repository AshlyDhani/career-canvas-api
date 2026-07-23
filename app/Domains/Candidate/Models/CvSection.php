<?php

namespace App\Domains\Candidate\Models;

use App\Domains\Candidate\Enums\CvSectionType;
use Database\Factories\CvSectionFactory;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One section within a built CV (Module 4). `content` shape depends on `type`.
 */
class CvSection extends Model
{
    /** @use HasFactory<CvSectionFactory> */
    use HasFactory;

    protected $fillable = [
        'cv_id',
        'type',
        'heading',
        'content',
        'sort_order',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => CvSectionType::class,
            'content' => 'array',
            'sort_order' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Cv, $this>
     */
    public function cv(): BelongsTo
    {
        return $this->belongsTo(Cv::class);
    }

    protected static function newFactory(): Factory
    {
        return CvSectionFactory::new();
    }
}
