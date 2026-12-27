<?php

use App\Domains\Candidate\Models\CandidateProfile;
use App\Domains\Candidate\Models\Cv;
use App\Domains\Candidate\Models\CvSection;
use App\Domains\Candidate\Models\CvTemplate;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

it('downloads a CV as a real PDF for each ATS template', function (string $key) {
    $user = User::factory()->candidate()->create();
    CandidateProfile::factory()->for($user)->create(['contact_name' => 'Tendai Moyo']);
    Sanctum::actingAs($user);

    $templateId = CvTemplate::where('key', $key)->value('id');
    $cv = Cv::factory()->for($user)->create(['cv_template_id' => $templateId]);
    CvSection::factory()->for($cv)->experience()->create();

    $response = $this->get("/api/candidate/cvs/{$cv->id}/download");

    $response->assertOk();
    expect($response->headers->get('content-type'))->toContain('application/pdf');
    expect($response->getContent())->toStartWith('%PDF');
})->with(['ats-classic', 'ats-modern', 'ats-minimal']);

it('will not let a candidate download another candidate CV', function () {
    $owner = User::factory()->candidate()->create();
    $cv = Cv::factory()->for($owner)->create();

    Sanctum::actingAs(User::factory()->candidate()->create());

    $this->get("/api/candidate/cvs/{$cv->id}/download")->assertNotFound();
});

/*
| Free CVs carry a small line at the foot of each page; paying for a CV writing
| package takes it off.
*/

function paidCvOrder(string $email, string $status = 'paid'): void
{
    App\Domains\Monetization\Models\CvOrder::create([
        'public_token' => Illuminate\Support\Str::random(40), 'name' => 'Tendai Moyo', 'email' => $email,
        'package' => 'starter', 'amount' => 1000, 'currency' => 'USD', 'payment_method' => 'ecocash',
        'status' => $status, 'paid_at' => $status === 'paid' ? now() : null,
    ]);
}

it('marks the PDF of a free CV and tells the builder so', function () {
    config(['seo.frontend_url' => 'https://www.zimbabwejobs.co.zw', 'seo.site.name' => 'Zimbabwe Jobs']);
    $user = User::factory()->candidate()->create();
    Sanctum::actingAs($user);
    $cv = Cv::factory()->for($user)->create();

    $line = 'Created with the free Zimbabwe Jobs CV builder · zimbabwejobs.co.zw';
    expect(App\Domains\Candidate\Support\CvWatermark::appliesTo($user))->toBeTrue()
        ->and(App\Domains\Candidate\Support\CvWatermark::text())->toBe($line);

    $this->getJson("/api/candidate/cvs/{$cv->id}")->assertOk()->assertJsonPath('data.watermarked', true);

    $html = view('cv.ats-classic', [
        'cv' => $cv, 'profile' => null, 'sections' => collect(), 'identity' => ['name' => 'Tendai Moyo'],
        'watermark' => $line,
    ])->render();
    expect($html)->toContain($line)->toContain('position: fixed');
});

it('gives clean PDFs to someone who paid for a CV writing package', function () {
    $user = User::factory()->candidate()->create(['email' => 'Tendai@Example.test']);
    Sanctum::actingAs($user);
    $cv = Cv::factory()->for($user)->create();

    // An unpaid order changes nothing.
    paidCvOrder('tendai@example.test', 'pending');
    expect(App\Domains\Candidate\Support\CvWatermark::appliesTo($user))->toBeTrue();

    paidCvOrder('tendai@example.test');
    expect(App\Domains\Candidate\Support\CvWatermark::appliesTo($user))->toBeFalse();
    $this->getJson("/api/candidate/cvs/{$cv->id}")->assertOk()->assertJsonPath('data.watermarked', false);
    $this->get("/api/candidate/cvs/{$cv->id}/download")->assertOk();

    $html = view('cv.ats-classic', [
        'cv' => $cv, 'profile' => null, 'sections' => collect(), 'identity' => ['name' => 'Tendai Moyo'], 'watermark' => null,
    ])->render();
    expect($html)->not->toContain('position: fixed');
});

it('can switch the line off for everyone', function () {
    config(['site.cv.watermark' => false]);

    expect(App\Domains\Candidate\Support\CvWatermark::appliesTo(User::factory()->candidate()->create()))->toBeFalse();
});
