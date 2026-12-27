<?php

namespace App\Domains\Employer\Services;

use App\Domains\Employer\Enums\JobPostStatus;
use App\Domains\Employer\Models\JobPost;
use App\Domains\Jobs\Enums\EmploymentType;
use App\Domains\Jobs\Enums\ExperienceLevel;
use App\Domains\Jobs\Enums\HubSlug;
use App\Domains\Jobs\Enums\JobStatus;
use App\Domains\Jobs\Enums\WorkMode;
use App\Domains\Jobs\Models\Company;
use App\Domains\Jobs\Models\Hub;
use App\Domains\Jobs\Models\Job;
use App\Domains\Jobs\Models\Location;
use App\Domains\Jobs\Services\CategoryAssigner;
use Illuminate\Support\Str;

/**
 * Mirrors a live employer post into the public `job_listings` feed.
 *
 * Streams A (aggregated listings) and C (direct employer posts) were built as
 * separate tables, which left direct posts invisible on the public site and
 * made in-platform applications unreachable from a job page. This service is
 * the single seam between them: it keeps exactly one listing per post, tagged
 * `job_post_id`, so the job resource can route Apply Now to the real
 * application form (POST /api/job-posts/{id}/apply) instead of an outside link.
 *
 * The listing is a projection - the post stays the source of truth. Anything a
 * candidate submits still lands against the post, never the listing.
 */
class JobPostSyndicationService
{
    public function __construct(private readonly CategoryAssigner $categories) {}

    /**
     * Publish, expire or withdraw, according to where the post stands: live and
     * open, run its course, or taken down.
     */
    public function sync(JobPost $post): ?Job
    {
        if ($post->isPubliclyVisible()) {
            return $this->publish($post);
        }

        return $this->hasRunItsCourse($post) ? $this->expire($post) : $this->withdraw($post);
    }

    /**
     * A post whose closing date simply passed (or that was marked expired) as
     * opposed to one the employer closed, an admin rejected or that was deleted.
     */
    private function hasRunItsCourse(JobPost $post): bool
    {
        if ($post->trashed()) {
            return false;
        }

        return $post->status === JobPostStatus::Expired
            || ($post->status === JobPostStatus::Live && $post->isExpired());
    }

    /**
     * Mark the listing expired but leave it on the site: like aggregated
     * listings, it stays viewable as a closed job for Job::CLOSED_RETENTION_DAYS
     * and is then deleted by `jobs:purge-expired`.
     */
    public function expire(JobPost $post): ?Job
    {
        $job = Job::where('job_post_id', $post->id)->first();

        if ($job === null) {
            return null;
        }

        $job->status = JobStatus::Expired;
        $job->deadline_at = $post->expires_at ?? $job->deadline_at ?? now();
        $job->save();

        return $job;
    }

    /** Create or refresh the public listing for a live post. */
    public function publish(JobPost $post): Job
    {
        $post->loadMissing('employerProfile');

        $job = Job::firstOrNew(['job_post_id' => $post->id]);

        $job->fill([
            'job_post_id' => $post->id,
            'slug' => $job->exists ? $job->slug : $this->slugFor($post),
            'hub_id' => $this->resolveHub($post->hub)->id,
            'company_id' => $this->resolveCompany($post)?->id,
            // The employer's pick when it is one of the fixed categories;
            // otherwise the post is read and filed like any other listing.
            // A category an admin set by hand on the listing is kept.
            'category_id' => $job->exists && $job->category_locked && $job->category_id !== null
                ? $job->category_id
                : $this->categories->forEmployerPost($post->title, $post->category, $post->description, $post->hub)->id,
            'source_category' => $post->category,
            'location_id' => $this->resolveLocation($post->location)?->id,
            'title' => $post->title,
            'description' => $post->description,
            'location_label' => $this->locationLabel($post),
            'is_remote' => $post->mode === 'remote',
            'employment_type' => $this->mapEmploymentType($post->employment_type),
            'experience_level' => $this->mapLevel($post->level),
            'work_mode' => $this->mapMode($post->mode),
            'salary_display' => $this->salaryDisplay($post),
            'salary_min' => $post->salary_min,
            'salary_max' => $post->salary_max,
            'salary_currency' => $post->salary_currency,
            'salary_period' => $post->salary_period,
            'salary_is_competitive' => $post->salary_min === null && $post->salary_max === null,
            // Direct posts are first-party, so there is no source to attribute.
            // The employer's optional apply_url is carried only as a fallback
            // for the rare post that really does want an outside form.
            'source_name' => null,
            'source_url' => null,
            'apply_url' => $post->apply_url,
            'flyer_url' => $post->flyer_url,
            'status' => JobStatus::Published->value,
            // Cast, don't pass through: on the insert that fires this observer
            // the post's own DB default has not been read back yet, so the
            // attribute is still null and the listing column is NOT NULL.
            'is_featured' => (bool) $post->is_featured,
            'published_at' => $post->published_at ?? now(),
            'deadline_at' => $post->expires_at,
        ]);

        // job_post_id is set, so resolveApplyMethod() lands on Internal. The
        // description is the employer's own rather than a scraped page, so
        // there is no "How to Apply" block to lift out of it.
        $job->syncApplyRouting(extractFromDescription: false);
        $job->save();

        $job->refreshSearchDocument();

        return $job;
    }

    /**
     * Take the listing down when a post is closed, rejected, unpublished or
     * deleted. The row is kept (so existing links and analytics survive),
     * but it moves out of the published scope.
     */
    public function withdraw(JobPost $post): ?Job
    {
        $job = Job::where('job_post_id', $post->id)->first();

        if ($job === null) {
            return null;
        }

        $job->status = JobStatus::Closed;
        $job->save();

        return $job;
    }

    /**
     * Sever the link before a post is hard-deleted. The FK is `nullOnDelete`,
     * so without this the listing would keep `apply_method = internal` while
     * pointing at nothing - an Apply button with no form behind it.
     */
    public function detach(JobPost $post): ?Job
    {
        $job = Job::where('job_post_id', $post->id)->first();

        if ($job === null) {
            return null;
        }

        $job->job_post_id = null;
        $job->status = JobStatus::Closed;
        $job->syncApplyRouting(extractFromDescription: false);
        $job->save();

        return $job;
    }

    /**
     * Close syndicated listings whose post has lapsed. Stream A2's ListingExpiry
     * deliberately skips employer posts, so their expiry lives here.
     *
     * @return int listings closed
     */
    public function expireLapsed(): int
    {
        return Job::query()
            ->whereNotNull('job_post_id')
            ->where('status', JobStatus::Published->value)
            ->whereNotNull('deadline_at')
            ->where('deadline_at', '<', now())
            ->update(['status' => JobStatus::Expired->value]);
    }

    /**
     * The post's own slug, which is already unique across posts. An aggregated
     * listing can never hold it (those all carry an `-agg-<fingerprint>`
     * suffix), but guard anyway rather than collide on a unique index.
     */
    private function slugFor(JobPost $post): string
    {
        $slug = $post->slug;

        if (Job::where('slug', $slug)->exists()) {
            $slug = $slug.'-emp'.$post->id;
        }

        return $slug;
    }

    /** "Harare" for home-market jobs, "Dubai, United Arab Emirates" for the rest. */
    private function locationLabel(JobPost $post): ?string
    {
        $city = trim((string) $post->location);
        $country = trim((string) $post->country);

        if ($country === '' || strcasecmp($country, 'Zimbabwe') === 0) {
            return $city !== '' ? $city : null;
        }

        return $city !== '' ? $city.', '.$country : $country;
    }

    private function resolveHub(?string $hubSlug): Hub
    {
        $slug = in_array($hubSlug, HubSlug::values(), true) ? $hubSlug : HubSlug::Zimbabwe->value;

        return Hub::firstOrCreate(['slug' => $slug], ['name' => Str::headline($slug)]);
    }

    /**
     * The employer's company profile, projected into Stream A's `companies`
     * table.
     *
     * It goes to the company the employer is linked to: a listed company they
     * proved is theirs (CompanyClaims), or failing that a row of their own,
     * made here the first time one of their jobs goes live. A company that is
     * already listed is never taken over because the names happen to match;
     * that used to be all it took to post on its page and swap its logo.
     */
    private function resolveCompany(JobPost $post): ?Company
    {
        $profile = $post->employerProfile;

        if ($profile === null || trim((string) $profile->company_name) === '') {
            return null;
        }

        $company = $profile->company
            ?? new Company(['slug' => Company::uniqueSlug($profile->company_name)]);

        $company->fill([
            'name' => $profile->company_name,
            'logo' => $company->logo ?: Str::upper(Str::substr($profile->company_name, 0, 2)),
            'industry' => $profile->industry ?: $company->industry,
            'website' => $profile->website ?: $company->website,
            'location' => $profile->location ?: $company->location,
            'logo_url' => $profile->logo_url ?: $company->logo_url,
        ]);

        $company->save();

        if ($profile->company_id !== $company->id) {
            $profile->forceFill(['company_id' => $company->id])->saveQuietly();
            $profile->setRelation('company', $company);
        }

        return $company;
    }

    private function resolveLocation(?string $label): ?Location
    {
        $city = trim(explode(',', (string) $label)[0]);

        if ($city === '' || strcasecmp($city, 'Remote') === 0 || in_array(strtolower($city), ['cruise ship', 'at sea'], true)) {
            return null;
        }

        return Location::firstOrCreate(
            ['slug' => Str::slug($city)],
            ['name' => $city, 'country' => 'Zimbabwe'],
        );
    }

    /** job_posts store snake_case codes; job_listings store display labels. */
    private function mapEmploymentType(?string $type): ?string
    {
        return match ($type) {
            'full_time' => EmploymentType::FullTime->value,
            'part_time' => EmploymentType::PartTime->value,
            'internship' => EmploymentType::Internship->value,
            // The public filter has no Temporary option; Contract is closest.
            'contract', 'temporary' => EmploymentType::Contract->value,
            default => null,
        };
    }

    private function mapLevel(?string $level): ?string
    {
        return match ($level) {
            'entry' => ExperienceLevel::Entry->value,
            'mid' => ExperienceLevel::Mid->value,
            'senior' => ExperienceLevel::Senior->value,
            'lead', 'executive' => ExperienceLevel::LeadStaff->value,
            default => null,
        };
    }

    private function mapMode(?string $mode): ?string
    {
        return match ($mode) {
            'remote' => WorkMode::Remote->value,
            'hybrid' => WorkMode::Hybrid->value,
            'onsite' => WorkMode::OnSite->value,
            default => null,
        };
    }

    /**
     * Pre-formatted salary string for the listing card. A post's salary is in
     * whole currency units, exactly as the employer typed it ("800" is USD 800):
     * that is what the portal sends, what the embed widget prints and what the
     * listing's structured data needs.
     */
    private function salaryDisplay(JobPost $post): ?string
    {
        if ($post->salary_min === null && $post->salary_max === null) {
            return null;
        }

        $currency = $post->salary_currency ?: 'USD';
        $period = $post->salary_period ? ' / '.$post->salary_period : '';

        $format = fn (int $amount): string => number_format($amount);

        $amount = match (true) {
            $post->salary_min !== null && $post->salary_max !== null => $format($post->salary_min).' - '.$format($post->salary_max),
            $post->salary_min !== null => 'From '.$format($post->salary_min),
            default => 'Up to '.$format($post->salary_max),
        };

        return $currency.' '.$amount.$period;
    }
}
