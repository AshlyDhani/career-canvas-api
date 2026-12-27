<?php

namespace App\Domains\Seo\Support;

/**
 * A read-only value object for one of the platform's three fixed hubs. Stream A
 * owns the `hubs` table; SEO only ever needs the presentational + URL facts, so
 * this holds a curated copy that also works before A's table lands.
 */
final class Hub
{
    /**
     * @param  list<string>  $eligibilityDefaults  applicantLocationRequirements fallback
     */
    public function __construct(
        public readonly string $slug,
        public readonly string $name,
        public readonly string $title,
        public readonly string $description,
        public readonly bool $isRemote,
        public readonly array $eligibilityDefaults,
    ) {}

    /**
     * How this hub names the jobs of a field: "Technology jobs in Zimbabwe",
     * "Remote Technology jobs", "Cruise Ship Technology jobs".
     */
    public function jobsOf(string $field, bool $titleCase = false): string
    {
        $jobs = $titleCase ? 'Jobs' : 'jobs';

        return $this->slug === Hubs::ZIMBABWE
            ? "{$field} {$jobs} in {$this->name}"
            : "{$this->name} {$field} {$jobs}";
    }

    /** "Jobs in Harare" for the local hub, "Remote jobs in Nairobi" elsewhere. */
    public function jobsIn(string $place, bool $titleCase = false): string
    {
        $jobs = $titleCase ? 'Jobs' : 'jobs';

        return $this->slug === Hubs::ZIMBABWE ? "Jobs in {$place}" : "{$this->name} {$jobs} in {$place}";
    }
}
