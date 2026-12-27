<?php

namespace App\Domains\Social\Services;

use App\Domains\Jobs\Enums\HubSlug;
use App\Domains\Jobs\Models\Job;
use App\Domains\Seo\Support\SiteUrl;
use Illuminate\Support\Str;

/**
 * Writes the text that goes with a job flyer. Several patterns are rotated so
 * two posts in a row never read the same: every one carries the title, the
 * employer, the place, the salary when it is known, the deadline, the link
 * (tagged so analytics can tell where the visit came from), a credit for the
 * source of an aggregated listing, and a few hashtags.
 */
class CaptionWriter
{
    /** How many differently worded patterns there are. */
    public const PATTERNS = 5;

    public function write(Job $job, string $platform, int $variant = 0): string
    {
        $job->loadMissing(['company', 'category', 'location', 'hub']);

        $title = trim((string) $job->title);
        $company = trim((string) $job->company?->name);
        $place = $this->place($job);
        $salary = trim((string) ($job->salary_display ?: ''));
        $deadline = $job->deadline_at?->format('j F Y');
        $link = $this->link($job, $platform);

        $at = $company !== '' ? " at {$company}" : '';
        $in = $place !== '' ? " in {$place}" : '';
        $facts = array_values(array_filter([
            $place !== '' ? "Location: {$place}" : null,
            $salary !== '' ? "Salary: {$salary}" : null,
            $deadline ? "Apply by: {$deadline}" : null,
        ]));

        $body = match ((($variant % self::PATTERNS) + self::PATTERNS) % self::PATTERNS) {
            0 => [
                "Now hiring: {$title}{$at}.",
                implode("\n", $facts),
                "Full details and how to apply: {$link}",
            ],
            1 => [
                ($company !== '' ? "{$company} is" : 'An employer is')." looking for a {$title}{$in}.",
                implode(' | ', array_filter([$salary !== '' ? $salary : null, $deadline ? "Closes {$deadline}" : null])),
                "See the vacancy and apply here: {$link}",
            ],
            2 => [
                "New vacancy: {$title}",
                implode("\n", array_filter([$company !== '' ? "Employer: {$company}" : null, ...$facts])),
                "Apply: {$link}",
            ],
            3 => [
                "Know someone who fits? {$title}{$at}{$in}.",
                implode(' ', array_filter([$salary !== '' ? "Pay: {$salary}." : null, $deadline ? "Applications close on {$deadline}." : null])),
                "Read more and apply: {$link}",
            ],
            default => [
                "{$title}{$in}".($company !== '' ? ", with {$company}" : '').'.',
                implode("\n", array_filter([$salary !== '' ? "Salary: {$salary}" : null, $deadline ? "Deadline: {$deadline}" : null])),
                "How to apply: {$link}",
            ],
        };

        $parts = array_filter(array_map('trim', $body), fn (string $part) => $part !== '');

        if ($credit = $this->credit($job)) {
            $parts[] = $credit;
        }
        $parts[] = implode(' ', $this->hashtags($job));

        // Listings come from many places; keep the long dash out of what we publish.
        return str_replace("\u{2014}", '-', implode("\n\n", $parts));
    }

    /** The job page, tagged for analytics. */
    public function link(Job $job, string $platform): string
    {
        return SiteUrl::job($job->slug).'?'.http_build_query([
            'utm_source' => $platform,
            'utm_medium' => 'social',
            'utm_campaign' => (string) config('social.utm_campaign', 'job-flyers'),
        ]);
    }

    /** "Listed via X" for a listing we collected; nothing for a post an employer made on the site. */
    public function credit(Job $job): ?string
    {
        $source = trim((string) $job->source_name);

        if ($job->job_post_id !== null || $source === '' || strcasecmp($source, 'Direct') === 0) {
            return null;
        }

        return "Listed via {$source}";
    }

    /**
     * Three to five tags: the hub, the category, the town, then general ones.
     *
     * @return list<string>
     */
    public function hashtags(Job $job): array
    {
        $tags = match ($job->hub?->slug) {
            HubSlug::Remote->value => ['#RemoteJobs'],
            HubSlug::CruiseShip->value => ['#CruiseShipJobs'],
            default => ['#ZimbabweJobs'],
        };

        if ($category = $this->tag((string) $job->category?->name)) {
            $tags[] = $category;
        }

        $town = (string) $job->location?->name;
        if ($town !== '' && ! preg_match('/zimbabwe|national|remote|multiple|various|nationwide/i', $town) && ($tag = $this->tag($town))) {
            $tags[] = $tag;
        }

        foreach (['#Hiring', '#Vacancy', '#Careers'] as $general) {
            if (count($tags) >= 5) {
                break;
            }
            $tags[] = $general;
        }

        return array_values(array_unique(array_slice($tags, 0, 5)));
    }

    /** "Accounting & Finance" becomes "#AccountingFinance". */
    private function tag(string $name): ?string
    {
        $words = preg_split('/[^\p{L}\p{N}]+/u', $name, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $words = array_filter($words, fn (string $word) => ! in_array(Str::lower($word), ['and', 'the', 'of'], true));
        $tag = implode('', array_map(fn (string $word) => Str::ucfirst($word), $words));

        return $tag !== '' ? '#'.$tag : null;
    }

    private function place(Job $job): string
    {
        $label = trim((string) $job->location_label);
        if ($label !== '') {
            return $label;
        }

        return match ($job->hub?->slug) {
            HubSlug::Remote->value => 'Remote',
            HubSlug::CruiseShip->value => 'Cruise ship',
            default => (string) ($job->location?->name ?? ''),
        };
    }
}
