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
