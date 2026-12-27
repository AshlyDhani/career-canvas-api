<?php

use App\Domains\Jobs\Enums\JobStatus;
use App\Domains\Jobs\Models\Category;
use App\Domains\Jobs\Models\Company;
use App\Domains\Jobs\Models\Hub;
use App\Domains\Jobs\Models\Job;
use App\Domains\Jobs\Models\Location;
use App\Domains\Web\Models\Faq;
use App\Domains\Web\Models\FaqGroup;
use App\Domains\Web\Support\FaqDefaults;
use App\Domains\Web\Support\Faqs;
use App\Domains\Web\Support\SiteData;
use Illuminate\Support\Facades\Cache;

/*
| The questions on /faq come from the database (edited in the admin under
| FAQs). What an editor types is plain text with links and placeholders; the
| page and the FAQPage markup show it worked out against the live site.
*/

beforeEach(function () {
    $this->withoutVite();
    config(['site.page_cache_ttl' => 0, 'seo.site.name' => 'Zimbabwe Jobs', 'site.contact_email' => 'help@jobs.test']);

    $this->hub = Hub::factory()->create(['slug' => 'zimbabwe', 'name' => 'Zimbabwe']);
    $this->town = Location::factory()->create(['slug' => 'harare', 'name' => 'Harare']);
    $this->mining = Category::query()->where('slug', 'mining')->sole();
});

function faqJob(array $attributes = []): Job
{
    $test = test();

    return Job::factory()->create($attributes + [
        'hub_id' => $test->hub->id,
        'category_id' => $test->mining->id,
        'location_id' => $test->town->id,
        'company_id' => Company::factory()->create()->id,
        'status' => JobStatus::Published->value,
        'published_at' => now()->subDay(),
        'deadline_at' => now()->addWeeks(2),
    ]);
}

/** One topic holding one question, for the tests that write their own answer. */
function faqWith(string $answer, string $question = 'A test question?'): Faq
{
    Faq::query()->delete();
    FaqGroup::query()->delete();

    $group = FaqGroup::create(['title' => 'Test topic']);

    return Faq::create(['faq_group_id' => $group->id, 'question' => $question, 'answer' => $answer]);
}

it('starts with the questions the page always had', function () {
    expect(FaqGroup::query()->orderBy('position')->pluck('slug')->all())
        ->toBe(['finding-a-job', 'applying', 'cv-help', 'remote-and-cruise-ship', 'employers'])
        ->and(Faq::query()->count())->toBe(26)
        ->and(Faq::query()->where('is_published', false)->count())->toBe(0);

    $groups = app(Faqs::class)->groups();

    expect(array_column($groups, 'title'))
        ->toBe(['Finding a job', 'Applying and staying safe', 'Your CV', 'Remote and cruise ship work', 'For employers'])
        ->and($groups[0]['icon'])->toBe('search')
        ->and($groups[0]['items'][0]['q'])->toBe('How do I find a job in Zimbabwe?')
        ->and($groups[1]['items'][0]['q'])->toBe('How do I apply for a job on Zimbabwe Jobs?');
});

it('writes every original answer in a form the editor accepts', function () {
    $faqs = app(Faqs::class);

    foreach (Faq::query()->get() as $faq) {
        expect($faqs->problems($faq->answer))->toBe([], $faq->question);
    }
});

it('fills in the site name, the contact address and the live lists', function () {
    faqJob();
    faqWith('On {site} the busiest towns are {towns}. The busiest fields are {top_fields}. Write to {email}.', 'Is {site} free?');

    $item = app(Faqs::class)->groups()[0]['items'][0];

    expect($item['q'])->toBe('Is Zimbabwe Jobs free?')
        ->and($item['a'])->toBe('On Zimbabwe Jobs the busiest towns are [Harare](/zimbabwe/location/harare). The busiest fields are [Mining](/zimbabwe/category/mining). Write to [help@jobs.test](mailto:help@jobs.test).');

    $this->get('/faq')->assertOk()
        ->assertSee('Is Zimbabwe Jobs free?')
        ->assertSee('<a href="/zimbabwe/location/harare">Harare</a>', false)
        ->assertSee('<a href="mailto:help@jobs.test">help@jobs.test</a>', false);
});

it('leaves out the sentence around a list with nothing in it', function () {
    // No live jobs: there is no busiest town and no busiest field to name.
    faqWith("Every town has a page. The busiest right now are {towns}. Pick any town from the filters.\n\nRight now the top fields are {top_fields}.\n\nA last paragraph.");

    expect(app(Faqs::class)->groups()[0]['items'][0]['a'])
        ->toBe("Every town has a page. Pick any town from the filters.\n\nA last paragraph.");
});

it('reads "tell us at {email}" as "tell us" when there is no contact address', function () {
    config(['site.contact_email' => '']);
    faqWith('Do not pay: tell us at {email} and we will look into it.');

    expect(app(Faqs::class)->groups()[0]['items'][0]['a'])->toBe('Do not pay: tell us and we will look into it.');
});

it('links a field or a town only while it has open jobs', function () {
    faqWith('See [mining jobs](category:mining), [teaching jobs](category:education-teaching) and [jobs in Harare](town:harare).');

    expect(app(Faqs::class)->groups()[0]['items'][0]['a'])
        ->toBe('See mining jobs, teaching jobs and jobs in Harare.');

    faqJob();
    // The live counts are worked out once per request.
    app()->forgetScopedInstances();
    app()->forgetInstance(SiteData::class);

    expect(app(Faqs::class)->groups()[0]['items'][0]['a'])
        ->toBe('See [mining jobs](/zimbabwe/category/mining), teaching jobs and [jobs in Harare](/zimbabwe/location/harare).');
});

it('points #alerts at the job alerts box, with a full address in the markup', function () {
    config(['app.url' => 'https://jobs.test', 'seo.frontend_url' => 'https://jobs.test']);
    faqWith('Switch on [job alerts](#alerts).');

    $html = $this->get('/faq')->assertOk()->assertSee('<a href="#footer-alerts-title">job alerts</a>', false)->getContent();

    expect($html)->toContain('https://jobs.test/faq#footer-alerts-title');
});

it('never turns an unsafe address into a link, and escapes what is typed', function () {
    faqWith('Click [here](javascript:alert(1)) or <script>alert(2)</script> [there](/jobs).');

    $html = (string) Faqs::html(app(Faqs::class)->groups()[0]['items'][0]['a']);

    expect($html)
        ->not->toContain('href="javascript')
        ->not->toContain('<script>')
        ->toContain('&lt;script&gt;')
        ->toContain('<a href="/jobs">there</a>');
});

it('tells the editor what is wrong with an answer', function (string $answer, string $expected) {
    $problems = app(Faqs::class)->problems($answer);

    expect($problems)->toHaveCount(1)
        ->and($problems[0])->toContain($expected);
})->with([
    'unknown placeholder' => ['Welcome to {sitename}.', '"{sitename}" is not a placeholder'],
    'unknown category' => ['See [jobs](category:no-such-field).', 'There is no job category "no-such-field"'],
    'unknown town' => ['See [jobs](town:atlantis).', 'There is no town "atlantis"'],
    'link with no address' => ['See [jobs]().', 'needs both its words and its address'],
    'address that goes nowhere' => ['See [jobs](www.example.com).', 'must start with /'],
    'address with a space' => ['See [jobs](/my jobs).', 'has a space in it'],
]);

it('accepts every kind of link and placeholder it documents', function () {
    $answer = "A [page](/cv/builder), [another site](https://example.com/a?b=1), [mail](mailto:a@b.co), [alerts](#alerts), [field](category:mining) and [town](town:harare).\n\n{site} {email} {towns} {top_fields}";

    expect(app(Faqs::class)->problems($answer))->toBe([]);
});

it('shows topics and questions in their order, and only the ones switched on', function () {
    Faq::query()->delete();
    FaqGroup::query()->delete();

    $second = FaqGroup::create(['title' => 'Second topic', 'position' => 2]);
    $first = FaqGroup::create(['title' => 'First topic', 'position' => 1, 'icon' => 'ship']);
    $off = FaqGroup::create(['title' => 'Switched off topic', 'position' => 3, 'is_active' => false]);
    FaqGroup::create(['title' => 'Topic with nothing to show', 'position' => 4]);

    Faq::create(['faq_group_id' => $first->id, 'question' => 'Question B?', 'answer' => 'Answer B.', 'position' => 2]);
    Faq::create(['faq_group_id' => $first->id, 'question' => 'Question A?', 'answer' => 'Answer A.', 'position' => 1]);
    Faq::create(['faq_group_id' => $first->id, 'question' => 'Hidden question?', 'answer' => 'Hidden answer.', 'position' => 3, 'is_published' => false]);
    Faq::create(['faq_group_id' => $second->id, 'question' => 'Question C?', 'answer' => 'Answer C.']);
    Faq::create(['faq_group_id' => $off->id, 'question' => 'Question D?', 'answer' => 'Answer D.']);

    $html = $this->get('/faq')->assertOk()
        ->assertSeeInOrder(['First topic', 'Question A?', 'Question B?', 'Second topic', 'Question C?'])
        ->assertSee('3 questions answered')
        ->assertSee('id="first-topic"', false)
        ->assertDontSee('Hidden question?')
        ->assertDontSee('Switched off topic')
        ->assertDontSee('Question D?')
        ->assertDontSee('Topic with nothing to show')
        ->getContent();

    preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $html, $blocks);
    $page = collect($blocks[1])->map(fn ($json) => json_decode($json, true))->firstWhere('@type', 'FAQPage');

    expect(array_column($page['mainEntity'], 'name'))->toBe(['Question A?', 'Question B?', 'Question C?']);
});

it('still opens with no questions at all, without the FAQPage markup', function () {
    Faq::query()->delete();
    FaqGroup::query()->delete();

    $this->get('/faq')->assertOk()
        ->assertSee('Frequently asked questions')
        ->assertSee('We are updating these answers')
        ->assertDontSee('FAQPage', false);
});

it('gives a new topic a link name of its own and the last place on the page', function () {
    $topic = FaqGroup::create(['title' => 'Finding a job']);
    $typed = FaqGroup::create(['title' => 'Anything', 'slug' => 'Work Abroad!']);

    expect($topic->slug)->toBe('finding-a-job-2')
        ->and($topic->position)->toBe(6)
        ->and($topic->icon)->toBe('circle-help')
        ->and($typed->slug)->toBe('work-abroad');
});

it('clears the cached pages when a question changes', function () {
    $pages = Cache::store('file');
    $faq = Faq::query()->firstOrFail();

    $pages->put('faq-test', 'cached', 600);
    $faq->update(['answer' => 'A new answer.']);
    expect($pages->get('faq-test'))->toBeNull();

    // Saving it again unchanged leaves the cache alone.
    $pages->put('faq-test', 'cached', 600);
    $faq->save();
    expect($pages->get('faq-test'))->toBe('cached');

    $faq->group->update(['title' => 'Renamed']);
    expect($pages->get('faq-test'))->toBeNull();

    $pages->put('faq-test', 'cached', 600);
    $faq->delete();
    expect($pages->get('faq-test'))->toBeNull();
});

it('removes the questions with their topic, and can bring the originals back', function () {
    $group = FaqGroup::query()->where('slug', 'cv-help')->sole();
    $group->delete();

    expect(Faq::query()->where('faq_group_id', $group->id)->count())->toBe(0)
        ->and(Faq::query()->count())->toBe(22);

    Faq::query()->firstOrFail()->update(['answer' => 'Changed.']);
    FaqDefaults::restore();

    expect(FaqGroup::query()->count())->toBe(5)
        ->and(Faq::query()->count())->toBe(26)
        ->and(Faq::query()->where('answer', 'Changed.')->exists())->toBeFalse();
});
