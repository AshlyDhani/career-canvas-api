<?php

use App\Domains\Admin\Models\Promotion;
use App\Domains\Admin\Services\Promotions;
use App\Domains\Advertising\Models\AdCampaign;
use App\Domains\Advertising\Models\AdCampaignDay;
use App\Domains\Advertising\Models\AdPackage;
use App\Domains\Advertising\Services\CampaignReport;
use App\Domains\Advertising\Services\CampaignReview;
use App\Domains\Advertising\Services\CampaignSettlement;
use App\Domains\Advertising\Services\CampaignStats;
use App\Domains\Advertising\Services\MediaKit;
use App\Domains\Advertising\Support\CreativeSpec;
use App\Domains\Advertising\Support\StarterPackages;
use App\Domains\Monetization\Services\PaynowGateway;
use App\Domains\Shared\Enums\Role;
use App\Filament\Advertiser\Resources\CampaignResource\Pages\ViewCampaign;
use App\Filament\Advertiser\Support\CampaignUi;
use App\Filament\Advertiser\Widgets\PerformanceStats;
use App\Filament\Pages\ManageMediaKit;
use App\Filament\Resources\AdCampaignResource\Pages\ListAdCampaigns;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;

/*
| Client advertising: the /advertise page, booking with artwork and payment
| (/api/partner-bookings), how a paid and approved booking becomes a booked
| promotion on the site, the daily figures, the PDF report, and the panels
| (/advertiser for the client, Sales in /admin for the office).
*/

beforeEach(function () {
    config([
        'services.paynow.accounts.USD' => ['id' => '1001', 'key' => 'test-key'],
        'seo.frontend_url' => 'https://site.test',
        'site.page_cache_ttl' => 0,
        'advertising.notify_email' => 'sales@example.test',
    ]);

    Storage::fake('public');
    StarterPackages::install();
    $this->withoutVite();
});

/** A Paynow-signed urlencoded body, exactly as the gateway would send it. */
function advertPaynowBody(array $fields): string
{
    $fields['hash'] = app(PaynowGateway::class)->hash($fields, 'test-key');

    return http_build_query($fields);
}

/** What the booking form posts for a sidebar box, paid by bank transfer unless told otherwise. */
function advertForm(array $over = []): array
{
    return $over + [
        'package' => 'sidebar-box',
        'days' => 7,
        'company' => 'Acme College',
        'contact_name' => 'Rudo Moyo',
        'email' => 'rudo@acme.test',
        'password' => 'a-long-password',
        'target_url' => 'https://acme.test/enrol',
        'image' => UploadedFile::fake()->image('box.png', 300, 250),
        'method' => 'transfer',
        'terms' => '1',
    ];
}

/** A booking made through the API, by bank transfer so no gateway is involved. */
function advertBooked(array $over = []): AdCampaign
{
    test()->post('/api/partner-bookings', advertForm($over), ['Accept' => 'application/json'])->assertCreated();

    return AdCampaign::query()->latest('id')->firstOrFail();
}

function advertAdmin(): User
{
    return User::factory()->admin()->create();
}

/* ---------------- the page ---------------- */

it('shows the formats, every price, the artwork sizes and the rules', function () {
    $html = $this->get('/advertise')->assertOk()->getContent();

    expect($html)
        ->toContain('Top banner')->toContain('Sidebar box')->toContain('Sponsored card')
        ->toContain('$120')->toContain('$25')->toContain('$150')
        ->toContain('728 x 90 px')->toContain('300 x 250 px')
        ->toContain('Advertising rules')
        ->toContain('partnerBooking(')
        ->toContain('FAQPage')
        // The long dash (U+2014) is never used in the site's copy.
        ->not->toContain("\u{2014}");
});

it('reads its prices from the packages, and drops a package taken off sale', function () {
    AdPackage::where('code', 'sidebar-box')->first()->update(['prices' => [7 => 3300, 30 => 9900]]);
    AdPackage::where('code', 'sponsored-card')->first()->update(['is_active' => false]);

    expect($this->get('/advertise')->assertOk()->getContent())
        ->toContain('$33')->toContain('$99')
        ->not->toContain('Book Sponsored card');
});

it('says a package is fully booked once its places are taken', function () {
    AdPackage::where('code', 'sidebar-box')->first()->update(['slots' => 1]);
    app(CampaignSettlement::class)->markPaid(advertBooked());

    expect($this->get('/advertise')->assertOk()->getContent())->toContain('Fully booked');

    $this->post('/api/partner-bookings', advertForm(['email' => 'other@acme.test']), ['Accept' => 'application/json'])
        ->assertStatus(422)->assertJsonPath('error.details.package.0', fn (string $message) => str_contains($message, 'fully booked'));
});

it('still opens with nothing on sale', function () {
    AdPackage::query()->update(['is_active' => false]);

    $this->get('/advertise')->assertOk()->assertSee('Bookings open again soon')->assertDontSee('partnerBooking(', false);
});

it('lists the page in the sitemap and serves the booking page without indexing it', function () {
    expect($this->get('/sitemap-pages.xml')->assertOk()->getContent())->toContain('/advertise');

    $this->get('/advertise/booking/anything')->assertOk()->assertSee('noindex', false)->assertSee('partnerBookingStatus(', false);
});

/* ---------------- booking ---------------- */

it('books a banner: makes the account, stores the artwork, charges the package price', function () {
    Http::fake(['*initiatetransaction' => Http::response(advertPaynowBody([
        'status' => 'Ok', 'browserurl' => 'https://paynow.test/pay/1', 'pollurl' => 'https://paynow.test/poll/1',
    ]))]);

    $res = $this->post('/api/partner-bookings', advertForm(['method' => 'web', 'amount' => 1]), ['Accept' => 'application/json'])->assertCreated();

    $campaign = AdCampaign::firstOrFail();
    $user = User::where('email', 'rudo@acme.test')->firstOrFail();

    expect($res->json('data.redirect'))->toBe('https://paynow.test/pay/1')
        ->and($res->json('data.token'))->toBe($campaign->public_token)
        ->and($res->json('data.session.token'))->toBeString()
        ->and($res->json('data.session.user.role'))->toBe('advertiser')
        ->and($user->role)->toBe(Role::Advertiser)
        ->and($campaign->user_id)->toBe($user->id)
        ->and($campaign->amount)->toBe(2500)
        ->and($campaign->days)->toBe(7)
        ->and($campaign->state())->toBe(AdCampaign::AWAITING_PAYMENT)
        ->and($campaign->image_width)->toBe(300)
        ->and($campaign->image_path)->toStartWith('storage/partners/')
        ->and($campaign->promotion_id)->toBeNull();

    Storage::disk('public')->assertExists(str_replace('storage/', '', $campaign->image_path));
    Http::assertSent(fn ($r) => $r['amount'] === '25.00' && $r['returnurl'] === 'https://site.test/advertise/booking/'.$campaign->public_token);
});

it('starts a mobile money payment and insists on a number for it', function () {
    Http::fake(['*remotetransaction' => Http::response(advertPaynowBody([
        'status' => 'Ok', 'instructions' => 'Dial *151#', 'pollurl' => 'https://paynow.test/poll/2',
    ]))]);

    $this->post('/api/partner-bookings', advertForm(['method' => 'ecocash']), ['Accept' => 'application/json'])
        ->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['pay_phone']]]);
    expect(AdCampaign::count())->toBe(0)->and(User::count())->toBe(0);

    $this->post('/api/partner-bookings', advertForm(['method' => 'ecocash', 'pay_phone' => '+263 77 123 4567']), ['Accept' => 'application/json'])
        ->assertCreated()->assertJsonPath('data.instructions', 'Dial *151#');
});

it('keeps the booking when the payment cannot be started, so it can be paid later', function () {
    Http::fake(['*initiatetransaction' => Http::response('', 500)]);

    $res = $this->post('/api/partner-bookings', advertForm(['method' => 'web']), ['Accept' => 'application/json'])->assertCreated();

    expect($res->json('data.payment_error'))->toBeString()
        ->and(AdCampaign::first()->payment_status)->toBe(AdCampaign::PAY_FAILED);

    $this->getJson('/api/partner-bookings/'.$res->json('data.token'))->assertOk()->assertJsonPath('data.can_pay', true);
});

it('books by bank transfer without calling the gateway, and shows the bank details', function () {
    Http::fake();
    app(MediaKit::class)->save(['payment_details' => "Acme Bank\nAccount 123"]);

    $campaign = advertBooked();

    Http::assertNothingSent();
    $this->getJson('/api/partner-bookings/'.$campaign->public_token)->assertOk()
        ->assertJsonPath('data.state', 'awaiting_payment')
        ->assertJsonPath('data.method', 'transfer')
        ->assertJsonPath('data.transfer_details', "Acme Bank\nAccount 123");
});

it('refuses artwork of the wrong size before it makes anything', function () {
    $this->post('/api/partner-bookings', advertForm(['image' => UploadedFile::fake()->image('square.png', 400, 400)]), ['Accept' => 'application/json'])
        ->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['image']]]);

    $this->post('/api/partner-bookings', advertForm(['image' => null]), ['Accept' => 'application/json'])
        ->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['image']]]);

    expect(AdCampaign::count())->toBe(0)->and(User::count())->toBe(0)
        ->and(Storage::disk('public')->allFiles())->toBe([]);
});

it('takes a sharper copy of the same shape', function () {
    expect(advertBooked(['image' => UploadedFile::fake()->image('box@2x.png', 600, 500)])->image_width)->toBe(600);

    $rule = CreativeSpec::for('image', 'leaderboard')['images']['image'];
    expect(CreativeSpec::problem($rule, 1456, 180))->toBeNull()
        ->and(CreativeSpec::problem($rule, 728, 120))->toBeString()
        ->and(CreativeSpec::problem($rule, 3000, 371))->toBeString();
});

it('needs both artworks for the top banner', function () {
    $form = advertForm(['package' => 'top-banner', 'image' => UploadedFile::fake()->image('wide.png', 728, 90)]);

    $this->post('/api/partner-bookings', $form, ['Accept' => 'application/json'])
        ->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['narrow_image']]]);

    $campaign = advertBooked(['package' => 'top-banner', 'image' => UploadedFile::fake()->image('wide.png', 728, 90), 'narrow_image' => UploadedFile::fake()->image('box.png', 300, 250)]);
    expect($campaign->amount)->toBe(4000)->and($campaign->narrow_image_path)->toStartWith('storage/partners/');
});

it('books a sponsored card from words alone', function () {
    $this->post('/api/partner-bookings', advertForm(['package' => 'sponsored-card', 'image' => null]), ['Accept' => 'application/json'])
        ->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['headline']]]);

    $campaign = advertBooked(['package' => 'sponsored-card', 'image' => null, 'headline' => 'Study accounting part time', 'body' => 'Evening classes in Harare.', 'cta' => 'Enrol']);

    app(CampaignSettlement::class)->markPaid($campaign);
    app(CampaignReview::class)->approve($campaign->refresh(), advertAdmin());

    $promotion = $campaign->refresh()->promotion;
    expect($promotion->kind)->toBe(Promotion::KIND_CARD)
        ->and($promotion->headline)->toBe('Study accounting part time')
        ->and($promotion->cta)->toBe('Enrol')
        ->and($promotion->shapes)->toBe(['native']);
});

it('asks for the password of an email that already has an account', function () {
    $employer = User::factory()->employer()->create(['email' => 'rudo@acme.test', 'password' => 'the-real-password']);

    $this->post('/api/partner-bookings', advertForm(['password' => 'a-wrong-password']), ['Accept' => 'application/json'])
        ->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['password']]]);
    expect(AdCampaign::count())->toBe(0);

    $campaign = advertBooked(['password' => 'the-real-password']);

    // Booked under the same account, which stays what it was.
    expect($campaign->user_id)->toBe($employer->id)->and($employer->fresh()->role)->toBe(Role::Employer)->and(User::count())->toBe(1);
});

it('books for whoever is signed in, with no email or password', function () {
    $user = User::factory()->employer()->create();
    Sanctum::actingAs($user);

    $form = advertForm();
    unset($form['email'], $form['password']);

    $res = $this->post('/api/partner-bookings', $form, ['Accept' => 'application/json'])->assertCreated();

    expect($res->json('data.session'))->toBeNull()
        ->and(AdCampaign::first()->user_id)->toBe($user->id)
        ->and(AdCampaign::first()->email)->toBe($user->email);
});

it('refuses a length the package does not sell, a start date in the past and a booking without the rules ticked', function (array $over, string $field) {
    $this->post('/api/partner-bookings', advertForm($over), ['Accept' => 'application/json'])
        ->assertStatus(422)->assertJsonStructure(['error' => ['details' => [$field]]]);

    expect(AdCampaign::count())->toBe(0);
})->with([
    'unsold length' => [['days' => 10], 'package'],
    'unknown package' => [['package' => 'nope'], 'package'],
    'past start' => [['start_date' => '2020-01-01'], 'start_date'],
    'rules not accepted' => [['terms' => ''], 'terms'],
    'not a web address' => [['target_url' => 'acme'], 'target_url'],
]);

/* ---------------- payment, review and the live advert ---------------- */

it('goes live only once it is both paid and approved, in either order', function (string $first) {
    $campaign = advertBooked();
    $admin = advertAdmin();

    $pay = function () use ($campaign) {
        $fields = ['reference' => $campaign->reference(), 'paynowreference' => 'PN1', 'amount' => '25.00', 'status' => 'Paid'];
        $fields['hash'] = app(PaynowGateway::class)->hash($fields, 'test-key');
        $this->post("/api/partner-bookings/{$campaign->public_token}/paynow-callback", $fields)->assertOk();
    };
    $approve = fn () => app(CampaignReview::class)->approve($campaign->refresh(), $admin);

    $first === 'paid' ? $pay() : $approve();

    expect($campaign->refresh()->promotion_id)->toBeNull()
        ->and($campaign->state())->toBe($first === 'paid' ? AdCampaign::IN_REVIEW : AdCampaign::AWAITING_PAYMENT);

    $first === 'paid' ? $approve() : $pay();

    $campaign->refresh();
    $promotion = $campaign->promotion;

    expect($campaign->state())->toBe(AdCampaign::LIVE)
        ->and($campaign->paynow_reference)->toBe('PN1')
        ->and((int) round($campaign->starts_at->diffInDays($campaign->ends_at)))->toBe(7)
        ->and($promotion->is_booked)->toBeTrue()
        ->and($promotion->is_active)->toBeTrue()
        ->and($promotion->partner)->toBe('Acme College')
        ->and($promotion->target_url)->toBe('https://acme.test/enrol')
        ->and($promotion->shapes)->toBe(['sidebar'])
        ->and($promotion->image_path)->toBe($campaign->image_path)
        ->and($promotion->ends_at->equalTo($campaign->ends_at))->toBeTrue();

    // The site's own picker now gives it the sidebar.
    request()->attributes->remove('promotions.used');
    expect(app(Promotions::class)->choose('jobs_sidebar', 'sidebar')?->id)->toBe($promotion->id);
})->with(['paid', 'approved']);

it('rejects a callback that Paynow did not sign', function () {
    $campaign = advertBooked();

    $this->post("/api/partner-bookings/{$campaign->public_token}/paynow-callback", ['status' => 'Paid', 'hash' => 'BAD'])->assertStatus(400);

    expect($campaign->fresh()->isPaid())->toBeFalse();
});

it('holds the start for the date the client asked for', function () {
    $start = now(CampaignStats::zone())->addDays(10)->toDateString();
    $campaign = advertBooked(['start_date' => $start]);

    app(CampaignSettlement::class)->markPaid($campaign);
    app(CampaignReview::class)->approve($campaign->refresh(), advertAdmin());

    $campaign->refresh();
    expect($campaign->state())->toBe(AdCampaign::SCHEDULED)
        ->and($campaign->starts_at->isFuture())->toBeTrue()
        ->and($campaign->promotion->starts_at->equalTo($campaign->starts_at))->toBeTrue();
});

it('sends an advert back, takes new artwork from the client and reviews it again', function () {
    $campaign = advertBooked();
    $admin = advertAdmin();
    app(CampaignSettlement::class)->markPaid($campaign);

    app(CampaignReview::class)->reject($campaign->refresh(), $admin, 'The wording is too small to read.');

    $this->getJson('/api/partner-bookings/'.$campaign->public_token)->assertOk()
        ->assertJsonPath('data.state', 'changes_needed')
        ->assertJsonPath('data.review_note', 'The wording is too small to read.');

    $old = $campaign->refresh()->image_path;
    $this->actingAs($campaign->user);

    // The wrong size is turned away and the booking stays as it was.
    expect(CampaignUi::saveArtwork($campaign, ['image' => UploadedFile::fake()->image('wide.png', 728, 90)]))->toBeFalse()
        ->and($campaign->refresh()->state())->toBe(AdCampaign::CHANGES_NEEDED);

    // Through the panel's own "Replace artwork" form, as the client does it.
    Filament::setCurrentPanel(Filament::getPanel('advertiser'));
    Livewire::test(ViewCampaign::class, ['record' => $campaign->getRouteKey()])
        ->callAction('artwork', data: ['image' => [UploadedFile::fake()->image('better.png', 300, 250)]])
        ->assertHasNoActionErrors();

    $campaign->refresh();
    expect($campaign->state())->toBe(AdCampaign::IN_REVIEW)
        ->and($campaign->review_note)->toBeNull()
        ->and($campaign->image_path)->not->toBe($old);
    Storage::disk('public')->assertMissing(str_replace('storage/', '', $old));

    // Once approved the client can no longer swap it alone.
    app(CampaignReview::class)->approve($campaign, $admin);
    expect($campaign->refresh()->canReplaceArtwork())->toBeFalse();
});

it('takes a cancelled advert off the site', function () {
    $campaign = advertBooked();
    $admin = advertAdmin();
    app(CampaignSettlement::class)->markPaid($campaign);
    app(CampaignReview::class)->approve($campaign->refresh(), $admin);

    app(CampaignReview::class)->cancel($campaign->refresh(), $admin, 'Client asked');

    expect($campaign->refresh()->state())->toBe(AdCampaign::CANCELLED)
        ->and($campaign->promotion->is_active)->toBeFalse();

    $this->postJson("/api/partner-bookings/{$campaign->public_token}/pay", ['method' => 'transfer'])->assertStatus(409);
});

it('does not take a payment for a booking that is already paid', function () {
    $campaign = advertBooked();
    app(CampaignSettlement::class)->markPaid($campaign);

    $this->postJson("/api/partner-bookings/{$campaign->public_token}/pay", ['method' => 'transfer'])->assertStatus(409);
    $this->getJson('/api/partner-bookings/unknown-token')->assertNotFound();
});

/* ---------------- figures and the report ---------------- */

it('books each day what the advert gained since the last count', function () {
    $campaign = advertBooked();
    app(CampaignSettlement::class)->markPaid($campaign);
    app(CampaignReview::class)->approve($campaign->refresh(), advertAdmin());
    $campaign->refresh();
    $stats = app(CampaignStats::class);

    $campaign->promotion->forceFill(['views' => 120, 'clicks' => 3])->save();
    $stats->sync($campaign);
    $campaign->promotion->forceFill(['views' => 200, 'clicks' => 5])->save();
    $stats->sync($campaign->refresh());
    $stats->sync($campaign->refresh()); // nothing new: nothing added

    $campaign->refresh();
    $today = AdCampaignDay::where('ad_campaign_id', $campaign->id)->get();

    expect($campaign->views)->toBe(200)->and($campaign->clicks)->toBe(5)->and($campaign->ctr())->toBe(2.5)
        ->and($today)->toHaveCount(1)
        ->and($today[0]->day)->toBe(CampaignStats::today())
        ->and($today[0]->views)->toBe(200)->and($today[0]->clicks)->toBe(5);

    $this->artisan('advertising:sync')->assertSuccessful();
});

it('makes the PDF report, with and without figures', function () {
    $campaign = advertBooked();
    $report = app(CampaignReport::class);

    expect($report->render($campaign)->output())->toStartWith('%PDF');

    app(CampaignSettlement::class)->markPaid($campaign);
    app(CampaignReview::class)->approve($campaign->refresh(), advertAdmin());
    $campaign->refresh()->promotion->forceFill(['views' => 900, 'clicks' => 12])->save();

    $data = $report->data($campaign);

    expect($report->render($campaign)->output())->toStartWith('%PDF')
        ->and($report->filename($campaign))->toEndWith('.pdf')->toContain('acme-college')
        ->and($data['dayOfRun'])->toBe(1)
        ->and(array_sum(array_column($data['series'], 'views')))->toBe(900)
        ->and($data['charts'][0]['columns']['max'])->toBe(900)
        ->and($data['charts'][1]['columns']['max'])->toBe(12);
});

/* ---------------- the panels ---------------- */

it('gives each advertiser a dashboard of their own adverts only', function () {
    $mine = advertBooked();
    $theirs = advertBooked(['email' => 'other@else.test', 'company' => 'Someone Else Ltd']);

    $this->get('/advertiser')->assertRedirect('/advertiser/login');

    $this->actingAs($mine->user);

    $this->get('/advertiser')->assertOk()->assertSee('Advertising dashboard');
    $this->get('/advertiser/adverts')->assertOk()->assertSee('Acme College')->assertDontSee('Someone Else Ltd');
    $this->get('/advertiser/adverts/'.$mine->id)->assertOk()->assertSee('Pay now')->assertDontSee('Download report');
    $this->get('/advertiser/adverts/'.$theirs->id)->assertNotFound();

    // The report is there from the day the advert goes live.
    app(CampaignSettlement::class)->markPaid($mine);
    app(CampaignReview::class)->approve($mine->refresh(), advertAdmin());
    $this->actingAs($mine->user);
    $this->get('/advertiser/adverts/'.$mine->id)->assertOk()->assertSee('Download report')->assertDontSee('Pay now');

    Livewire::test(PerformanceStats::class)->assertOk()->assertSee('Impressions');

    // An advertiser has no business in the office panel.
    $this->get('/admin')->assertForbidden();
});

it('lets an employer open the advertiser panel too', function () {
    $this->actingAs(User::factory()->employer()->create());

    $this->get('/advertiser')->assertOk();
});

it('gives the office the bookings, the packages and the audience figures', function () {
    $campaign = advertBooked();
    $this->actingAs(advertAdmin());

    $this->get('/admin/advert-bookings')->assertOk()->assertSee('Acme College');
    $this->get('/admin/advert-packages')->assertOk()->assertSee('Top banner');
    $this->get('/admin/advert-packages/'.AdPackage::first()->id.'/edit')->assertOk();
    $this->get(ManageMediaKit::getUrl())->assertOk()->assertSee('Audience figures');

    Livewire::test(ListAdCampaigns::class)->assertOk()->assertCanSeeTableRecords([$campaign]);
});

it('shows only the audience figures it has, and the ones the office typed', function () {
    expect(collect(app(MediaKit::class)->figures())->pluck('label')->all())->not->toContain('Visitors a month');

    app(MediaKit::class)->save(['monthly_visitors' => 48200, 'mobile_share' => 81, 'audience_note' => 'Mostly Harare and Bulawayo.']);

    expect(collect(app(MediaKit::class)->figures())->pluck('value', 'label')->all())
        ->toMatchArray(['Visitors a month' => '48.2K', 'Read on a phone' => '81%']);

    $this->get('/advertise')->assertOk()->assertSee('48.2K')->assertSee('Mostly Harare and Bulawayo.');
});
