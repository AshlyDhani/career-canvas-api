<?php

namespace App\Domains\Employer\Models;

use App\Domains\Employer\Enums\CompanyClaimStatus;
use App\Domains\Employer\Enums\VerificationStatus;
use App\Domains\Jobs\Models\Company;
use App\Models\User;
use Database\Factories\Employer\EmployerProfileFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * Stream C - an employer's company profile. Also carries the §5.1 embed widget
 * token + settings.
 */
class EmployerProfile extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'company_name',
        'slug',
        'description',
        'website',
        'logo_path',
        'logo_url',
        'country',
        'location',
        'industry',
        'size',
        'contact_email',
        'contact_phone',
        'verification_status',
        'verified_at',
        'embed_token',
        'embed_settings',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'verification_status' => VerificationStatus::class,
            'verified_at' => 'datetime',
            'embed_settings' => 'array',
            'claim_status' => CompanyClaimStatus::class,
            'claim_email_verified_at' => 'datetime',
            'claim_decided_at' => 'datetime',
        ];
    }

    /**
     * The public company page this employer's jobs are filed under. Set by
     * CompanyClaims (a listed company they proved is theirs) or by the first
     * job that goes live (a row of their own). Never mass assigned.
     *
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * A listed company the employer says is theirs; see `claim_status`.
     *
     * @return BelongsTo<Company, $this>
     */
    public function claimedCompany(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'claimed_company_id');
    }

    public function hasPendingClaim(): bool
    {
        return $this->claim_status === CompanyClaimStatus::Pending && $this->claimed_company_id !== null;
    }

    public function claimApproved(): bool
    {
        return $this->claim_status === CompanyClaimStatus::Approved;
    }

    /**
     * The embed token is opaque and secret - never leak it in company/job
     * serializations. Only the owning employer sees it (EmbedResource).
     *
     * @var list<string>
     */
    protected $hidden = ['embed_token'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<JobPost> */
    public function jobPosts(): HasMany
    {
        return $this->hasMany(JobPost::class);
    }

    /** @return HasMany<ContactUnlockRequest> */
    public function contactUnlockRequests(): HasMany
    {
        return $this->hasMany(ContactUnlockRequest::class);
    }

    public function isVerified(): bool
    {
        return $this->verification_status === VerificationStatus::Verified;
    }

    /**
     * Default embed settings merged over whatever the employer has saved, so
     * consumers always get a complete config.
     *
     * @return array<string, mixed>
     */
    public function resolvedEmbedSettings(): array
    {
        return array_merge([
            'theme' => 'auto',      // auto|light|dark
            'max_jobs' => 20,
            'hub' => null,
            'category' => null,
            'branding' => true,     // free tier shows "Powered by"; Stream D flips this
        ], $this->embed_settings ?? []);
    }

    protected static function newFactory(): EmployerProfileFactory
    {
        return EmployerProfileFactory::new();
    }

    /**
     * Generate an opaque, URL-safe, unique embed token.
     */
    public static function newEmbedToken(): string
    {
        return Str::lower(Str::random(40));
    }
}
