<?php

namespace Database\Seeders;

use App\Domains\Seo\Models\Article;
use App\Domains\Seo\Models\ArticleCategory;
use App\Domains\Seo\Support\Hubs;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Seeds the initial blog surface for Stream E (docs/BACKEND_PLAN.md §5): a few
 * evergreen categories and the launch articles that satisfy the AdSense content
 * requirement — CV guide, interview prep, graduate/NGO/Harare and cruise guides.
 *
 * Idempotent (updateOrCreate on slug) so it can run alongside a fresh seed or on
 * its own: `php artisan db:seed --class=Database\Seeders\SeoContentSeeder`.
 */
class SeoContentSeeder extends Seeder
{
    public function run(): void
    {
        $categories = $this->seedCategories();

        foreach ($this->articles() as $i => $article) {
            $categorySlug = $article['category'];

            Article::updateOrCreate(
                ['slug' => $article['slug']],
                [
                    'article_category_id' => $categories[$categorySlug]->id ?? null,
                    'title' => $article['title'],
                    'excerpt' => $article['excerpt'],
                    'body' => $article['body'],
                    'hub' => $article['hub'] ?? null,
                    'author_name' => $article['author'] ?? 'Editorial Team',
                    'meta_description' => $article['excerpt'],
                    'status' => 'published',
                    'noindex' => false,
                    // Stagger publish dates so the sitemap/order looks natural.
                    'published_at' => Carbon::parse('2026-07-01')->addDays($i * 3),
                ],
            );
        }
    }

    /**
     * @return array<string, ArticleCategory>
     */
    private function seedCategories(): array
    {
        $definitions = [
            ['name' => 'CV & Careers', 'slug' => 'cv-and-careers', 'hub' => null, 'sort' => 1,
                'description' => 'CV writing, cover letters and interview preparation.'],
            ['name' => 'Zimbabwe Job Market', 'slug' => 'zimbabwe-job-market', 'hub' => Hubs::ZIMBABWE, 'sort' => 2,
                'description' => 'Hiring trends, sectors and advice for jobseekers in Zimbabwe.'],
            ['name' => 'Cruise Ship Jobs', 'slug' => 'cruise-ship-jobs', 'hub' => Hubs::CRUISE_SHIP, 'sort' => 3,
                'description' => 'How to land and thrive in cruise-line contracts as a Zimbabwean.'],
            ['name' => 'Remote Work', 'slug' => 'remote-work', 'hub' => Hubs::REMOTE, 'sort' => 4,
                'description' => 'Finding and succeeding in remote roles from Zimbabwe.'],
        ];

        $categories = [];
        foreach ($definitions as $def) {
            $categories[$def['slug']] = ArticleCategory::updateOrCreate(
                ['slug' => $def['slug']],
                [
                    'name' => $def['name'],
                    'description' => $def['description'],
                    'hub' => $def['hub'],
                    'sort_order' => $def['sort'],
                ],
            );
        }

        return $categories;
    }

    /**
     * The launch article set. Bodies are real, publishable HTML (trimmed here
     * for the seed; expand in the CMS later).
     *
     * @return list<array<string, mixed>>
     */
    private function articles(): array
    {
        return [
            [
                'slug' => 'ats-friendly-cv-guide-zimbabwe',
                'category' => 'cv-and-careers',
                'title' => 'How to Write an ATS-Friendly CV (Zimbabwe 2026 Guide)',
                'excerpt' => 'A step-by-step guide to building a CV that passes applicant tracking systems and lands interviews — with a Zimbabwe-specific template.',
                'body' => '<p>Most employers now screen CVs with an Applicant Tracking System (ATS) before a human ever sees them. This guide shows you how to structure a CV that scores well.</p>'
                    .'<h2>1. Use a clean, single-column layout</h2><p>Avoid tables, text boxes and images — ATS parsers often drop them. Stick to standard headings: <em>Summary, Experience, Education, Skills</em>.</p>'
                    .'<h2>2. Mirror the job description</h2><p>Match your skills to the exact keywords in the advert. Applying for a "Monitoring &amp; Evaluation Officer" role? Use that phrase verbatim.</p>'
                    .'<h2>3. Quantify your impact</h2><p>"Increased fundraising by 40%" beats "responsible for fundraising". Numbers make achievements scannable.</p>'
                    .'<h2>4. Keep it to two pages</h2><p>Recruiters spend seconds per CV. Lead with your strongest, most recent experience.</p>',
            ],
            [
                'slug' => 'interview-preparation-checklist',
                'category' => 'cv-and-careers',
                'title' => 'The Interview Preparation Checklist That Gets Offers',
                'excerpt' => 'From researching the employer to the questions you should ask — a practical checklist to walk into any interview prepared.',
                'body' => '<p>Preparation is the single biggest predictor of interview success. Work through this checklist the day before.</p>'
                    .'<h2>Research the organisation</h2><p>Know their mission, recent news and who will interview you. For NGOs, read their latest annual report.</p>'
                    .'<h2>Prepare STAR stories</h2><p>Structure answers as <strong>Situation, Task, Action, Result</strong>. Have three ready for common competency questions.</p>'
                    .'<h2>Ask great questions</h2><p>"What does success look like in the first 90 days?" signals seriousness and helps you assess fit.</p>',
            ],
            [
                'slug' => 'graduate-jobs-harare',
                'category' => 'zimbabwe-job-market',
                'title' => 'Finding Graduate Jobs in Harare: Where to Start',
                'excerpt' => 'A guide for recent graduates on breaking into the Harare job market — the sectors hiring, internships and how to stand out.',
                'hub' => Hubs::ZIMBABWE,
                'body' => '<p>Graduating into the Harare job market is competitive, but there are clear paths in. Here is where to focus.</p>'
                    .'<h2>Target growth sectors</h2><p>Fintech, telecoms, agriculture-tech and development organisations continue to recruit graduates. Follow their careers pages.</p>'
                    .'<h2>Use internships as a bridge</h2><p>Many employers convert strong interns to permanent roles. Treat every internship as a three-month interview.</p>'
                    .'<h2>Build a professional network</h2><p>Attend industry meetups and use LinkedIn. Referrals still fill a large share of entry-level roles.</p>',
            ],
            [
                'slug' => 'ngo-jobs-zimbabwe-guide',
                'category' => 'zimbabwe-job-market',
                'title' => 'How to Land NGO Jobs in Zimbabwe',
                'excerpt' => 'The development sector is a major employer in Zimbabwe. Learn what NGOs look for and how to tailor your application.',
                'hub' => Hubs::ZIMBABWE,
                'body' => '<p>NGOs and development partners are among Zimbabwe&rsquo;s largest formal employers. Applications, though, are specific.</p>'
                    .'<h2>Speak the sector&rsquo;s language</h2><p>Terms like <em>M&amp;E, safeguarding, logframe</em> and <em>donor compliance</em> matter. Reflect them where genuine.</p>'
                    .'<h2>Show impact, not duties</h2><p>Funders care about outcomes. Frame your experience around measurable results for beneficiaries.</p>'
                    .'<h2>Prepare for values-based interviews</h2><p>Expect questions on ethics, inclusion and community engagement.</p>',
            ],
            [
                'slug' => 'cruise-ship-jobs-zimbabweans-guide',
                'category' => 'cruise-ship-jobs',
                'title' => 'Cruise Ship Jobs for Zimbabweans: The Complete Guide',
                'excerpt' => 'Contracts, certifications, recruitment agencies and what life at sea is really like — everything a Zimbabwean applicant needs to know.',
                'hub' => Hubs::CRUISE_SHIP,
                'body' => '<p>Cruise lines hire thousands of hospitality, galley and deck crew each year, and Zimbabweans are well represented. Here is how to get started.</p>'
                    .'<h2>Understand the contracts</h2><p>Contracts typically run 4&ndash;8 months with long working days, followed by paid leave. Salaries are often tip-supplemented.</p>'
                    .'<h2>Get the right certifications</h2><p>Most roles require a valid passport, a medical (ENG1 or equivalent) and STCW basic safety training.</p>'
                    .'<h2>Apply through verified agencies</h2><p>Use only recognised hiring partners. Never pay large upfront "placement" fees — a common scam.</p>',
            ],
            [
                'slug' => 'remote-work-from-zimbabwe',
                'category' => 'remote-work',
                'title' => 'Landing Remote Jobs From Zimbabwe: A Practical Playbook',
                'excerpt' => 'Global companies increasingly hire remotely. Here is how to position yourself, get paid and manage the practicalities from Zimbabwe.',
                'hub' => Hubs::REMOTE,
                'body' => '<p>Remote work opens global salaries to Zimbabwean talent. The competition is worldwide, so positioning matters.</p>'
                    .'<h2>Build a portfolio, not just a CV</h2><p>For engineering, design and writing roles, demonstrable work beats credentials. Ship a public portfolio.</p>'
                    .'<h2>Solve the payment question</h2><p>Understand your options for receiving international payments and the tax implications before you sign.</p>'
                    .'<h2>Master async communication</h2><p>Clear written updates and reliable time-zone overlap make you easy to hire and keep.</p>',
            ],
        ];
    }
}
