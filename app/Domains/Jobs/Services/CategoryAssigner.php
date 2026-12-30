<?php

namespace App\Domains\Jobs\Services;

use App\Domains\Jobs\Models\Category;
use App\Domains\Jobs\Models\Job;
use App\Domains\Jobs\Support\CategoryClassifier;
use App\Domains\Jobs\Support\CategoryTaxonomy;

/**
 * Keeps the `categories` table equal to CategoryTaxonomy and every listing
 * filed under one of its rows. The only code allowed to write a category.
 */
class CategoryAssigner
{
    /** @var array<string, Category> */
    private array $cache = [];

    /**
     * Create or refresh the fixed category rows (name, blurb, display order).
     *
     * @return array<string, int> slug => id
     */
    public function syncTaxonomy(): array
    {
        $ids = [];

        foreach (CategoryTaxonomy::all() as $position => $row) {
            $category = Category::updateOrCreate(
                ['slug' => $row['slug']],
                ['name' => $row['name'], 'blurb' => $row['blurb'], 'position' => $position + 1],
            );
            $this->cache[$row['slug']] = $category;
            $ids[$row['slug']] = $category->id;
        }

        return $ids;
    }

    /** The row for a taxonomy slug, created on first use. */
    public function category(string $slug): Category
    {
        if (isset($this->cache[$slug])) {
            return $this->cache[$slug];
        }

        $row = CategoryTaxonomy::find($slug) ?? CategoryTaxonomy::find(CategoryTaxonomy::FALLBACK);
        $position = array_search($row['slug'], CategoryTaxonomy::slugs(), true) + 1;

        return $this->cache[$slug] = Category::firstOrCreate(
            ['slug' => $row['slug']],
            ['name' => $row['name'], 'blurb' => $row['blurb'], 'position' => $position],
        );
    }

    /** Read a job and return the fixed category it belongs to. */
    public function classify(string $title, ?string $sourceCategory, ?string $description, ?string $hubSlug): Category
    {
        return $this->category(CategoryClassifier::classify($title, $sourceCategory, $description, $hubSlug));
    }

    /**
     * The category for an employer post: the one the employer picked when it is
     * a taxonomy category, otherwise whatever the post reads as.
     */
    public function forEmployerPost(string $title, ?string $picked, ?string $description, ?string $hubSlug): Category
    {
        $slug = CategoryTaxonomy::resolve($picked);

        return $slug !== null
            ? $this->category($slug)
            : $this->classify($title, $picked, $description, $hubSlug);
    }

    /**
     * Re-file every listing (live, expired, uncategorised alike).
     *
     * @return array{total: int, changed: int, by_category: array<string, int>}
     */
    public function recategorize(bool $dryRun = false): array
    {
        $this->syncTaxonomyUnlessDry($dryRun);

        $total = 0;
        $changed = 0;
        $counts = array_fill_keys(CategoryTaxonomy::slugs(), 0);

        Job::query()->with(['hub', 'category', 'jobPost'])->chunkById(200, function ($jobs) use (&$total, &$changed, &$counts, $dryRun) {
            foreach ($jobs as $job) {
                $total++;

                // Filed by hand in the admin panel: the classifier leaves it alone.
                if ($job->category_locked && $job->category !== null) {
                    if (isset($counts[$job->category->slug])) {
                        $counts[$job->category->slug]++;
                    }

                    continue;
                }


                $slug = $this->slugFor($job);

                $counts[$slug]++;

                if ($job->category?->slug === $slug) {
                    continue;
                }

                $changed++;

                if (! $dryRun) {
                    $job->category_id = $this->category($slug)->id;
                    // Saves, and puts the new category name into the search text.
                    $job->refreshSearchDocument();
                }
            }
        });

        return ['total' => $total, 'changed' => $changed, 'by_category' => $counts];
    }

    /**
     * Delete every category that is not in the taxonomy. Call after
     * recategorize(): by then no listing points at them.
     *
     * @return int rows removed
     */
    public function pruneLegacy(): int
    {
        return Category::query()->whereNotIn('slug', CategoryTaxonomy::slugs())->delete();
    }

    /**
     * Clear away every category that is not in the taxonomy, wherever it came
     * from (an old copy of the code still collecting, a restored backup): each
     * listing under one is read and filed again, a hand-filed one included,
     * since its category is going, then the rows are deleted. One small query
     * when there is nothing to clear, so it runs on the schedule.
     *
     * @return array{moved: int, removed: int}
     */
    public function retireLegacy(): array
    {
        $legacy = Category::query()->whereNotIn('slug', CategoryTaxonomy::slugs())->pluck('id');

        if ($legacy->isEmpty()) {
            return ['moved' => 0, 'removed' => 0];
        }

        $moved = 0;

        Job::query()->whereIn('category_id', $legacy)->with(['hub', 'category', 'jobPost'])->chunkById(200, function ($jobs) use (&$moved) {
            foreach ($jobs as $job) {
                $job->category_id = $this->category($this->slugFor($job))->id;
                $job->category_locked = false;
                // Saves, and puts the new category name into the search text.
                $job->refreshSearchDocument();
                $moved++;
            }
        });

        return ['moved' => $moved, 'removed' => $this->pruneLegacy()];
    }

    /** The taxonomy category a listing reads as: the one its employer picked, else what the classifier makes of it. */
    private function slugFor(Job $job): string
    {
        // The label the source gave it; before `source_category` existed
        // that label was the category row itself.
        $hint = $job->source_category ?? $job->category?->name;

        return $job->jobPost !== null && ($picked = CategoryTaxonomy::resolve($job->jobPost->category)) !== null
            ? $picked
            : CategoryClassifier::classify($job->title, $hint, $job->description, $job->hub?->slug);
    }

    private function syncTaxonomyUnlessDry(bool $dryRun): void
    {
        if (! $dryRun) {
            $this->syncTaxonomy();
        }
    }
}
