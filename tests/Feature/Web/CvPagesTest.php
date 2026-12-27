<?php

use App\Domains\Jobs\Models\Hub;
use App\Domains\Jobs\Support\CategoryTaxonomy;

/*
| The CV and candidate pages: /cv, /cv/builder, /cv/order/{token}, /talent and
| /talent/register. They are static shells; their data comes from /api/* in
| the browser, so these tests cover what the server renders.
*/

beforeEach(function () {
    $this->withoutVite();
    config(['site.page_cache_ttl' => 0]);
    Hub::factory()->create(['slug' => 'zimbabwe', 'name' => 'Zimbabwe']);
});

/** The single h1 of a rendered page, as plain text. */
function cvPageHeading(string $html): string
{
    expect(preg_match_all('/<h1\b[^>]*>(.*?)<\/h1>/s', $html, $matches))->toBe(1);

    return trim(preg_replace('/\s+/', ' ', strip_tags($matches[1][0])));
}

/** The canonical URL a rendered page declares. */
function cvPageCanonical(string $html): string
{
    expect(preg_match_all('/<link rel="canonical" href="([^"]*)"/', $html, $matches))->toBe(1);

    return $matches[1][0];
}

it('renders each indexable page with one h1 and lets search engines index it', function (string $uri, string $heading) {
    $response = $this->get($uri)->assertOk();

    expect(cvPageHeading($response->getContent()))->toBe($heading);
    $response->assertSee('<meta name="robots" content="index, follow">', false);
    expect(cvPageCanonical($response->getContent()))->toEndWith($uri);
    expect($response->headers->getCookies())->toBeEmpty();
})->with([
    ['/cv', 'Get a CV that gets you interviewed.'],
    ['/cv/builder', 'Build your CV for free, step by step.'],
    ['/talent', 'Be found by employers. On your terms.'],
    ['/talent/register', 'Register your CV. Stay in control.'],
]);

it('keeps the order status page out of the index and its canonical free of the token', function () {
    $response = $this->get('/cv/order/secret-token-123')->assertOk();

    expect(cvPageHeading($response->getContent()))->toBe('Your CV order');
    $response->assertSee('<meta name="robots" content="noindex, nofollow">', false)
        ->assertSee('x-data="cvOrderStatus"', false);

    expect(cvPageCanonical($response->getContent()))->toEndWith('/cv/order');
    expect($response->getContent())->not->toContain('secret-token-123');
});

it('sells only the packages the checkout charges for, at the configured prices', function () {
    config(['monetization.cv_packages' => ['starter' => 1200, 'professional' => 2150]]);

    $this->get('/cv')->assertOk()
        ->assertSee('x-data="cvOrderForm(', false)
        ->assertSee('$12')
        ->assertSee('$21.50')
        ->assertSee('Choose Starter')
        ->assertSee('Choose Professional')
        ->assertDontSee('Choose Executive');
});

it('puts the CV writing answers in the page for search engines', function () {
    $this->get('/cv')->assertOk()
        ->assertSee('Is the CV builder really free?')
        ->assertSee('Applicant Tracking Systems scan and rank CVs before a person sees them.');
});

it('renders the builder with the free templates and every step in the page', function () {
    $response = $this->get('/cv/builder')->assertOk();

    $response->assertSee('x-data="cvBuilder(', false)
        ->assertSee('ats-classic', false)
        ->assertSee('ATS Modern')
        ->assertSee('ATS Minimal')
        ->assertSeeInOrder(['Contact details', 'Professional summary', 'Work experience', 'Education', 'Template &amp; download'], false)
        ->assertSee('Do I need an account?');
});

it('offers the fixed job categories as industries on the registration form', function () {
    $response = $this->get('/talent/register')->assertOk();

    $response->assertSee('x-data="candidateRegistration(', false);
    foreach (CategoryTaxonomy::names() as $name) {
        $response->assertSee('<option value="'.e($name).'">', false);
    }
    $response->assertSee('href="/terms"', false)->assertSee('href="/privacy"', false);
});

it('prints none of its own template code on the CV builder', function () {
    $html = $this->get('/cv/builder')->assertOk()->getContent();

    expect(ltrim($html))->toStartWith('<!DOCTYPE html>')
        ->and($html)->not->toContain('@endphp')
        ->not->toContain('$cheapest')
        ->not->toContain('rtrim(');

    // The view ends where its content section ends.
    expect(rtrim(file_get_contents(resource_path('views/pages/cv/builder.blade.php'))))->toEndWith('@endsection');
});
