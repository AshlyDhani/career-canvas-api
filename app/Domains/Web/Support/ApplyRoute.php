<?php

namespace App\Domains\Web\Support;

use App\Domains\Jobs\Models\Job;

/**
 * What the Apply control does for a listing: the employer's own instructions,
 * a genuine off-site application link, an in-platform application, or nothing
 * (closed, or no route was published with the listing).
 */
final class ApplyRoute
{
    private const EMAIL_TOKEN = '/[\w.+-]+@(?:[\w-]+\.)+[a-z]{2,}/i';

    /**
     * @param  'internal'|'instructions'|'external'|'none'  $method
     * @param  list<string>  $emails
     * @param  list<string>  $links
     */
    private function __construct(
        public readonly string $method,
        public readonly ?string $reason = null,
        public readonly ?string $url = null,
        public readonly string $text = '',
        public readonly array $emails = [],
        public readonly array $links = [],
    ) {}

    public static function for(Job $job): self
    {
        if ($job->isClosed()) {
            return new self('none', 'expired');
        }

        if ($job->job_post_id !== null) {
            return new self('internal');
        }

        $instructions = trim((string) $job->application_instructions);
        if ($instructions !== '') {
            return self::fromInstructions($instructions, $job->source_url);
        }

        $url = trim((string) $job->apply_url);

        return preg_match('#^https?://#i', $url) === 1
            ? new self('external', url: $url)
            : new self('none', 'missing');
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
     */
    private static function fromInstructions(string $instructions, ?string $sourceUrl): self
    {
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

        return new self(
            'instructions',
            text: $text,
            emails: array_values(array_unique(array_map('trim', $emailMatches[0]))),
            links: array_values(array_unique($links)),
        );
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
