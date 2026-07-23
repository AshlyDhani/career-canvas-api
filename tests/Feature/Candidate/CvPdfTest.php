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
