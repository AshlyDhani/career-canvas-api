<?php

namespace App\Domains\Employer\Services;

use App\Domains\Admin\Services\AdminAudit;
use App\Domains\Employer\Enums\CompanyClaimStatus;
use App\Domains\Employer\Models\EmployerProfile;
use App\Domains\Employer\Models\JobPost;
use App\Domains\Employer\Notifications\CompanyClaimDecided;
use App\Domains\Employer\Notifications\ConfirmCompanyClaim;
use App\Domains\Employer\Support\EmailDomains;
use App\Domains\Jobs\Models\Company;
use App\Domains\Jobs\Models\Job;
use App\Domains\Jobs\Services\CompanyMerger;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * An employer saying "that listed company is ours", and how we decide.
 *
 * Most companies on the site were listed by us from their adverts, before
 * anyone from the company signed up. Posting under such a page (and changing
 * its logo and website) takes proof:
 *
 *  - Instant: the employer opens a link sent to a work email, and that email
 *    is at the company's own domain. That is the domain of the website on
 *    file; for the many companies we hold no website for, a domain that
 *    spells the company's name (EmailDomains::namesCompany).
 *  - By hand: a personal mailbox (Gmail and the like), or a domain that
 *    matches neither. An admin approves or rejects from the Employers screen.
 *
 * Until a claim is approved the employer's jobs go under a company page of
 * their own (JobPostSyndicationService); approval moves them across.
 */
class CompanyClaims
{
    public const METHOD_EMAIL_DOMAIN = 'email_domain';

    public const METHOD_ADMIN = 'admin';

    /** The work email proves it once confirmed. */
    public const OUTLOOK_INSTANT = 'instant';

    /** A company address, but nothing on file ties its domain to this company: an admin decides. */
    public const OUTLOOK_REVIEW = 'review';

    /** A mailbox anyone can open: no link is sent, an admin decides. */
    public const OUTLOOK_PERSONAL = 'personal';

    public function __construct(
        private readonly CompanyMerger $merger,
        private readonly JobPostSyndicationService $syndication,
        private readonly AdminAudit $audit,
    ) {}

    public static function linkDays(): int
    {
        return max(1, (int) config('employer.claims.link_days', 3));
    }

    /**
     * Companies for the "is yours already listed?" picker: id => label.
     *
     * @return array<int, string>
     */
    public function search(string $term, int $limit = 20): array
    {
        return $this->matches($term, $limit)
            ->mapWithKeys(fn (Company $company) => [$company->id => $this->label($company)])
            ->all();
    }

    /**
     * Listed companies whose name contains the term, busiest first.
     *
     * @return Collection<int, Company>
     */
    public function matches(string $term, int $limit = 20): Collection
    {
        $term = trim($term);

        if (mb_strlen($term) < 2) {
            return new Collection;
        }

        $like = '%'.addcslashes(mb_strtolower($term), '%_\\').'%';

        return Company::query()
            ->whereRaw('lower(name) like ?', [$like])
            ->withCount(['jobs as open_jobs_count' => fn ($q) => $q->published()])
            ->orderByDesc('open_jobs_count')
            ->orderBy('name')
            ->limit($limit)
            ->get()
            ->toBase();
    }

    public function label(Company $company): string
    {
        $open = $company->open_jobs_count ?? $company->jobs()->published()->count();

        return $open > 0
            ? $company->name.' ('.$open.' open '.Str::plural('job', $open).')'
            : $company->name;
    }

    /** The listed company with exactly this name (or that carried it before a merge). */
    public function suggestion(?string $companyName): ?Company
    {
        return Company::findBySlugOrAlias(Str::slug((string) $companyName));
    }

    /** What a claim on $company with this work email will take. */
    public function outlook(Company $company, ?string $email): string
    {
        $domain = EmailDomains::ofEmail($email);

        if ($domain === null || EmailDomains::isPersonal($domain)) {
            return self::OUTLOOK_PERSONAL;
        }

        return $this->domainMatches($company, $domain) ? self::OUTLOOK_INSTANT : self::OUTLOOK_REVIEW;
    }

    /** One line for the form, under the work email. */
    public function outlookText(Company $company, ?string $email): string
    {
        $domain = EmailDomains::ofEmail($email);

        return match ($this->outlook($company, $email)) {
            self::OUTLOOK_INSTANT => "We will email a link to this address. Open it and {$company->name} is linked to your account straight away.",
            self::OUTLOOK_REVIEW => "We will email a link to this address to confirm it, then check that {$domain} belongs to {$company->name}. That usually takes a working day.",
            default => 'This is a personal mailbox, so we will check by hand that you recruit for '.$company->name.'. An email address at the company\'s own domain is confirmed much faster.',
        };
    }

    /**
     * Record the claim and, for a company address, email the confirmation
     * link. A new claim replaces one that was still open or was turned down.
     */
    public function request(EmployerProfile $profile, Company $company, ?string $email = null): EmployerProfile
    {
        if ($profile->company_id === $company->id || $profile->claimApproved()) {
            return $profile;
        }

        $email = Str::lower(trim((string) ($email ?: $profile->user?->email)));

        $profile->forceFill([
            'claimed_company_id' => $company->id,
            'claim_status' => CompanyClaimStatus::Pending->value,
            'claim_email' => $email,
            'claim_email_verified_at' => null,
            'claim_method' => null,
            'claim_decided_at' => null,
        ])->save();
        $profile->setRelation('claimedCompany', $company);

        $this->sendConfirmation($profile);

        return $profile;
    }

    /** True when a link was emailed (a personal mailbox gets none). */
    public function sendConfirmation(EmployerProfile $profile): bool
    {
        if (! $this->awaitsEmail($profile)) {
            return false;
        }

        Notification::route('mail', $profile->claim_email)->notify(new ConfirmCompanyClaim($profile));

        return true;
    }

    /** Open claim on a company address whose link has not been opened yet. */
    public function awaitsEmail(EmployerProfile $profile): bool
    {
        return $profile->hasPendingClaim()
            && $profile->claim_email_verified_at === null
            && filled($profile->claim_email)
            && ! EmailDomains::isPersonal(EmailDomains::ofEmail($profile->claim_email));
    }

    public function confirmationUrl(EmployerProfile $profile): string
    {
        return URL::temporarySignedRoute(
            'employer.claim.confirm',
            now()->addDays(self::linkDays()),
            ['profile' => $profile->id, 'key' => $this->key($profile)],
        );
    }

    /** Ties a link to one claim: an old link never confirms a newer claim or address. */
    public function key(EmployerProfile $profile): string
    {
        return substr(hash('sha256', $profile->id.'|'.$profile->claimed_company_id.'|'.$profile->claim_email), 0, 32);
    }

    /**
     * The employer opened the link in the email. That settles the claim when
     * the address is at the company's own domain; otherwise it now waits for
     * an admin, with the address confirmed.
     */
    public function confirmEmail(EmployerProfile $profile): EmployerProfile
    {
        if (! $profile->hasPendingClaim()) {
            return $profile;
        }

        if ($profile->claim_email_verified_at === null) {
            $profile->forceFill(['claim_email_verified_at' => now()])->save();
        }

        // The same proof covers the sign-in address when it is the one confirmed.
        $user = $profile->user;
        if ($user !== null && $user->email_verified_at === null && Str::lower($user->email) === $profile->claim_email) {
            $user->forceFill(['email_verified_at' => now()])->save();
        }

        if ($this->provesOwnership($profile)) {
            $this->approve($profile, self::METHOD_EMAIL_DOMAIN);
        }

        return $profile;
    }

    /** A confirmed work email at the domain of the company's website on file. */
    public function provesOwnership(EmployerProfile $profile): bool
    {
        $company = $profile->claimedCompany;

        return $company !== null
            && $profile->claim_email_verified_at !== null
            && $this->outlook($company, $profile->claim_email) === self::OUTLOOK_INSTANT;
    }

    /**
     * Link the employer to the company. Jobs they already have live move
     * across, and a page that held nothing but those jobs is folded in so it
     * does not linger as a duplicate.
     */
    public function approve(EmployerProfile $profile, string $method = self::METHOD_ADMIN, ?User $admin = null): EmployerProfile
    {
        $company = $profile->claimedCompany;

        if (! $profile->hasPendingClaim() || $company === null) {
            return $profile;
        }

        DB::transaction(function () use ($profile, $company, $method): void {
            $previous = $profile->company;

            $profile->forceFill([
                'company_id' => $company->id,
                'claim_status' => CompanyClaimStatus::Approved->value,
                'claim_method' => $method,
                'claim_decided_at' => now(),
            ])->save();
            $profile->setRelation('company', $company);

            // Put the proven domain on file, so a colleague's work email is
            // checked against it from now on.
            $proven = EmailDomains::ofEmail($profile->claim_email);
            if (blank($company->website) && filled($profile->website) && $profile->claim_email_verified_at !== null
                && ! EmailDomains::isPersonal($proven)
                && EmailDomains::sameOrganisation($proven, EmailDomains::ofUrl($profile->website))) {
                $company->forceFill(['website' => $profile->website])->save();
            }

            if ($previous === null || $previous->is($company)) {
                return;
            }

            Job::whereIn('job_post_id', $profile->jobPosts()->withTrashed()->pluck('id'))
                ->update(['company_id' => $company->id]);

            $stillUsed = $previous->jobs()->exists()
                || EmployerProfile::where('company_id', $previous->id)->exists();

            if (! $stillUsed) {
                $this->merger->merge($previous, $company);
            }
        });

        // Bring the company page up to date with the employer's own details.
        $this->livePosts($profile)->each(fn ($post) => $this->syndication->sync($post));

        if ($admin !== null) {
            $this->audit->record($admin, 'approve_company_claim', $profile, null, ['company_id' => $company->id, 'company' => $company->name]);
            $profile->user?->notify(new CompanyClaimDecided($profile, $company->name, approved: true));
        }

        return $profile;
    }

    /** Turned down by an admin. The employer keeps posting under their own page. */
    public function reject(EmployerProfile $profile, ?User $admin = null, ?string $note = null): EmployerProfile
    {
        if (! $profile->hasPendingClaim()) {
            return $profile;
        }

        $company = $profile->claimedCompany;

        $profile->forceFill([
            'claim_status' => CompanyClaimStatus::Rejected->value,
            'claim_method' => null,
            'claim_decided_at' => now(),
        ])->save();

        if ($admin !== null) {
            $this->audit->record($admin, 'reject_company_claim', $profile, $note, ['company_id' => $company?->id, 'company' => $company?->name]);
            $profile->user?->notify(new CompanyClaimDecided($profile, $company?->name ?? 'that company', approved: false));
        }

        return $profile;
    }

    /** The employer takes the claim back: "it is a different company". */
    public function cancel(EmployerProfile $profile): EmployerProfile
    {
        if ($profile->claimApproved()) {
            return $profile;
        }

        $profile->forceFill([
            'claimed_company_id' => null,
            'claim_status' => null,
            'claim_email' => null,
            'claim_email_verified_at' => null,
            'claim_method' => null,
            'claim_decided_at' => null,
        ])->save();
        $profile->unsetRelation('claimedCompany');

        return $profile;
    }

    /**
     * What an admin needs to see to decide, as short lines.
     *
     * @return array<int, string>
     */
    public function evidence(EmployerProfile $profile): array
    {
        $company = $profile->claimedCompany;
        $domain = EmailDomains::ofEmail($profile->claim_email);
        $site = $company !== null ? $this->websiteHost($company) : null;

        $lines = [
            'Account: '.($profile->user?->email ?? 'unknown'),
            'Work email given: '.($profile->claim_email ?: 'none')
                .($profile->claim_email_verified_at !== null ? ' (confirmed by link)' : ' (not confirmed)'),
        ];

        $lines[] = match (true) {
            $domain === null => 'No usable email domain.',
            EmailDomains::isPersonal($domain) => "{$domain} is a personal mailbox provider: it does not show where they work.",
            $site === null && EmailDomains::namesCompany($domain, $company?->name) => "{$domain} spells the company's name (no website on file to compare with).",
            $site === null => "The company has no website on file, and {$domain} does not spell its name.",
            EmailDomains::sameOrganisation($domain, $site) => "{$domain} matches the company website ({$site}).",
            default => "{$domain} does not match the company website ({$site}).",
        };

        if (filled($profile->website)) {
            $lines[] = 'Website on their profile: '.$profile->website;
        }

        return $lines;
    }

    /**
     * Is a mailbox at this domain the company's own? The website on file
     * decides when there is one. Without it (most listed companies), the
     * domain has to spell the company's name.
     */
    private function domainMatches(Company $company, string $emailDomain): bool
    {
        $site = $this->websiteHost($company);

        if ($site !== null) {
            return EmailDomains::sameOrganisation($emailDomain, $site);
        }

        return (bool) config('employer.claims.match_domain_to_name', true)
            && EmailDomains::namesCompany($emailDomain, $company->name);
    }

    /** The company's own domain, from the website on file; null for a page on a shared site. */
    private function websiteHost(Company $company): ?string
    {
        $host = EmailDomains::ofUrl($company->website);

        return $host !== null && ! EmailDomains::isSharedHost($host) ? $host : null;
    }

    /** @return Collection<int, JobPost> */
    private function livePosts(EmployerProfile $profile): Collection
    {
        return $profile->jobPosts()->live()->get()->each->setRelation('employerProfile', $profile);
    }
}
