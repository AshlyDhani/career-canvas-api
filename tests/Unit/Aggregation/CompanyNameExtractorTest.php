<?php

use App\Domains\Aggregation\Support\CompanyNameExtractor;

it('reads an employer named outright in the description', function (string $html, string $expected) {
    expect(CompanyNameExtractor::extract('Some Role', $html, 'zimbabwe', 'VacancyMail'))->toBe($expected);
})->with([
    'is hiring' => ['<p>Click Drive Car Rental is hiring a qualified Sales Executive.</p>', 'Click Drive Car Rental'],
    'legal line, caps' => ['<h3>Job Description</h3><p>CIMAS HEALTH GROUP (PVT) LTD</p><p>Job summary</p>', 'Cimas Health Group'],
    'seeking' => ['<p>Corporate 24 Healthcare is seeking a dynamic General Manager.</p>', 'Corporate 24 Healthcare'],
    'on behalf of' => ['<p>V.Ships Leisure is looking for a Tailor on behalf of Azamara Cruises</p>', 'Azamara Cruises'],
]);

it('does not invent an employer for anonymous or agency adverts', function (string $html) {
    expect(CompanyNameExtractor::extract('Some Role', $html, 'zimbabwe', 'Prorecruit Consultants'))->toBeNull();
})->with([
    'our client' => ['<p>Our client in the energy sector is seeking a Marketing Manager.</p>'],
    'we are' => ['<p>We are looking for a motivated accountant to join our team.</p>'],
    'agency recruiting' => ['<p>Faststream is recruiting for a Garde Manger to join a global cruise line.</p>'],
    'generic word' => ['<p>Corporation is hiring a driver.</p>'],
]);

it('never returns the source name as the employer', function () {
    expect(CompanyNameExtractor::extract('Role', '<p>VacancyMail is hiring a clerk.</p>', 'zimbabwe', 'VacancyMail'))->toBeNull();
});

it('reads an organisation that announces the post in its own name', function (string $html, string $expected) {
    expect(CompanyNameExtractor::extract('Some Role', $html, 'zimbabwe', 'VacancyMail'))->toBe($expected);
})->with([
    'invites applications, short name in brackets' => ['<h3>Job Description</h3><p>The Research Council of Zimbabwe (RCZ) invites applications from suitably qualified and experienced candidates.</p>', 'Research Council of Zimbabwe'],
    'a heading run into the sentence' => ['<p>Job Description The Research Council of Zimbabwe (RCZ) invites applications from suitably qualified candidates.</p>', 'Research Council of Zimbabwe'],
    'a place that is part of the name' => ['<p>About the Position Harare Institute of Public Health (HIPH) invites applications from suitably qualified professionals.</p>', 'Harare Institute of Public Health'],
    'is inviting' => ['<p>Willowvale Motor Industries (WMI) is inviting applications from suitably qualified candidates.</p>', 'Willowvale Motor Industries'],
    'has a vacancy' => ['<p>Golden Knot Medical Aid Society has a vacancy for a Claims Clerk.</p>', 'Golden Knot Medical Aid Society'],
    'seeks to recruit' => ['<p>Zimbabwe Bata Shoe Company seeks to recruit an Internal Audit Manager.</p>', 'Zimbabwe Bata Shoe Company'],
]);

it('still names nobody when the advert does not', function (string $html) {
    expect(CompanyNameExtractor::extract('Some Role', $html, 'zimbabwe', 'VacancyMail'))->toBeNull();
})->with([
    'a described employer' => ['<p>A well established Mining Company invites applications from suitably qualified candidates.</p>'],
    'one of the leading' => ['<p>One of the leading Retail Groups invites applications for the post of Buyer.</p>'],
    'a kind of business after a heading' => ['<p>About the role Position Restaurant is hiring a Restaurant and Bar Manager.</p>'],
    'a place alone' => ['<p>Harare is seeking a Town Clerk.</p>'],
    'applications are invited' => ['<p>Applications are invited from suitably qualified candidates.</p>'],
]);

it('does not take a detail of a cruise role for the cruise line', function () {
    expect(CompanyNameExtractor::extract('P&O Cruises - Assistant Manager Production - Lights', '<p>We are looking for the very best.</p>', 'cruise-ship', 'All Cruise Jobs'))->toBeNull()
        ->and(CompanyNameExtractor::extract('Crew Purser (w/m/d) - Phoenix Reisen', '<p>We are looking for the very best.</p>', 'cruise-ship', 'All Cruise Jobs'))->toBe('Phoenix Reisen');
});
