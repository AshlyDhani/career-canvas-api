<?php

namespace App\Domains\Social\Flyers;

use App\Domains\Jobs\Enums\HubSlug;
use App\Domains\Jobs\Models\Job;
use App\Domains\Seo\Support\SiteUrl;
use BackedEnum;
use Carbon\CarbonInterface;
use GdImage;

/**
 * Everything a flyer shows about one job, already cleaned up for print: plain
 * text only, nothing a font cannot draw, and nothing empty or meaningless
 * (a salary of "." or a deadline in the past is left out).
 */
final readonly class FlyerContent
{
    public function __construct(
        public string $title,
        public ?string $company,
        public ?string $category,
        public ?string $industry,
        public ?string $location,
        public ?string $locationShort,
        public ?string $type,
        public ?CarbonInterface $deadline,
        public ?string $salary,
        public ?string $source,
        public string $jobUrl,
        public string $siteLabel,
        public string $hub,
        public bool $featured,
        public string $initials,
        public string $logoBackground,
        public string $logoForeground,
        public ?string $logoUrl,
        public ?GdImage $logo = null,
    ) {}

    public static function fromJob(Job $job, ?GdImage $logo = null): self
    {
        $job->loadMissing(['hub', 'company', 'category', 'location']);

        $hub = (string) $job->hub?->slug;
        $company = $job->company;
        $name = self::clean($company?->name);

        $location = self::place(self::clean($job->location_label ?: $job->location?->name));

        if ($location === '') {
            $location = match ($hub) {
                HubSlug::Remote->value => 'Remote',
                HubSlug::CruiseShip->value => 'Cruise ship',
                default => '',
            };
        }

        $type = $job->employment_type;
        $type = self::clean($type instanceof BackedEnum ? (string) $type->value : (string) $type);

        // Shown exactly as the site shows it (closing dates are stored as the end of that day).
        $deadline = $job->deadline_at;

        $category = self::clean($job->category?->name);
        $logoUrl = trim((string) $company?->logo_url);

        return new self(
            title: self::limit(self::clean($job->title) ?: 'New vacancy', 140),
            company: $name === '' ? null : self::limit($name, 60),
            category: $category === '' || str_starts_with(strtolower($category), 'general') ? null : $category,
            industry: self::clean($company?->industry) ?: null,
            location: $location === '' ? null : self::limit($location, 48),
            locationShort: $location === '' ? null : self::limit(trim(explode(',', $location)[0]), 28),
            type: $type === '' ? null : $type,
            deadline: $deadline !== null && $deadline->isFuture() ? $deadline : null,
            salary: self::salary($job),
            source: self::source($job),
            jobUrl: SiteUrl::job((string) $job->slug),
            siteLabel: self::siteLabel(),
            hub: $hub,
            featured: (bool) $job->is_featured,
            initials: self::initials($name, (string) $company?->logo),
            logoBackground: self::hex((string) $company?->logo_bg, '#0a1930'),
            logoForeground: self::hex((string) $company?->logo_fg, '#ffffff'),
            logoUrl: preg_match('#^https://#i', $logoUrl) === 1 ? $logoUrl : null,
            logo: $logo,
        );
    }

    /**
     * Changes whenever anything the flyer shows changes, so an edited job (or
     * a renamed company, or a new logo) gets a fresh file.
     */
    public function fingerprint(): string
    {
        return substr(sha1((string) json_encode([
            $this->title, $this->company, $this->category, $this->industry, $this->location, $this->type,
            $this->deadline?->toDateString(), $this->salary, $this->source, $this->jobUrl, $this->siteLabel,
            $this->hub, $this->featured, $this->initials, $this->logoBackground, $this->logoForeground,
            $this->logoUrl, $this->logo !== null,
        ])), 0, 12);
    }

    public function closes(bool $short = false): ?string
    {
        return $this->deadline?->format($short ? 'j M Y' : 'j F Y');
    }

    /** "Listed via VacancyMail", or null for a job posted here directly. */
    public function credit(): ?string
    {
        return $this->source === null ? null : 'Listed via '.$this->source;
    }

    /** Plain single-line text: no markup, no emoji, no em dash, tidy spaces. */
    public static function clean(?string $text): string
    {
        $text = html_entity_decode(strip_tags((string) $text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = str_replace(["\u{2014}", "\u{2015}", "\u{00A0}"], ['-', '-', ' '], $text);
        // Pictographs, emoji, variation selectors and zero-width characters: the fonts have no glyphs for them.
        $text = preg_replace('/[\x{1F000}-\x{1FAFF}\x{2190}-\x{21FF}\x{2300}-\x{27BF}\x{2B00}-\x{2BFF}\x{FE00}-\x{FE0F}\x{200B}-\x{200F}\x{2060}\x{FEFF}\x{E0020}-\x{E007F}]/u', '', $text) ?? $text;
        $text = preg_replace('/\p{C}+/u', ' ', $text) ?? $text;

        return trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
    }

    /** "HARARE" becomes "Harare", and "Harare, Harare" just "Harare". */
    private static function place(string $location): string
    {
        $parts = [];

        foreach (explode(',', $location) as $part) {
            $part = trim($part);

            if ($part === '') {
                continue;
            }

            if (mb_strlen($part) > 3 && mb_strtoupper($part) === $part) {
                $part = mb_convert_case($part, MB_CASE_TITLE, 'UTF-8');
            }

            $parts[mb_strtolower($part)] ??= $part;
        }

        return implode(', ', $parts);
    }

    private static function limit(string $text, int $length): string
    {
        if (mb_strlen($text) <= $length) {
            return $text;
        }

        $cut = mb_substr($text, 0, $length);
        $space = mb_strrpos($cut, ' ');

        return rtrim($space !== false && $space > $length * 0.6 ? mb_substr($cut, 0, $space) : $cut, ' ,;:-/(&+|.')."\u{2026}";
    }

    private static function salary(Job $job): ?string
    {
        if ($job->salary_is_competitive) {
            return null;
        }

        $salary = self::clean($job->salary_display);

        // Needs a figure and a currency or unit to mean anything on its own.
        if ($salary === '' || mb_strlen($salary) > 34 || preg_match('/\d/', $salary) !== 1 || preg_match('/[\p{L}\p{Sc}]/u', $salary) !== 1) {
            return null;
        }

        return $salary;
    }

    private static function source(Job $job): ?string
    {
        $source = self::clean($job->source_name);

        if ($source === '' || $job->job_post_id !== null) {
            return null;
        }

        if (in_array(strtolower($source), ['direct', strtolower((string) config('seo.site.name'))], true)) {
            return null;
        }

        return self::limit($source, 44);
    }

    private static function siteLabel(): string
    {
        $parts = parse_url(SiteUrl::base());
        $host = preg_replace('/^www\./i', '', (string) ($parts['host'] ?? '')) ?? '';

        if ($host === '') {
            return 'zimbabwejobs.co.zw';
        }

        return isset($parts['port']) ? $host.':'.$parts['port'] : $host;
    }

    /** Same rule as the site's logo tile: the stored initials, else the first letters of the name. */
    private static function initials(string $name, string $stored): string
    {
        $stored = self::clean($stored);

        if ($stored !== '') {
            return mb_strtoupper(mb_substr($stored, 0, 3));
        }

        if ($name === '') {
            return '';
        }

        $words = preg_split('/\s+/u', $name) ?: [$name];

        return mb_strtoupper(count($words) > 1 ? mb_substr($words[0], 0, 1).mb_substr($words[1], 0, 1) : mb_substr($name, 0, 2));
    }

    private static function hex(string $value, string $default): string
    {
        return preg_match('/^#(?:[0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', trim($value)) === 1 ? trim($value) : $default;
    }
}
