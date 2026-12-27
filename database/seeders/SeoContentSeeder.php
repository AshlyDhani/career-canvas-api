<?php

namespace Database\Seeders;

use App\Domains\Seo\Models\Article;
use App\Domains\Seo\Models\ArticleCategory;
use App\Domains\Seo\Support\Hubs;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * The blog the site launches with: four topics and the career guides.
 *
 * Each guide's text is its own file in database/seeders/articles/{slug}.html
 * (a full article, 1,000 words or more), so the wording can be read and
 * reviewed without wading through PHP.
 *
 * Safe to run again, and safe to run on the live site
 * (`php artisan db:seed --class=Database\\Seeders\\SeoContentSeeder --force`):
 * a guide that is not there yet is added, and one still holding its short
 * launch placeholder gets the full text. An article an editor has since
 * worked on in the admin is left exactly as it is.
 */
class SeoContentSeeder extends Seeder
{
    /** An article with fewer words than this is a launch placeholder, never an editor's work. */
    public const PLACEHOLDER_WORDS = 300;

    public function run(): void
    {
        $categories = $this->seedCategories();
        $now = now();

        foreach (self::guides() as $i => $guide) {
            $values = [
                'article_category_id' => $categories[$guide['category']]->id,
                'title' => $guide['title'],
                'excerpt' => $guide['excerpt'],
                'body' => self::body($guide['slug']),
                'hub' => $guide['hub'] ?? null,
                'author_name' => 'Editorial Team',
                'meta_description' => $guide['excerpt'],
                'status' => 'published',
                'noindex' => false,
            ];

            $article = Article::where('slug', $guide['slug'])->first();

            if ($article === null) {
                // A minute apart, so the blog lists them in the order below, first one on top.
                Article::create(['slug' => $guide['slug'], 'published_at' => $now->copy()->subMinutes($i)] + $values);

                continue;
            }

            if (str_word_count(strip_tags((string) $article->body)) < self::PLACEHOLDER_WORDS) {
                $article->update($values);
            }
        }
    }

    /** The text of one guide, from its file. */
    public static function body(string $slug): string
    {
        $path = __DIR__.'/articles/'.$slug.'.html';

        if (! is_file($path)) {
            throw new RuntimeException("The guide {$slug} has no text: {$path} is missing.");
        }

        return trim((string) file_get_contents($path));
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
     * The guides, in the order the blog lists them. The excerpt is also the
     * page's search description, so each stays under about 160 characters.
     *
     * @return list<array{slug: string, category: string, title: string, excerpt: string, hub?: string}>
     */
    public static function guides(): array
    {
        return [
            [
                'slug' => 'ats-friendly-cv-guide-zimbabwe',
                'category' => 'cv-and-careers',
                'title' => 'How to Write a CV That Gets Shortlisted in Zimbabwe',
                'excerpt' => 'Layout, wording and what to leave out: how to write a CV that screening software and busy recruiters in Zimbabwe can both read.',
            ],
            [
                'slug' => 'job-scams-zimbabwe-how-to-spot',
                'category' => 'zimbabwe-job-market',
                'title' => 'Job Scams in Zimbabwe: How to Spot a Fake Vacancy',
                'excerpt' => 'The warning signs, the most common scams and how to check an advert is real before you send money or documents to anyone.',
                'hub' => Hubs::ZIMBABWE,
            ],
            [
                'slug' => 'cover-letter-zimbabwe-guide',
                'category' => 'cv-and-careers',
                'title' => 'How to Write an Application Letter That Gets Read (With Example)',
                'excerpt' => 'A simple four-part structure for a job application letter, a complete example you can adapt, and the mistakes that get letters rejected.',
            ],
            [
                'slug' => 'how-to-apply-for-a-job-by-email',
                'category' => 'cv-and-careers',
                'title' => 'How to Apply for a Job by Email: Subject Lines, Attachments and Follow-Up',
                'excerpt' => 'Most jobs in Zimbabwe are applied for by email. Get the subject line, the message, the attachments and the timing right.',
            ],
            [
                'slug' => 'interview-preparation-checklist',
                'category' => 'cv-and-careers',
                'title' => 'Job Interview Preparation Checklist: From Invitation to Follow-Up',
                'excerpt' => 'What to research, which documents to carry, how to prepare your answers and what to do afterwards, for in-person and online interviews.',
            ],
            [
                'slug' => 'common-interview-questions-answers',
                'category' => 'cv-and-careers',
                'title' => '12 Common Interview Questions and How to Answer Them',
                'excerpt' => 'The questions almost every interview panel asks, what they are really checking, and how to build a strong answer to each one.',
            ],
            [
                'slug' => 'graduate-jobs-harare',
                'category' => 'zimbabwe-job-market',
                'title' => 'Graduate Jobs in Harare: Where to Look and How to Get Hired',
                'excerpt' => 'Where entry-level jobs are really advertised, how to turn attachment into experience, and a weekly routine for your first job search.',
                'hub' => Hubs::ZIMBABWE,
            ],
            [
                'slug' => 'cv-with-no-experience',
                'category' => 'cv-and-careers',
                'title' => 'How to Write a CV With No Work Experience',
                'excerpt' => 'A first CV for school leavers, students and new graduates: what counts as experience, how to lay it out and what to leave off.',
            ],
            [
                'slug' => 'industrial-attachment-zimbabwe',
                'category' => 'zimbabwe-job-market',
                'title' => 'How to Find an Industrial Attachment Place in Zimbabwe',
                'excerpt' => 'When to start, where to look, how to approach companies and how to turn your attachment year into a job offer.',
                'hub' => Hubs::ZIMBABWE,
            ],
            [
                'slug' => 'government-jobs-zimbabwe',
                'category' => 'zimbabwe-job-market',
                'title' => 'How to Apply for Government, Council and Parastatal Jobs in Zimbabwe',
                'excerpt' => 'Where public sector vacancies are advertised, the documents they ask for and how to submit an application that passes screening.',
                'hub' => Hubs::ZIMBABWE,
            ],
            [
                'slug' => 'ngo-jobs-zimbabwe-guide',
                'category' => 'zimbabwe-job-market',
                'title' => 'How to Get an NGO Job in Zimbabwe',
                'excerpt' => 'How recruitment works at NGOs and UN agencies, what the adverts really ask for, and the usual ways in when you have no NGO experience.',
                'hub' => Hubs::ZIMBABWE,
            ],
            [
                'slug' => 'job-application-documents-zimbabwe',
                'category' => 'cv-and-careers',
                'title' => 'Documents to Get Ready Before You Start Job Hunting',
                'excerpt' => 'Certified copies, certificates, referees, police clearance and scans: prepare them once so you can apply for any job the same day.',
            ],
            [
                'slug' => 'salary-negotiation-zimbabwe',
                'category' => 'cv-and-careers',
                'title' => 'Expected Salary: How to Answer and Negotiate a Job Offer in Zimbabwe',
                'excerpt' => 'How to find a fair figure, what to say when asked your expected salary, and how to weigh currency, allowances and benefits in an offer.',
            ],
            [
                'slug' => 'linkedin-profile-job-seekers-zimbabwe',
                'category' => 'cv-and-careers',
                'title' => 'How to Build a LinkedIn Profile That Gets You Noticed',
                'excerpt' => 'Recruiters search LinkedIn before they advertise. Set up your photo, headline, experience and settings so they can find you.',
            ],
            [
                'slug' => 'cruise-ship-jobs-zimbabweans-guide',
                'category' => 'cruise-ship-jobs',
                'title' => 'Cruise Ship Jobs for Zimbabweans: The Complete Guide',
                'excerpt' => 'The jobs on board, how cruise lines really hire, what contracts and pay look like, and which costs are genuine and which are scams.',
                'hub' => Hubs::CRUISE_SHIP,
            ],
            [
                'slug' => 'cruise-ship-documents-interview-checklist',
                'category' => 'cruise-ship-jobs',
                'title' => 'Cruise Ship Job Documents and Interview: A Step-by-Step Checklist',
                'excerpt' => 'Passport, medical, STCW safety training, police clearance and visas explained in the order you need them, plus what the interview covers.',
                'hub' => Hubs::CRUISE_SHIP,
            ],
            [
                'slug' => 'remote-work-from-zimbabwe',
                'category' => 'remote-work',
                'title' => 'How to Get a Remote Job From Zimbabwe: A Practical Playbook',
                'excerpt' => 'How to tell which remote jobs are open to Zimbabweans, show your work to foreign employers and sort out contracts and payment.',
                'hub' => Hubs::REMOTE,
            ],
            [
                'slug' => 'working-remotely-from-zimbabwe-setup',
                'category' => 'remote-work',
                'title' => 'Working Remotely From Zimbabwe: Power, Internet and Time Zones',
                'excerpt' => 'Backup power, two internet connections, time zone overlap and communication habits that make you dependable to an employer abroad.',
                'hub' => Hubs::REMOTE,
            ],
        ];
    }
}
