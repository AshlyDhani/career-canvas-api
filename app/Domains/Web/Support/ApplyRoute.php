<?php

namespace App\Domains\Web\Support;

use App\Domains\Jobs\Models\Job;
use App\Domains\Jobs\Support\ApplicationInstructions;

/**
 * What the Apply control does for a listing: the employer's own instructions,
 * a genuine off-site application link, an in-platform application, or nothing
 * (closed, or no route was published with the listing).
 *
 * It also carries the description the page prints. A description usually ends
 * with the employer's "How to apply" section: when the apply box shows those
 * instructions, the section is taken out of the description so that it is on
 * the page once, in the box, with the formatting it came with.
 */
final class ApplyRoute
{
    private const EMAIL_TOKEN = '/[\w.+-]+@(?:[\w-]+\.)+[a-z]{2,}/i';

    /**
     * @param  'internal'|'instructions'|'external'|'none'  $method
     * @param  list<string>  $emails
     * @param  list<string>  $links
     * @param  string  $html  the instructions as markup, for the apply box
     * @param  string  $description  the description as markup, without what the apply box shows
     * @param  string|null  $advertUrl  the advert the listing came from, offered when the instructions give no address or link to act on
     */
    private function __construct(
        public readonly string $method,
        public readonly ?string $reason = null,
        public readonly ?string $url = null,
        public readonly string $text = '',
        public readonly array $emails = [],
        public readonly array $links = [],
        public readonly string $html = '',
        public readonly string $description = '',
        public readonly ?string $advertUrl = null,
    ) {}

    public static function for(Job $job): self
    {
        $whole = (string) JobBody::render($job->description);

        if ($job->isClosed()) {
            return new self('none', 'expired', description: $whole);
        }

        if ($job->job_post_id !== null) {
            return new self('internal', description: $whole);
        }

        [$body, $section] = ApplySection::split($whole);

        $instructions = trim((string) $job->application_instructions);
        if ($instructions !== '') {
            return self::fromInstructions($instructions, $job, $body, $section);
        }

        // A "How to apply" heading over nothing a reader can act on ("Click to
        // Apply", whose link is gone) only repeats the apply box under it.
        $description = ApplicationInstructions::isActionable(ApplySection::text($section)) ? $whole : $body;
        $url = trim((string) $job->apply_url);

        return preg_match('#^https?://#i', $url) === 1
            ? new self('external', url: $url, description: $description)
            : new self('none', 'missing', description: $whole);
    }

    /** What the link to the advert is called: the employer's own page, or the listing it was found on. */
    public function advertLabel(?string $sourceUrl): string
    {
        return self::host($this->advertUrl) === self::host($sourceUrl) ? 'View the original advert' : 'Open the application page';
    }

    public function label(): string
    {
        return match (true) {
            $this->method === 'none' && $this->reason === 'expired' => 'Applications closed',
            $this->method === 'internal', $this->method === 'external' => 'Apply Now',
            default => 'How to apply',
        };
    }

    public function explainer(?string $company): string
    {
        $employer = $company ?: 'The employer';

        return match (true) {
            $this->method === 'internal' => 'Apply in a minute: your application goes straight to '.($company ?: 'the employer').'.',
            $this->method === 'instructions' => "{$employer} takes applications directly. Follow the steps below.",
            $this->method === 'external' => 'Select Apply to open the page where this vacancy was published, in a new tab, and follow the application steps shown there.',
            $this->reason === 'expired' => 'This listing has closed and is no longer accepting applications.',
            default => "This listing came without an application route. Check the description above for the employer's contact details.",
        };
    }

    /**
     * Split the instructions into prose with every URL removed, plus the email
     * addresses and non-source links lifted out as actions.
     *
     * The box shows the description's own apply section when the instructions
     * were lifted from it (the usual case), and the instructions themselves
     * when an admin has typed others. Either way the section leaves the
     * description.
     */
    private static function fromInstructions(string $instructions, Job $job, string $body, ?string $section): self
    {
        $sourceUrl = $job->source_url;
        preg_match_all(self::EMAIL_TOKEN, $instructions, $emailMatches);
        preg_match_all(JobBody::URL_TOKEN, $instructions, $urlMatches);

        $source = self::host($sourceUrl);
        $links = [];
        foreach ($urlMatches[0] as $raw) {
            $url = rtrim($raw, '.,;:');
            $url = preg_match('#^https?://#i', $url) === 1 ? $url : 'https://'.$url;
            if ($source === null || self::host($url) !== $source) {
                $links[] = $url;
            }
        }

        $text = JobBody::stripUrls($instructions);
        $text = preg_replace('/\n{3,}/', "\n\n", $text) ?? $text;
        $text = trim(implode("\n", array_map('trim', explode("\n", $text))));

        $emails = array_values(array_unique(array_map('trim', $emailMatches[0])));
        $links = array_values(array_unique($links));

        $lifted = $section !== null && self::squash(ApplicationInstructions::extract($job->description)) === self::squash($instructions);
        $html = $lifted ? $section : ApplySection::fromText($text);

        // Nothing to write to or open, or an address the source hides from
        // robots: the advert itself is where the reader finds it.
        $hidden = ApplySection::hidesEmail($html);
        $advert = trim((string) ($job->apply_url ?: $sourceUrl));
        $reachable = $emails !== [] || $links !== [] || preg_match('/\+?\d[\d\s().-]{7,}\d/', $text) === 1;
        $advert = ($hidden || ! $reachable) && preg_match('#^https?://#i', $advert) === 1 ? $advert : null;

        if ($hidden) {
            $html = ApplySection::nameHiddenEmail($html, $advert !== null ? 'the email address on the original advert' : 'the email address on the advert');
        }

        return new self(
            'instructions',
            text: $text,
            emails: $emails,
            links: $links,
            html: $html,
            description: $body,
            advertUrl: $advert,
        );
    }

    private static function squash(?string $text): string
    {
        return trim(preg_replace('/\s+/u', ' ', (string) $text) ?? '');
    }

    private static function host(?string $url): ?string
    {
        if (blank($url)) {
            return null;
        }

        $host = parse_url(preg_match('#^https?://#i', $url) === 1 ? $url : 'https://'.$url, PHP_URL_HOST);

        return is_string($host) ? strtolower(preg_replace('/^www\./i', '', $host)) : null;
    }
}
