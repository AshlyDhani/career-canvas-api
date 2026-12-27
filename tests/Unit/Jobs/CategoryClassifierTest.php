<?php

use App\Domains\Jobs\Support\CategoryClassifier;
use App\Domains\Jobs\Support\CategoryTaxonomy;

it('keeps the taxonomy a fixed, unique list with a catch-all', function () {
    $slugs = CategoryTaxonomy::slugs();

    expect(count($slugs))->toBeGreaterThanOrEqual(20)->toBeLessThanOrEqual(26)
        ->and(array_unique($slugs))->toHaveCount(count($slugs))
        ->and(array_unique(CategoryTaxonomy::names()))->toHaveCount(count($slugs))
        ->and($slugs)->toContain(CategoryTaxonomy::TECHNOLOGY, CategoryTaxonomy::FALLBACK)
        ->and(CategoryTaxonomy::all()[0])->toHaveKeys(['slug', 'name', 'blurb']);
});

it('files a job by what its title says', function (string $title, string $expected) {
    expect(CategoryClassifier::classify($title))->toBe($expected);
})->with([
    ['Senior Laravel Developer', 'technology'],
    ['Systems Administrator', 'technology'],
    ['IT Manager', 'technology'],
    ['Ict Assistant', 'technology'],
    ['Hardware & Network Support Specialist', 'technology'],
    ['Systems Engineer (It Security)', 'technology'],
    ['QA Engineer', 'technology'],
    ['Senior UX Designer', 'technology'],
    ['IT Intern', 'technology'],
    ['Accountant', 'accounting-finance'],
    ['Accounts Clerk Bulawayo Based Candidates Only Please - Expiry Date: 2026-07-28', 'accounting-finance'],
    ['Internal Auditor', 'accounting-finance'],
    ['Loans Officer- Gweru', 'banking-insurance'],
    ['Underwriter X 2', 'banking-insurance'],
    ['Personal Assistant To The Managing Director', 'administration-office'],
    ['Receptionist', 'administration-office'],
    ['Sales Representative', 'sales-marketing'],
    ['Digital Marketing Coordinator', 'sales-marketing'],
    ['Call Centre Manager', 'customer-service'],
    ['Human Resources Officer', 'human-resources'],
    ['Grade 6 & 7 Teacher (Zimsec & Cambridge)', 'education-teaching'],
    ['Lecturer: Doctor Of Business Leadership (3)', 'education-teaching'],
    ['Nurse Aid (1)', 'healthcare-medical'],
    ['Civil Project Engineer', 'engineering'],
    ['Mine Manager', 'mining'],
    ['Farm Manager (Blueberries)', 'agriculture'],
    ['Land Surveyor. (Road Construction)', 'construction-property'],
    ['Process Controller', 'manufacturing'],
    ['Truck Driver', 'transport-logistics'],
    ['Procurement Officer', 'transport-logistics'],
    ['Head Chef', 'hospitality-tourism'],
    ['Monitoring, Evaluation And Research Officer', 'ngo-development'],
    ['Legal And Compliance Officer', 'legal'],
    ['Graphic Designer', 'media-design'],
    ['Security Guards X19', 'security'],
    ['Group Chief Executive Officer (Ceo)', 'management-executive'],
    ['Shop Assistant (6 Positions)', 'retail'],
    ['Boilermakers   &   Welders', 'skilled-trades'],
    ['Finance Intern', 'internships-graduate'],
    ['Hr Graduate Trainee', 'internships-graduate'],
    ['Student Attachee : Marketing', 'internships-graduate'],
    ['Cemetery General Hand', 'general-other'],
]);

it('is not fooled by a tech word in a non-tech title', function (string $title, string $expected) {
    expect(CategoryClassifier::classify($title))->toBe($expected)
        ->and(CategoryClassifier::isTechTitle($title))->toBeFalse();
})->with([
    ['Sales Engineer', 'sales-marketing'],
    ['Technical Sales Officer', 'sales-marketing'],
    ['Remote Data Entry Clerk', 'administration-office'],
    ['Network Marketing Agent', 'sales-marketing'],
    ['Driver', 'transport-logistics'],
    ['ICT Teacher', 'education-teaching'],
    ['Design And Technology Teacher', 'education-teaching'],
    ['Internal Audit Intern', 'internships-graduate'],
    ['Legal Counsel - Commercial & Technology Transactions', 'legal'],
    ['Product Marketing Manager - PostgreSQL(Remote)', 'sales-marketing'],
]);

it('lets a hard tech word win over a sales or marketing word', function () {
    expect(CategoryClassifier::classify('Marketing Automation Developer'))->toBe('technology')
        ->and(CategoryClassifier::classify('Salesforce Developer'))->toBe('technology');
});

it('reads a bare engineer on the remote hub as a software role, but not elsewhere', function () {
    expect(CategoryClassifier::classify('Staff Engineer', null, null, 'remote'))->toBe('technology')
        ->and(CategoryClassifier::classify('Senior Product Manager', null, null, 'remote'))->toBe('technology')
        ->and(CategoryClassifier::classify('Maintenance Engineer', null, null, 'zimbabwe'))->toBe('engineering')
        ->and(CategoryClassifier::classify('Sales Engineer, EMEA', null, null, 'remote'))->toBe('sales-marketing');
});

it('falls back on the source label when the title is generic', function () {
    expect(CategoryClassifier::classify('Branch Supervisor', 'Banking / Financial Services / Insurance'))->toBe('banking-insurance')
        ->and(CategoryClassifier::classify('Unit Manager', 'Manufacturing / Production'))->toBe('manufacturing')
        ->and(CategoryClassifier::classify('Officer', 'Ngo Jobs In Zimbabwe'))->toBe('ngo-development');
});

it('trusts the title over a wrong source label', function () {
    expect(CategoryClassifier::classify('Driver', 'Sales & Marketing'))->toBe('transport-logistics')
        ->and(CategoryClassifier::classify('Boilermakers & Welders', 'Agriculture, Farming'))->toBe('skilled-trades');
});

it('does not take a "Programming" label at its word when the posting is not a tech job', function () {
    // Boards file relationship and sales roles at tech firms under programming.
    $slug = CategoryClassifier::classify('VIP Lead, Northeast Asia', 'Front-End Programming', '<p>Own relationships with our highest value clients and grow their trading volume.</p>');

    expect($slug)->not->toBe('technology');

    // The same label is believed when the posting itself reads like one.
    $body = '<p>You will write Python and SQL, design APIs, run our cloud infrastructure and review code in Git.</p>';
    expect(CategoryClassifier::classify('Member of Staff', 'Back-End Programming', $body))->toBe('technology');
});

it('reads the description when title and source say nothing', function () {
    $body = '<p>The successful candidate will prepare monthly reconciliations, maintain the general ledger, '
        .'assist with the annual audit and prepare tax returns in line with IFRS.</p>';

    expect(CategoryClassifier::classify('Vacancy', null, $body))->toBe('accounting-finance');
});

it('puts unplaceable cruise postings under hospitality and everything else in the catch-all', function () {
    expect(CategoryClassifier::classify('Register Your Interest', 'Cruise', null, 'cruise-ship'))->toBe('hospitality-tourism')
        ->and(CategoryClassifier::classify('Join Our Team', null, null, 'cruise-ship'))->toBe('hospitality-tourism')
        ->and(CategoryClassifier::classify('Current Openings', null, null, 'zimbabwe'))->toBe('general-other');
});

it('always answers with a taxonomy slug', function () {
    foreach (['', '???', 'Zzzz', 'Manager', 'Someone - Expiry Date: 2026-01-01'] as $title) {
        expect(CategoryTaxonomy::has(CategoryClassifier::classify($title, 'Whatever', '<p>x</p>', 'remote')))->toBeTrue();
    }
});

it('resolves old labels and slugs to the fixed category that absorbed them', function (string $label, ?string $expected) {
    expect(CategoryTaxonomy::resolve($label))->toBe($expected);
})->with([
    ['technology', 'technology'],
    ['Technology', 'technology'],
    ['Information Technology', 'technology'],
    ['ict-technology', 'technology'],
    ['Ict & Computer', 'technology'],
    ['Accountancy / Finance', 'accounting-finance'],
    ['Finance', 'accounting-finance'],
    ['Marketing & Sales', 'sales-marketing'],
    ['Education & Training', 'education-teaching'],
    ['Logistics & Supply Chain', 'transport-logistics'],
    ['Cruise & Maritime', 'hospitality-tourism'],
    ['Other', 'general-other'],
    ['Underwater Basket Weaving', null],
    ['', null],
]);
