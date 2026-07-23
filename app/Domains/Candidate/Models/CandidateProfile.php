<?php

namespace App\Domains\Candidate\Models;

use App\Models\User;
use Database\Factories\CandidateProfileFactory;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A candidate's professional profile (Module 3).
 *
 * CONSENT CONTRACT: the `contact_*` columns are PII and are listed in $hidden so
 * they are never leaked by default array/JSON serialization. Only the owner's
 * private resource (CandidateProfileResource) reads them explicitly; the public
 * projection (PublicCandidateResource) never touches them. See docs/BACKEND_PLAN.md §5.
 */
class CandidateProfile extends Model
{
    /** @use HasFactory<CandidateProfileFactory> */
    use HasFactory;

    protected $fillable = [
        'user_id',
        'headline',
        'category',
        'level',
        'location',
        'years_experience',
        'availability',
        'education',
        'work_modes',
        'employment_types',
        'skills',
        'summary',
        'salary_min',
        'salary_max',
        'salary_currency',
        'preferred_hub',
        'contact_name',
        'contact_email',
        'contact_phone',
        'contact_whatsapp',
    ];

    /**
     * Private contact columns — never serialized by default. The masking guarantee
     * of the consent model depends on this list staying in sync with the migration.
     *
     * @var list<string>
     */
    protected $hidden = [
        'contact_name',
        'contact_email',
        'contact_phone',
        'contact_whatsapp',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'work_modes' => 'array',
            'employment_types' => 'array',
            'skills' => 'array',
            'years_experience' => 'integer',
            'salary_min' => 'integer',
            'salary_max' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Factories live under Database\Factories, not this domain namespace. */
    protected static function newFactory(): Factory
    {
        return CandidateProfileFactory::new();
    }
}
