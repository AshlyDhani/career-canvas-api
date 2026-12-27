<?php

namespace App\Domains\Web\Support;

use App\Domains\Jobs\Models\Category;
use App\Domains\Jobs\Models\Location;
use App\Domains\Jobs\Support\CategoryTaxonomy;
use App\Domains\Seo\Support\Hubs;
use App\Domains\Seo\Support\SiteUrl;
use App\Domains\Web\Models\Faq;
use App\Domains\Web\Models\FaqGroup;
use Illuminate\Support\HtmlString;

/**
 * The questions and answers on /faq.
 *
 * They live in the database (FaqGroup, Faq) and are edited in the admin under
 * FAQs. The set the site started with is in FaqDefaults.
 *
 * An answer is plain text, written the way an editor types it:
 *
 *  - a blank line starts a new paragraph;
 *  - a link is [label](/path), [label](https://...) or [label](mailto:...);
 *  - [label](#alerts) points at the job alerts box in the footer;
 *  - [label](category:mining) links a field to its page while it has open
 *    roles (an empty category page is kept out of the index, so then only the
 *    label shows); [label](town:harare) does the same for a town;
 *  - the placeholders in TOKENS are filled in from the live site. A sentence
 *    built around a list that has nothing in it is left out.
 *
 * groups() hands the page the answers with all of that worked out, html()
 * turns one into markup, and schema() into the answers of the FAQPage markup,
 * with full addresses.
 */
final class Faqs
{
    public const PATH = '/faq';

    /** Placeholder => what it becomes, in the admin's words. */
    public const TOKENS = [
        '{site}' => 'the name of the site',
        '{email}' => 'the contact email address, as a link',
        '{towns}' => 'the towns with the most open jobs right now, as links',
        '{top_fields}' => 'the fields with the most open jobs in Zimbabwe right now, as links',
    ];

    /** The placeholders that are lists, and so can be empty. */
    private const LISTS = ['{towns}', '{top_fields}'];

    /** Where "job alerts" links go: the sign-up box in the footer of every page. */
    private const ALERTS = '#footer-alerts-title';

    /** What a link may point at. Anything else is shown as its label only. */
    private const LINK = '#^(/|\#|https?://|mailto:|tel:)#i';

    public function __construct(private readonly SiteData $site) {}

    /**
     * The topics that are switched on, each with its published questions.
     * A topic with no questions to show is left out.
     *
     * @return list<array{id: string, title: string, icon: string, items: list<array{q: string, a: string}>}>
     */
    public function groups(): array
    {
        return FaqGroup::query()
            ->where('is_active', true)
            ->with(['faqs' => fn ($query) => $query->where('is_published', true)])
            ->orderBy('position')
            ->orderBy('id')
            ->get()
            ->filter(fn (FaqGroup $group) => $group->faqs->isNotEmpty())
            ->map(fn (FaqGroup $group) => [
                'id' => $group->slug,
                'title' => $group->title,
                'icon' => $group->icon ?: FaqGroup::DEFAULT_ICON,
                'items' => $group->faqs
                    ->map(fn (Faq $faq) => ['q' => $this->question($faq->question), 'a' => $this->expand($faq->answer)])
                    ->all(),
            ])
            ->values()
            ->all();
    }

    /**
     * Every question, in page order.
     *
     * @return list<array{q: string, a: string}>
     */
    public function all(): array
    {
        return array_merge([], ...array_column($this->groups(), 'items'));
    }

    /**
     * The FAQPage entries: the same answers, as markup with full addresses.
     *
     * @return list<array{q: string, a: string}>
     */
    public function schema(): array
    {
        return array_map(
            fn (array $faq) => ['q' => $faq['q'], 'a' => self::render($faq['a'], absolute: true)],
            $this->all(),
        );
    }

    /** An answer as page markup: one paragraph per block, links as links. */
    public static function html(string $answer): HtmlString
    {
        return new HtmlString(self::render($answer, absolute: false));
    }

    private static function render(string $answer, bool $absolute): string
    {
        $paragraphs = preg_split('/\n\s*\n/', trim($answer)) ?: [];

        return implode('', array_map(function (string $paragraph) use ($absolute) {
            $linked = preg_replace_callback('/\[([^\]]+)\]\(([^)\s]+)\)/', function (array $m) use ($absolute) {
                $href = html_entity_decode($m[2], ENT_QUOTES);
                if (preg_match(self::LINK, $href) !== 1) {
                    return $m[1];
                }
                if ($absolute) {
                    $href = match (true) {
                        str_starts_with($href, '#') => SiteUrl::to(self::PATH).$href,
                        str_starts_with($href, '/') => SiteUrl::to($href),
                        default => $href,
                    };
                }

                return '<a href="'.e($href).'">'.$m[1].'</a>';
            }, e(trim($paragraph)));

            return '<p>'.$linked.'</p>';
        }, $paragraphs));
    }

    /** A question as the page shows it: only the site name is filled in. */
    public function question(string $question): string
    {
        return trim(strtr($question, ['{site}' => (string) config('seo.site.name')]));
    }

    /**
     * An answer as an editor typed it, with the placeholders filled in and the
     * category and town links worked out: what html() and schema() take.
     */
    public function expand(string $answer): string
    {
        $answer = str_replace(["\r\n", "\r"], "\n", $answer);

        $lists = ['{towns}' => $this->towns(), '{top_fields}' => $this->topFields()];
        foreach ($lists as $token => $links) {
            if ($links === [] && str_contains($answer, $token)) {
                $answer = self::withoutSentences($answer, $token);
            }
        }

        // The editor's own links first, so nothing a placeholder brings in is read as one.
        $answer = (string) preg_replace_callback('/\[([^\]]+)\]\((category|town):([^)\s]+)\)/i', function (array $m): string {
            $url = strtolower($m[2]) === 'category' ? $this->categoryPage($m[3]) : $this->townPage($m[3]);

            return $url !== null ? "[{$m[1]}]({$url})" : $m[1];
        }, $answer);
        $answer = str_replace('](#alerts)', ']('.self::ALERTS.')', $answer);

        $email = trim((string) config('site.contact_email'));
        if ($email === '') {
            // "tell us at {email}" reads "tell us" when there is no address to give.
            $answer = (string) preg_replace('/\s+(at|to|on)\s+\{email\}/i', '', $answer);
        }

        return trim(strtr($answer, [
            '{site}' => (string) config('seo.site.name'),
            '{email}' => $email !== '' ? "[{$email}](mailto:{$email})" : '',
            '{towns}' => self::sentenceList($lists['{towns}']),
            '{top_fields}' => self::sentenceList($lists['{top_fields}']),
        ]));
    }

    /**
     * What an editor has to fix in an answer before it can be saved:
     * a placeholder or a field or town that does not exist, or a link that
     * goes nowhere.
     *
     * @return list<string>
     */
    public function problems(string $answer): array
    {
        $problems = [];

        preg_match_all('/\{[^{}\s]*\}/', $answer, $tokens);
        foreach (array_unique($tokens[0]) as $token) {
            if (! isset(self::TOKENS[$token])) {
                $problems[] = "\"{$token}\" is not a placeholder. Use one of: ".implode(', ', array_keys(self::TOKENS)).'.';
            }
        }

        preg_match_all('/\[([^\]]*)\]\(([^)]*)\)/', $answer, $links, PREG_SET_ORDER);
        foreach ($links as [$whole, $label, $target]) {
            $target = trim($target);

            if (trim($label) === '' || $target === '') {
                $problems[] = "The link {$whole} needs both its words and its address.";
            } elseif (preg_match('/^category:(.+)$/i', $target, $m) === 1) {
                if (! $this->site->categories()->contains(fn (Category $category) => $category->slug === $m[1])) {
                    $problems[] = "There is no job category \"{$m[1]}\". Use the last part of the category's page address, for example category:mining.";
                }
            } elseif (preg_match('/^town:(.+)$/i', $target, $m) === 1) {
                if (! Location::query()->where('slug', $m[1])->exists()) {
                    $problems[] = "There is no town \"{$m[1]}\". Use the last part of the town's page address, for example town:harare.";
                }
            } elseif (preg_match('/\s/', $target) === 1) {
                $problems[] = "The address in {$whole} has a space in it.";
            } elseif (preg_match(self::LINK, $target) !== 1) {
                $problems[] = "The address in {$whole} must start with / for a page on this site, or with https:// for another site.";
            }
        }

        return $problems;
    }

    /**
     * The page of a field while it has open roles (an empty category page is
     * kept out of the index, so it gets no link).
     */
    private function categoryPage(string $slug): ?string
    {
        $category = $this->site->categories()->first(fn (Category $category) => $category->slug === $slug);

        return $category !== null && $category->jobs_count > 0 ? $this->site->categoryUrl($category) : null;
    }

    /** The page of a town while it has open roles. */
    private function townPage(string $slug): ?string
    {
        $town = $this->site->locations()->first(fn ($place) => $place->slug === $slug);

        return $town !== null ? $this->site->locationUrl($town) : null;
    }

    /**
     * The busiest towns, each linked to its page.
     *
     * @return list<string>
     */
    private function towns(): array
    {
        return $this->site->locations()
            ->reject(fn ($place) => preg_match('/zimbabwe|national|remote|multiple|various|nationwide/i', $place->name))
            ->take(6)
            ->map(fn ($place) => '['.self::label($place->name).']('.$this->site->locationUrl($place).')')
            ->values()
            ->all();
    }

    /**
     * The fields with the most live vacancies in the Zimbabwe hub (the
     * question is about work in the country), each linked to its page.
     *
     * @return list<string>
     */
    private function topFields(): array
    {
        $local = $this->site->hubs()->firstWhere('slug', Hubs::ZIMBABWE);
        $live = $local !== null ? ($this->site->hubCounts('category_id')[(int) $local->id] ?? []) : [];

        return $this->site->categories()
            ->filter(fn (Category $category) => ($live[(int) $category->id] ?? 0) > 0 && $category->slug !== CategoryTaxonomy::FALLBACK)
            ->sortByDesc(fn (Category $category) => $live[(int) $category->id])
            ->take(5)
            ->map(fn (Category $category) => '['.self::label($category->name).'](/'.Hubs::ZIMBABWE.'/category/'.$category->slug.')')
            ->values()
            ->all();
    }

    /** The answer without the sentences that are built around $token. */
    private static function withoutSentences(string $answer, string $token): string
    {
        $paragraphs = preg_split('/\n\s*\n/', $answer) ?: [];

        return implode("\n\n", array_filter(array_map(function (string $paragraph) use ($token): string {
            if (! str_contains($paragraph, $token)) {
                return $paragraph;
            }

            $sentences = preg_split('/(?<=[.!?])\s+/', trim($paragraph)) ?: [];

            return implode(' ', array_filter($sentences, fn (string $sentence) => ! str_contains($sentence, $token)));
        }, $paragraphs), fn (string $paragraph) => trim($paragraph) !== ''));
    }

    /** A name from the database, safe inside the [label](url) notation. */
    private static function label(string $name): string
    {
        return trim(str_replace(['[', ']'], '', $name));
    }

    /** @param  list<string>  $items */
    private static function sentenceList(array $items): string
    {
        $last = array_pop($items);

        return $items === [] ? (string) $last : implode(', ', $items).' and '.$last;
    }
}
