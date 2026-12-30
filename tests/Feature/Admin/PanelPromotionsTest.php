<?php

use App\Domains\Admin\Models\Promotion;
use App\Domains\Admin\Services\AdPositions;
use App\Domains\Admin\Services\Promotions;
use App\Domains\Admin\Services\SiteSettings;
use App\Domains\Admin\Support\StarterPromotions;
use App\Filament\Pages\ManageAds;
use App\Filament\Resources\PromotionResource;
use App\Filament\Resources\PromotionResource\Pages\CreatePromotion;
use App\Filament\Resources\PromotionResource\Pages\EditPromotion;
use App\Filament\Resources\PromotionResource\Pages\ListPromotions;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;

require_once __DIR__.'/PanelHelpers.php';

/*
| Partner promotions (/admin/promotions): our own, affiliate and client
| banners, cards and widgets that share the ad positions with AdSense. Where a
| banner goes by its size, what the picker chooses and how a page mixes topics,
| what the public pages print, the view and click counters, and the admin
| screens.
*/

beforeEach(function () {
    // Known defaults, whatever the local .env says, and no page cache in the way.
    config([
        'site.page_cache_ttl' => 0,
        'site.ads.enabled' => true,
        'site.ads.partner_share' => 100,
        'site.head_code' => null,
        'site.body_code' => null,
        'site.scholarships_url' => 'https://scholarships.example/',
        'site.adsense.publisher_id' => 'pub-1111111111111111',
        'site.adsense.slots' => ['leaderboard' => '1000000001', 'sidebar' => '1000000002', 'native' => null],
    ]);
});

/** A fresh request, as far as the picker's "already on this page" memory goes. */
function newPage(?string $hub = null, ?string $category = null): Promotions
{
    request()->attributes->remove('promotions.used');
    request()->attributes->remove('promotions.context');

    $promotions = app(Promotions::class);
    if ($hub !== null || $category !== null) {
        $promotions->context($hub, $category);
    }

    return $promotions;
}

it('leaves every position to AdSense while there are no promotions', function () {
    expect(newPage()->choose('home_top', 'leaderboard'))->toBeNull();

    expect($this->get('/')->assertOk()->getContent())
        ->toContain('data-ad-slot="1000000001"')
        ->not->toContain('data-partner-slot')
        ->not->toContain('data-slot-pair');
});

it('gives a shared position to a partner for the set share of views', function () {
    $promotion = Promotion::factory()->create();

    config(['site.ads.partner_share' => 100]);
    expect(newPage()->choose('home_top', 'leaderboard')?->id)->toBe($promotion->id);

    // AdSense's turn: it has the position, and the promotion stands in until Google's ad loads.
    config(['site.ads.partner_share' => 0]);
    expect(newPage()->choose('home_top', 'leaderboard'))->toBeNull();

    $slot = newPage()->fill('home_top', 'leaderboard');
    expect($slot['adsense'])->toBeTrue()
        ->and($slot['promotion']?->id)->toBe($promotion->id);

    // With no AdSense unit to fall back on, the partner has the position whatever the share.
    config(['site.adsense.slots' => ['leaderboard' => null, 'sidebar' => null, 'native' => null]]);
    expect(newPage()->choose('home_top', 'leaderboard')?->id)->toBe($promotion->id);
});

it('follows what each position is set to take', function () {
    $promotion = Promotion::factory()->create();

    app(AdPositions::class)->save([
        'home_top' => ['on' => true, 'show' => AdPositions::SHOW_ADSENSE],
        'jobs_top' => ['on' => true, 'show' => AdPositions::SHOW_PARTNERS],
        'home_bottom' => ['on' => false, 'show' => AdPositions::SHOW_BOTH],
    ]);
    config(['site.ads.partner_share' => 0]);

    $positions = app(AdPositions::class);

    expect(newPage()->choose('home_top', 'leaderboard'))->toBeNull()
        ->and($positions->unit('home_top', 'leaderboard'))->not->toBeNull()
        // AdSense only: nothing of ours goes there, not even as a stand-in.
        ->and(newPage()->fill('home_top', 'leaderboard'))->toBe(['promotion' => null, 'adsense' => true, 'rotation' => []])
        // Partners only: the share does not apply, and AdSense never shows there.
        ->and(newPage()->choose('jobs_top', 'leaderboard')?->id)->toBe($promotion->id)
        ->and($positions->unit('jobs_top', 'leaderboard'))->toBeNull()
        // Off is off for both.
        ->and(newPage()->fill('home_bottom', 'leaderboard'))->toBe(['promotion' => null, 'adsense' => false, 'rotation' => []])
        ->and($positions->unit('home_bottom', 'leaderboard'))->toBeNull();

    // The site-wide switch removes partners too.
    config(['site.ads.enabled' => false]);
    expect(newPage()->choose('jobs_top', 'leaderboard'))->toBeNull();
});

it('only shows a promotion where its shape, position and audience fit', function () {
    $wide = Promotion::factory()->image()->create(['shapes' => ['leaderboard']]);
    $pinned = Promotion::factory()->create(['positions' => ['job_sidebar']]);
    $tech = Promotion::factory()->create(['shapes' => ['native'], 'hubs' => ['remote'], 'categories' => ['technology']]);

    $ids = fn (?string $position, string $shape, ?string $hub = null, ?string $category = null) => app(Promotions::class)->live()
        ->filter(fn (Promotion $promotion) => $promotion->fits($position, $shape, $hub, $category))->pluck('id')->all();

    expect($ids('home_top', 'leaderboard'))->toBe([$wide->id])
        ->and($ids('job_sidebar', 'sidebar'))->toBe([$pinned->id])
        ->and($ids('jobs_sidebar', 'sidebar'))->toBe([])
        // An audience matches on the hub or on the category; a page about neither does not match.
        ->and($ids('jobs_feed', 'native'))->toBe([])
        ->and($ids('jobs_feed', 'native', 'zimbabwe', 'mining'))->toBe([])
        ->and($ids('jobs_feed', 'native', 'remote', 'mining'))->toBe([$tech->id])
        ->and($ids('jobs_feed', 'native', 'zimbabwe', 'technology'))->toBe([$tech->id]);

    expect(newPage('zimbabwe', 'technology')->choose('jobs_feed', 'native')?->id)->toBe($tech->id);
});

it('skips promotions that are off, unfinished or outside their dates', function () {
    Promotion::factory()->create(['is_active' => false]);
    Promotion::factory()->create(['headline' => null]);
    Promotion::factory()->image()->create(['image_path' => null]);
    Promotion::factory()->widget()->create(['embed_url' => null]);
    Promotion::factory()->create(['starts_at' => now()->addDay()]);
    Promotion::factory()->create(['ends_at' => now()->subMinute()]);
    $running = Promotion::factory()->create(['starts_at' => now()->subDay(), 'ends_at' => now()->addDay()]);

    expect(app(Promotions::class)->live()->pluck('id')->all())->toBe([$running->id]);
});

it('gives a Trip.com search box its own poster even with no picture on file', function () {
    // As on a database installed before the posters were: by the widget's code, else by its number in the address.
    $byCode = Promotion::factory()->widget()->create(['code' => 'trip-flights', 'image_path' => null, 'narrow_image_path' => null]);
    $byAddress = Promotion::factory()->widget()->create([
        'code' => null, 'image_path' => null, 'narrow_image_path' => null,
        'embed_url' => 'https://www.trip.com/partners/widgets/S746111?Allianceid=1&SID=2',
        'headline' => 'Find a place to stay', 'target_url' => 'https://www.trip.com/hotels/',
    ]);
    $other = Promotion::factory()->widget()->create(['code' => null, 'image_path' => null, 'embed_url' => 'https://example.test/widget']);
    $own = Promotion::factory()->widget()->create(['code' => 'trip-hotels', 'image_path' => 'images/own.jpg', 'narrow_image_path' => null]);

    expect($byCode->imageUrl())->toBe('/images/partners/trip/flights-wide.jpg')
        ->and($byCode->narrowImageUrl())->toBe('/images/partners/trip/flights-box.jpg')
        ->and($byAddress->imageUrl())->toBe('/images/partners/trip/hotels-wide.jpg')
        ->and($byAddress->narrowImageUrl())->toBe('/images/partners/trip/hotels-box.jpg')
        ->and($other->imageUrl())->toBeNull()
        // A picture an admin chose is left as it is, with no second size borrowed.
        ->and($own->imageUrl())->toBe('/images/own.jpg')
        ->and($own->narrowImageUrl())->toBeNull();

    $html = view('partials.promotion', ['promotion' => $byAddress])->render();

    expect($html)->toContain('/images/partners/trip/hotels-box.jpg')
        ->and($html)->not->toContain('absolute left-4 top-4 font-display text-xl');
});

it('places a banner or a widget by its size', function () {
    expect(Promotion::shapesForSize(728, 90))->toBe(['leaderboard', 'native'])
        ->and(Promotion::shapesForSize(970, 90))->toBe(['leaderboard', 'native'])
        ->and(Promotion::shapesForSize(468, 60))->toBe(['leaderboard', 'native'])
        ->and(Promotion::shapesForSize(300, 250))->toBe(['sidebar', 'native'])
        ->and(Promotion::shapesForSize(336, 280))->toBe(['sidebar', 'native'])
        ->and(Promotion::shapesForSize(250, 250))->toBe(['sidebar', 'native'])
        ->and(Promotion::shapesForSize(160, 600))->toBe(['sidebar'])
        // A landscape poster goes anywhere; a square one is a box.
        ->and(Promotion::shapesForSize(800, 419))->toBe(['leaderboard', 'sidebar', 'native'])
        ->and(Promotion::shapesForSize(1280, 720))->toBe(['leaderboard', 'sidebar', 'native'])
        ->and(Promotion::shapesForSize(600, 600))->toBe(['sidebar', 'native']);

    $wide = Promotion::factory()->image()->create();
    $box = Promotion::factory()->image()->create(['image_path' => 'images/partners/interserver/vps-cloud-w300h250.gif', 'width' => 300, 'height' => 250]);
    $both = Promotion::factory()->image()->create(['narrow_image_path' => 'images/partners/interserver/vps-blue-w300h250.gif', 'narrow_width' => 300, 'narrow_height' => 250]);
    $card = Promotion::factory()->create();
    $bar = Promotion::factory()->widget()->create();
    $square = Promotion::factory()->widget()->create(['width' => 364, 'height' => 364]);
    $chosen = Promotion::factory()->image()->create(['shapes' => ['sidebar']]);

    expect($wide->placedIn())->toBe(['leaderboard', 'native'])
        ->and($box->placedIn())->toBe(['sidebar', 'native'])
        // With a second, box-shaped version it fits everywhere.
        ->and($both->placedIn())->toBe(['leaderboard', 'native', 'sidebar'])
        ->and($card->placedIn())->toBe(['leaderboard', 'sidebar', 'native'])
        ->and($bar->placedIn())->toBe(['leaderboard', 'native'])
        ->and($square->placedIn())->toBe(['sidebar', 'native'])
        // An admin's own choice wins over the size.
        ->and($chosen->placedIn())->toBe(['sidebar']);

    expect($wide->fits('home_top', 'leaderboard'))->toBeTrue()
        ->and($wide->fits('job_sidebar', 'sidebar'))->toBeFalse()
        ->and($box->fits('job_sidebar', 'sidebar'))->toBeTrue()
        ->and($box->fits('home_top', 'leaderboard'))->toBeFalse();
});

it('mixes topics down a page and never shows one twice in a row', function () {
    $ours = Promotion::factory()->own()->create(['partner' => 'Unistudy China', 'topic' => 'Scholarships']);
    $unicaf = Promotion::factory()->create(['partner' => 'Unicaf', 'topic' => 'Scholarships']);
    $hosting = Promotion::factory()->create(['partner' => 'InterServer', 'topic' => 'Hosting']);
    $travel = Promotion::factory()->create(['partner' => 'Trip.com', 'topic' => 'Travel']);

    foreach (range(1, 40) as $run) {
        $page = newPage();
        $picks = collect(['home_top', 'home_feed', 'jobs_top', 'home_bottom'])->map(fn (string $position) => $page->choose($position, 'leaderboard'));
        $topics = $picks->map(fn (?Promotion $promotion) => $promotion?->topic)->all();

        // The first three positions are the three topics, in some order.
        expect(collect($topics)->take(3)->sort()->values()->all())->toBe(['Hosting', 'Scholarships', 'Travel']);

        // The fourth is the second scholarship one, unless that would follow
        // the first: then AdSense has the position.
        expect($topics[3])->toBe($topics[2] === 'Scholarships' ? null : 'Scholarships')
            ->and($picks->filter()->pluck('id')->duplicates()->all())->toBe([]);
    }
});

it('never leaves a position empty: a promotion stands in where AdSense has it', function () {
    $first = Promotion::factory()->create(['partner' => 'Unistudy China', 'topic' => 'Scholarships']);
    $second = Promotion::factory()->create(['partner' => 'Unicaf', 'topic' => 'Scholarships']);
    $positions = ['home_top', 'home_feed', 'jobs_top', 'home_bottom'];

    // Every position to partners, but only one topic to show: the first has
    // the position, and rather than run the topic twice in a row or repeat
    // one, the rest go to AdSense with a promotion standing in.
    $page = newPage();
    $slots = collect($positions)->map(fn (string $position) => $page->fill($position, 'leaderboard'));

    expect($slots->pluck('adsense')->all())->toBe([false, true, true, true])
        ->and($slots->every(fn (array $slot) => $slot['promotion'] !== null))->toBeTrue();

    // What stands in is never what the position before showed.
    $ids = $slots->map(fn (array $slot) => $slot['promotion']->id)->all();

    expect($ids[0])->toBeIn([$first->id, $second->id])
        ->and($ids[1])->not->toBe($ids[0])
        ->and($ids[2])->not->toBe($ids[1])
        ->and($ids[3])->not->toBe($ids[2]);

    // AdSense's share of views: it has every position, each with a stand-in.
    config(['site.ads.partner_share' => 0]);

    $page = newPage();
    $slots = collect($positions)->map(fn (string $position) => $page->fill($position, 'leaderboard'));

    expect($slots->pluck('adsense')->all())->toBe([true, true, true, true])
        ->and($slots->every(fn (array $slot) => $slot['promotion'] !== null))->toBeTrue();

    // With no AdSense unit to give a position to, a partner has it: a repeat is better than a gap.
    config(['site.adsense.slots' => ['leaderboard' => null, 'sidebar' => null, 'native' => null]]);

    $page = newPage();
    $picks = collect($positions)->map(fn (string $position) => $page->choose($position, 'leaderboard')?->id);

    expect($picks->filter()->count())->toBe(4)
        ->and($picks->take(2)->sort()->values()->all())->toBe([$first->id, $second->id])
        ->and($picks[2])->not->toBe($picks[1])
        ->and($picks[3])->not->toBe($picks[2]);
});

it('prints the stand-in with the AdSense unit waiting behind it', function () {
    $promotion = Promotion::factory()->create(['headline' => 'Shown until the Google ad loads']);
    config(['site.ads.partner_share' => 0]);

    $html = $this->get('/')->assertOk()->getContent();
    $pairs = substr_count($html, 'data-slot-pair');

    // Every position on the page is AdSense's, and every one has the promotion standing in.
    expect($pairs)->toBeGreaterThan(0)
        ->and(substr_count($html, 'data-partner-slot="'.$promotion->id.'" data-standin'))->toBe($pairs)
        ->and(substr_count($html, 'class="h-0 overflow-hidden" data-unit-box'))->toBe($pairs)
        ->and(substr_count($html, 'class="ad-unit'))->toBe($pairs)
        // A card with no photo is there once in each of its looks, which take turns.
        ->and(substr_count($html, 'Shown until the Google ad loads'))->toBe($pairs * Promotion::LOOKS)
        // The unit behind a stand-in takes its space only once filled: nothing is reserved for it.
        ->and($html)->not->toContain('min-h-[90px]');

    // A position kept for AdSense alone has no stand-in, and keeps its reserved space.
    app(AdPositions::class)->save(['home_top' => ['on' => true, 'show' => AdPositions::SHOW_ADSENSE]]);
    app(AdPositions::class)->forget();

    $html = $this->get('/')->assertOk()->getContent();

    expect(substr_count($html, 'data-slot-pair'))->toBe($pairs - 1)
        ->and(substr_count($html, 'class="ad-unit'))->toBe($pairs)
        ->and($html)->toContain('min-h-[90px]');
});

it('gives a booked client placement its positions outright', function () {
    Promotion::factory()->create(['partner' => 'Unicaf', 'topic' => 'Scholarships', 'weight' => 20]);
    $client = Promotion::factory()->image()->booked()->create(['partner' => 'Client Ltd', 'positions' => ['home_top', 'home_bottom']]);

    // Whatever the share with AdSense, and however heavy the others are.
    config(['site.ads.partner_share' => 0]);

    $page = newPage();

    expect($page->choose('home_top', 'leaderboard')?->id)->toBe($client->id)
        ->and($page->choose('jobs_top', 'leaderboard'))->toBeNull()
        // Booked into named positions, it has every one of them.
        ->and($page->choose('home_bottom', 'leaderboard')?->id)->toBe($client->id);

    // Outside its dates the positions are back to normal.
    $client->update(['ends_at' => now()->subMinute()]);
    expect(newPage()->choose('home_top', 'leaderboard'))->toBeNull();

    // A position set to AdSense only is not for sale.
    $client->update(['ends_at' => null]);
    app(AdPositions::class)->save(['home_top' => ['on' => true, 'show' => AdPositions::SHOW_ADSENSE]]);
    expect(newPage()->choose('home_top', 'leaderboard'))->toBeNull();
});

it('picks by weight, within a topic and between topics', function () {
    $heavy = Promotion::factory()->create(['topic' => 'Scholarships', 'weight' => 19]);
    $light = Promotion::factory()->create(['topic' => 'Scholarships', 'weight' => 1]);

    $picks = collect(range(1, 200))->map(fn () => newPage()->choose('home_top', 'leaderboard')->id)->countBy();

    expect($picks[$heavy->id])->toBeGreaterThan(150)
        ->and($picks[$heavy->id] + ($picks[$light->id] ?? 0))->toBe(200);

    // A topic is as heavy as its heaviest promotion, however many it has.
    foreach (range(1, 6) as $n) {
        Promotion::factory()->create(['topic' => 'Hosting', 'weight' => 1]);
    }

    $topics = collect(range(1, 200))->map(fn () => newPage()->choose('home_top', 'leaderboard')->topic)->countBy();

    expect($topics['Scholarships'])->toBeGreaterThan(150);
});

it('prints an affiliate card as a sponsored link through the click counter', function () {
    $promotion = Promotion::factory()->create([
        'partner' => 'Unicaf',
        'headline' => 'Boost your employability with a UK degree',
        'image_path' => 'images/partners/unicaf/unicaf-6.jpg',
        'width' => 800,
        'height' => 419,
        'cta' => 'Check your scholarship',
        'target_url' => 'https://apply.partner.example/refer?refcode=abc',
    ]);

    $html = $this->get('/')->assertOk()->getContent();

    expect($html)->toContain('data-partner-slot="'.$promotion->id.'"')
        ->toContain('Sponsored')
        ->toContain('href="/go/'.$promotion->id.'" target="_blank" rel="sponsored nofollow noopener"')
        ->toContain('src="/images/partners/unicaf/unicaf-6.jpg"')
        // The shape is given as a ratio and a width, never as an advert's size in attributes.
        ->toContain('style="aspect-ratio: 800 / 419"')
        ->not->toContain('width="800"')
        ->toContain('Boost your employability with a UK degree')
        ->toContain('Check your scholarship')
        // The partner's address is only behind the counter, never in the page.
        ->not->toContain('apply.partner.example')
        // One promotion, so one position has it. Rather than repeat it, the rest
        // go to AdSense, where it only stands in until Google's ad loads.
        ->and(substr_count($html, 'data-partner-slot'))->toBe(2)
        ->and(substr_count($html, 'data-standin'))->toBe(1)
        ->and(substr_count($html, 'class="ad-unit'))->toBe(1);
});

it('prints our own site as a normal link, drawn as a poster', function () {
    $ours = Promotion::factory()->own()->create([
        'partner' => 'Unistudy China',
        'headline' => 'Study abroad on a scholarship',
        'target_url' => 'https://scholarships.example/',
        'image_path' => 'images/partners/unistudy/logo.png',
        'width' => 900,
        'height' => 129,
        'theme' => 'crimson',
    ]);
    $plain = Promotion::factory()->own()->create(['partner' => 'Other Site', 'topic' => 'Other', 'icon' => 'graduation-cap', 'theme' => 'emerald', 'positions' => ['home_bottom']]);

    $html = $this->get('/')->assertOk()->getContent();

    expect($html)
        // Ours is labelled like any other advert, and linked as a normal link, not through the counter.
        ->toContain('Sponsored')
        ->not->toContain('From our network')
        ->toContain('href="https://scholarships.example/" target="_blank" rel="noopener"')
        ->not->toContain('/go/')
        // No photo, so it is drawn as a slim poster: its background, the logo on a white plate, the headline.
        ->toContain('bg-[linear-gradient(135deg,#0b1730_0%,#5a0f2b_50%,#c8102e_100%)]')
        ->toContain('<img src="/images/partners/unistudy/logo.png" alt="Unistudy China" style="aspect-ratio: 300 / 43"')
        ->toContain('font-display text-base font-semibold leading-snug tracking-tight @xl:text-lg">Study abroad on a scholarship</span>')
        // The headline is the advert: the line of text under it is held to one line, two in a narrow position.
        ->toContain('line-clamp-2 text-xs leading-snug text-white/75 @xl:line-clamp-1">Scholarships are available.</span>')
        // With no logo either, the partner's name and an icon take its place.
        ->toContain('data-partner-slot="'.$plain->id.'"')
        ->toContain('bg-[linear-gradient(135deg,#042f2e_0%,#0f766e_55%,#10b981_100%)]')
        ->toContain('Other Site');
});

it('keeps a promotion out of the positions it is kept out of', function () {
    $poster = Promotion::factory()->image()->create(['partner' => 'Unicaf', 'width' => 800, 'height' => 419, 'not_positions' => ['home_top']]);

    expect($poster->fits('home_top', 'leaderboard'))->toBeFalse()
        ->and($poster->fits('jobs_top', 'leaderboard'))->toBeTrue();

    // Never there, however often the page is made: with nothing else to show, AdSense has the position.
    foreach (range(1, 20) as $run) {
        $page = newPage();

        expect($page->fill('home_top', 'leaderboard')['promotion'])->toBeNull()
            ->and($page->fill('jobs_top', 'leaderboard')['promotion']->id)->toBe($poster->id);
    }

    $html = $this->get('/')->assertOk()->getContent();
    $top = strpos($html, 'data-ad-slot="1000000001"');

    expect($top)->not->toBeFalse()
        ->and($top)->toBeLessThan(strpos($html, 'data-partner-slot="'.$poster->id.'"'));
});

it('shows a card with no photo in three looks, which take turns', function () {
    $card = Promotion::factory()->own()->create([
        'partner' => 'Semita Print',
        'headline' => 'Printing, signage and branding in Harare',
        'more_headlines' => ['Business signage and vehicle branding', 'Large format printing, with design support'],
        'body' => null,
        'image_path' => 'images/partners/semitaprint/logo.png',
        'width' => 555,
        'height' => 523,
        'theme' => 'carbon',
    ]);
    $photo = Promotion::factory()->make(['image_path' => 'images/partners/unicaf/unicaf-6.jpg', 'width' => 800, 'height' => 419]);

    expect($card->isSlimPoster())->toBeTrue()
        ->and($photo->isSlimPoster())->toBeFalse()
        ->and(Promotion::factory()->image()->make()->isSlimPoster())->toBeFalse();

    $box = view('partials.promotion-box', ['promotion' => $card, 'rotation' => [$card]])->render();

    // One card, three turns, a different look each: the colours across the strip,
    // a light card with the colours behind the logo, a dark strip with a slanted block.
    expect(substr_count($box, 'data-turn="'.$card->id.'"'))->toBe(3)
        // The words change with the look: each turn says the next headline, the main one first.
        ->and(substr_count($box, 'Printing, signage and branding in Harare'))->toBe(1)
        ->and(substr_count($box, 'Business signage and vehicle branding'))->toBe(1)
        ->and(substr_count($box, 'Large format printing, with design support'))->toBe(1)
        ->and(strpos($box, 'Printing, signage and branding in Harare'))->toBeLessThan(strpos($box, 'Business signage and vehicle branding'))
        ->and(strpos($box, 'Business signage and vehicle branding'))->toBeLessThan(strpos($box, 'Large format printing, with design support'))
        ->and(substr_count($box, 'border border-border bg-surface text-left text-ink'))->toBe(1)
        ->and(substr_count($box, 'rounded-xl text-left text-white bg-ink h-full'))->toBe(1)
        ->and(substr_count($box, 'rounded-xl text-left text-white bg-[linear-gradient(135deg,#0b0d12_0%,#1c2733_50%,#2e86ab_100%)] h-full'))->toBe(1)
        // The light look's button is in the theme's colour.
        ->and($box)->toContain('group-hover:brightness-110 @xl:self-center bg-[#1f6f8f]')
        // Only the first shows; the others wait their turn.
        ->and(substr_count($box, 'aria-hidden="true" inert'))->toBe(2);

    // Two cards of a partner: each has a turn, and the three turns still have three looks.
    $second = Promotion::factory()->own()->create(['partner' => 'Semita Print', 'headline' => 'Branding for your team', 'body' => null]);
    $both = view('partials.promotion-box', ['promotion' => $card, 'rotation' => [$card, $second]])->render();

    expect(substr_count($both, 'data-turn="'.$card->id.'"'))->toBe(2)
        ->and(substr_count($both, 'data-turn="'.$second->id.'"'))->toBe(1)
        // The card that comes round twice says its first two headlines; one with a single headline repeats it.
        ->and(substr_count($both, 'Printing, signage and branding in Harare'))->toBe(1)
        ->and(substr_count($both, 'Business signage and vehicle branding'))->toBe(1)
        ->and($both)->not->toContain('Large format printing, with design support')
        ->and($second->headlines())->toBe(['Branding for your team'])
        ->and($second->headlineFor(2))->toBe('Branding for your team')
        ->and(substr_count($both, 'border border-border bg-surface text-left text-ink'))->toBe(1);

    // With taking turns switched off it keeps one look.
    config(['site.ads.rotation' => 1]);

    expect(view('partials.promotion-box', ['promotion' => $card, 'rotation' => [$card]])->render())
        ->not->toContain('data-turns')
        ->toContain('Printing, signage and branding in Harare')
        ->not->toContain('Business signage and vehicle branding');
});

it('prints the name beside a square logo, which has no name in it', function () {
    $mark = Promotion::factory()->own()->create([
        'partner' => 'Semita Print',
        'headline' => 'Printing, signage and branding in Harare',
        'image_path' => 'images/partners/semitaprint/logo.png',
        'width' => 555,
        'height' => 523,
        'theme' => 'carbon',
    ]);

    expect(view('partials.promotion', ['promotion' => $mark])->render())
        ->toContain('bg-[linear-gradient(135deg,#0b0d12_0%,#1c2733_50%,#2e86ab_100%)]')
        ->toContain('<img src="/images/partners/semitaprint/logo.png" alt="Semita Print" style="aspect-ratio: 555 / 523"')
        ->toContain('tracking-[0.18em] text-white/70">Semita Print</span>')
        ->toContain('Printing, signage and branding in Harare');
});

it('lets a partner with several posters take turns in one position, three at most', function () {
    $posters = collect(range(1, 4))->map(fn (int $n) => Promotion::factory()->image()->create([
        'partner' => 'Unicaf',
        'topic' => 'Scholarships',
        'image_path' => 'images/partners/unicaf/unicaf-'.$n.'.jpg',
        'width' => 800,
        'height' => 419,
        'alt_text' => 'Poster '.$n,
    ]));
    $other = Promotion::factory()->image()->create(['partner' => 'InterServer', 'topic' => 'Hosting']);
    $widget = Promotion::factory()->widget()->create(['partner' => 'Trip.com', 'topic' => 'Travel', 'positions' => ['home_bottom']]);

    foreach (range(1, 20) as $run) {
        $page = newPage();
        $slots = collect(['home_top', 'home_feed', 'jobs_top'])->map(fn (string $position) => $page->fill($position, 'leaderboard'));
        $of = fn (string $partner) => $slots->filter(fn (array $slot) => $slot['promotion']->partner === $partner)->values();

        // Three of the four posters share the partner's first position, the chosen one first, none twice.
        $turns = collect($of('Unicaf')[0]['rotation']);

        expect($turns)->toHaveCount(3)
            ->and($turns->first()->id)->toBe($of('Unicaf')[0]['promotion']->id)
            ->and($turns->pluck('partner')->unique()->all())->toBe(['Unicaf'])
            ->and($turns->pluck('id')->unique()->count())->toBe(3)
            // A partner with one advert has the position alone.
            ->and($of('InterServer')[0]['rotation'])->toHaveCount(1);

        // The fourth poster is what is left for the partner's next position: it
        // has not been shown, so it has that position alone.
        if (isset($of('Unicaf')[1])) {
            expect($of('Unicaf')[1]['rotation'])->toHaveCount(1)
                ->and($turns->pluck('id'))->not->toContain($of('Unicaf')[1]['promotion']->id);
        }

        // The widget's turn comes at the position it is kept to: a widget never shares it.
        $bottom = $page->fill('home_bottom', 'leaderboard');
        expect($bottom['promotion']->id)->toBe($widget->id)
            ->and($bottom['rotation'])->toHaveCount(1);
    }

    // On the page: the three on top of one another, the first showing. They change by themselves: no dots.
    Promotion::whereKey([$other->id, $widget->id])->delete();
    $html = $this->get('/')->assertOk()->getContent();

    expect(substr_count($html, 'data-turns'))->toBe(1)
        ->and(substr_count($html, 'data-turn="'))->toBe(3)
        ->and($html)->not->toContain('data-turn-dot')
        ->and(substr_count($html, 'aria-hidden="true" inert'))->toBe(2);

    // Set to one, nothing takes turns.
    config(['site.ads.rotation' => 1]);
    expect(newPage()->fill('home_top', 'leaderboard')['rotation'])->toHaveCount(1)
        ->and($this->get('/')->assertOk()->getContent())->not->toContain('data-turns');
});

it('only lets adverts of one outline take turns, so the box never stands half empty', function () {
    $hosting = ['partner' => 'InterServer', 'topic' => 'Hosting'];
    $strips = Promotion::factory()->image()->count(2)->create($hosting);
    $box = Promotion::factory()->image()->create($hosting + ['width' => 300, 'height' => 250]);
    $both = Promotion::factory()->image()->create($hosting + ['narrow_image_path' => 'images/partners/interserver/vps-blue-w300h250.gif', 'narrow_width' => 300, 'narrow_height' => 250]);

    expect($strips[0]->form())->toBe('strip/strip')
        ->and($box->form())->toBe('box/box')
        ->and($both->form())->toBe('strip/box')
        ->and(Promotion::factory()->make()->form())->toBe('card');

    $seen = collect();
    foreach (range(1, 30) as $run) {
        $turns = collect(newPage()->fill('job_description', 'native')['rotation']);
        $seen->push($turns->first()->form());

        // Whatever is chosen, only the same outline joins it: the two strips together, the others alone.
        expect($turns->map->form()->unique()->count())->toBe(1)
            ->and($turns)->toHaveCount($turns->first()->form() === 'strip/strip' ? 2 : 1);
    }

    expect($seen->unique()->sort()->values()->all())->toBe(['box/box', 'strip/box', 'strip/strip']);
});

it('never prints a picture with an advert size in its attributes, which ad blockers hide', function () {
    // Brave's Shields hide any <img width="728" height="90">, whatever it shows:
    // the position was left an empty box with only its label.
    $html = collect([
        Promotion::factory()->image()->create(),
        Promotion::factory()->image()->create(['width' => 300, 'height' => 250, 'image_path' => 'images/partners/interserver/vps-blue-w300h250.gif']),
        Promotion::factory()->own()->create(['image_path' => 'images/partners/unistudy/logo.png', 'width' => 900, 'height' => 129]),
    ])->map(fn (Promotion $promotion) => view('partials.promotion', ['promotion' => $promotion])->render())->implode("\n");

    preg_match_all('/<img\b[^>]*images\/partners\/[^>]*>/', $html, $pictures);

    expect($pictures[0])->toHaveCount(3)
        ->and(implode("\n", $pictures[0]))
        ->not->toMatch('/\s(?:width|height)="/')
        ->toContain('aspect-ratio: 364 / 45; width: 45.5rem')
        ->toContain('aspect-ratio: 6 / 5; width: 18.75rem')
        ->toContain('aspect-ratio: 300 / 43');
});

it('prints a banner in both its sizes, and a widget as a box the browser fills', function () {
    $banner = Promotion::factory()->image()->create([
        'partner' => 'InterServer',
        'narrow_image_path' => 'images/partners/interserver/vps-blue-w300h250.gif',
        'narrow_width' => 300,
        'narrow_height' => 250,
        'alt_text' => 'Virtual private servers from $6 a month',
        'positions' => ['home_top'],
    ]);
    $widget = Promotion::factory()->widget()->create([
        'partner' => 'Trip.com',
        'embed_url' => 'https://widgets.example/wide?partner=1&sub=jobs',
        'width' => 900,
        'narrow_embed_url' => 'https://widgets.example/box?partner=1&sub=jobs',
        'narrow_width' => 364,
        'narrow_height' => 364,
        'headline' => 'Search flights with the partner',
        'body' => 'Compare fares and book in minutes',
        'cta' => 'Search flights',
        'target_url' => 'https://partner.example/flights?partner=1',
        'image_path' => 'images/partners/trip/flights-wide.jpg',
        'narrow_image_path' => 'images/partners/trip/flights-box.jpg',
        'positions' => ['home_bottom'],
    ]);

    $html = $this->get('/')->assertOk()->getContent();

    expect($html)
        // The wide one where the position is wide, the box where it is not.
        ->toContain('<img src="/images/partners/interserver/vps-blue-w728h90.gif" alt="Virtual private servers from $6 a month"')
        ->toContain('class="mx-auto hidden h-auto max-w-full rounded-lg @2xl:block" style="aspect-ratio: 364 / 45; width: 45.5rem">')
        ->toContain('<img src="/images/partners/interserver/vps-blue-w300h250.gif" alt="Virtual private servers from $6 a month"')
        ->toContain('class="mx-auto block h-auto max-w-full rounded-lg @2xl:hidden" style="aspect-ratio: 6 / 5; width: 18.75rem">')
        ->toContain('href="/go/'.$banner->id.'"')
        // The widget: its height is reserved, and the frame is made in the browser.
        ->toContain('data-partner-slot="'.$widget->id.'"')
        ->toContain('style="--ww: 900px; --hw: 200px; --wn: 364px; --hn: 364px;"')
        ->toContain('data-embed="https://widgets.example/wide?partner=1&amp;sub=jobs"')
        ->toContain('data-embed-narrow="https://widgets.example/box?partner=1&amp;sub=jobs"')
        // Its two sizes, for the browser to fit to the position: a widget is never squeezed.
        ->toContain('data-size="900x200"')
        ->toContain('data-size-narrow="364x364"')
        // Above it, what it is, in one line of our own words and nothing more.
        ->toContain('Search flights with the partner')
        ->not->toContain('Compare fares and book in minutes')
        // Underneath, what shows while it loads or when a blocker stops it: the
        // partner's own poster at the widget's size, wide and box, as a link.
        ->toContain('href="/go/'.$widget->id.'" target="_blank" rel="sponsored nofollow noopener" class="group absolute inset-0')
        ->toContain('<img src="/images/partners/trip/flights-wide.jpg"')
        ->toContain('<img src="/images/partners/trip/flights-box.jpg"')
        ->not->toMatch('/<img src="\/images\/partners\/trip\/[^>]*\s(?:width|height)="/')
        // A widget has the whole width of its position.
        ->toContain('px-0 py-4" data-partner-slot="'.$widget->id.'"')
        ->not->toContain('<iframe');
});

it('prints a poster as the advert itself, held to an advert\'s size', function () {
    // Every position to a partner, so the poster is on the page.
    config(['site.ads.partner_share' => 100]);

    $poster = Promotion::factory()->image()->create([
        'partner' => 'Unicaf',
        'image_path' => 'images/partners/unicaf/uel-4.jpg',
        'width' => 800,
        'height' => 419,
        'narrow_image_path' => 'images/partners/unicaf/uel-2.jpg',
        'narrow_width' => 600,
        'narrow_height' => 600,
        'alt_text' => 'MBA scholarship opportunities',
        'headline' => 'Not printed: the poster says it',
    ]);

    $html = $this->get('/')->assertOk()->getContent();

    expect($html)
        ->toContain('data-partner-slot="'.$poster->id.'"')
        ->toContain('href="/go/'.$poster->id.'" target="_blank" rel="sponsored nofollow noopener"')
        // The landscape poster where the position is wide, the square one where it is not.
        ->toContain('<img src="/images/partners/unicaf/uel-4.jpg" alt="MBA scholarship opportunities"')
        ->toContain('@2xl:block" style="aspect-ratio: 800 / 419; width: 50rem; max-width: min(100%, 520px)">')
        ->toContain('<img src="/images/partners/unicaf/uel-2.jpg" alt="MBA scholarship opportunities"')
        ->toContain('@2xl:hidden" style="aspect-ratio: 1 / 1; width: 37.5rem; max-width: min(100%, 336px)">')
        ->not->toContain('Not printed: the poster says it');
});

it('counts views and clicks, and sends a click on to the partner', function () {
    $promotion = Promotion::factory()->create(['target_url' => 'https://apply.partner.example/refer?refcode=abc&lang=en', 'updated_at' => now()->subDay()]);
    Cache::store('file')->put('page:promotions-test', ['body' => 'kept', 'headers' => []], 600);

    $this->withHeader('User-Agent', 'Mozilla/5.0 (Linux; Android 14) Chrome/130 Mobile Safari/537.36')
        ->get('/go/'.$promotion->id)
        ->assertRedirect('https://apply.partner.example/refer?refcode=abc&lang=en')
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow');

    // Crawlers are sent on too, but not counted.
    $this->withHeader('User-Agent', 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)')
        ->get('/go/'.$promotion->id)
        ->assertRedirect();

    expect($promotion->fresh()->clicks)->toBe(1);

    // The page reports a promotion as seen once it has been on screen.
    $this->withHeader('User-Agent', 'Mozilla/5.0 (Linux; Android 14) Chrome/130 Mobile Safari/537.36')
        ->post('/go/'.$promotion->id.'/seen')->assertNoContent();
    $this->withHeader('User-Agent', 'Mozilla/5.0 (Linux; Android 14) Chrome/130 Mobile Safari/537.36')
        ->post('/go/'.$promotion->id.'/seen')->assertNoContent();
    $this->withHeader('User-Agent', 'Mozilla/5.0 (compatible; bingbot/2.0; +http://www.bing.com/bingbot.htm)')
        ->post('/go/'.$promotion->id.'/seen')->assertNoContent();

    // Neither counter throws the page cache away, or counts as an edit.
    expect($promotion->fresh())->views->toBe(2)->clicks->toBe(1)
        ->and($promotion->fresh()->updated_at->eq($promotion->updated_at))->toBeTrue()
        ->and(Cache::store('file')->get('page:promotions-test'))->not->toBeNull();

    Cache::store('file')->forget('page:promotions-test');

    $this->get('/go/999999')->assertNotFound();
    $this->post('/go/999999/seen')->assertNotFound();
    $this->get('/go/not-a-number')->assertNotFound();
    expect($this->get('/robots.txt')->getContent())->toContain('Disallow: /go/');
});

it('links the scholarship site from the menu and the footer as a normal link', function () {
    $html = $this->get('/')->assertOk()->getContent();

    expect($html)->toContain('Scholarships abroad')
        ->toContain('>Scholarships</a>')
        ->toContain('href="https://scholarships.example/" target="_blank" rel="noopener"')
        // Internal links are left as they were.
        ->toContain('<a href="/blog" class="transition-colors hover:text-white">Career blog</a>');

    config(['site.scholarships_url' => null]);

    expect($this->get('/')->assertOk()->getContent())->not->toContain('Scholarships');
});

it('installs the starter set once and leaves edited ones alone', function () {
    expect(StarterPromotions::install())->toBe(count(StarterPromotions::all()))
        ->and(Promotion::count())->toBe(count(StarterPromotions::all()));

    // Every starter promotion can be shown as it is.
    expect(Promotion::all()->reject->isComplete()->pluck('code')->all())->toBe([])
        ->and(Promotion::where('is_active', false)->count())->toBe(0);

    // The Trip.com widgets, at the sizes Trip.com makes them, each with a link for when it cannot load.
    $trip = Promotion::where('partner', 'Trip.com')->get()->keyBy('code');

    expect($trip->keys()->sort()->values()->all())->toBe(['trip-flights', 'trip-flights-tall', 'trip-hotels'])
        ->and($trip['trip-flights']->only(['embed_url', 'width', 'height', 'narrow_embed_url', 'narrow_width', 'narrow_height']))->toBe([
            'embed_url' => 'https://www.trip.com/partners/ad/S746132?Allianceid=5739175&SID=145396889&trip_sub1=jobs-site',
            'width' => 900,
            'height' => 200,
            'narrow_embed_url' => 'https://www.trip.com/partners/ad/S10601740?Allianceid=5739175&SID=145396889&trip_sub1=jobs-site',
            'narrow_width' => 364,
            'narrow_height' => 364,
        ])
        ->and($trip['trip-hotels']->only(['embed_url', 'width', 'height', 'narrow_embed_url', 'narrow_width', 'narrow_height']))->toBe([
            'embed_url' => 'https://www.trip.com/partners/widgets/S746111?Allianceid=5739175&SID=145396889&trip_sub1=jobs-site',
            'width' => 841,
            'height' => 186,
            'narrow_embed_url' => 'https://www.trip.com/partners/widgets/S22759963?Allianceid=5739175&SID=145396889&trip_sub1=jobs-site',
            'narrow_width' => 320,
            'narrow_height' => 320,
        ])
        ->and($trip['trip-flights-tall']->only(['embed_url', 'width', 'height', 'narrow_embed_url']))->toBe([
            'embed_url' => 'https://www.trip.com/partners/widgets/S22759907?Allianceid=5739175&SID=145396889&trip_sub1=jobs-site',
            'width' => 276,
            'height' => 552,
            'narrow_embed_url' => null,
        ])
        // The tall one only has room in a sidebar.
        ->and($trip['trip-flights-tall']->placedIn())->toBe(['sidebar'])
        // Each says what it is ("Book your next flight") and has a link for when it cannot load.
        ->and($trip['trip-flights']->headline)->toBe('Book your next flight')
        ->and($trip->every(fn (Promotion $promotion) => filled($promotion->headline) && str_starts_with((string) $promotion->target_url, 'https://www.trip.com/')))->toBeTrue();

    // A card or a widget of ours is a headline and a button: no line of text under it.
    expect(Promotion::whereNotNull('body')->count())->toBe(0);

    // Each of our own cards has three headlines, one for each look it takes turns through.
    expect(Promotion::whereNotNull('more_headlines')->pluck('code')->sort()->values()->all())->toBe(['semitaprint-branding', 'semitaprint-teams', 'unistudy-graduates', 'unistudy-scholarships'])
        ->and(Promotion::where('code', 'unistudy-scholarships')->first()->headlines())->toBe(['Study abroad on a scholarship', 'Scholarships of up to 100%', 'Degrees in China, India, Cyprus and the UK'])
        ->and(Promotion::whereNotNull('more_headlines')->get()->every(fn (Promotion $promotion) => count($promotion->headlines()) === Promotion::LOOKS))->toBeTrue();

    // Trip.com's own poster stands behind each search box, the wide one and the box.
    expect($trip->map(fn (Promotion $promotion) => [$promotion->image_path, $promotion->narrow_image_path])->all())->toBe([
        'trip-flights' => ['images/partners/trip/flights-wide.jpg', 'images/partners/trip/flights-box.jpg'],
        'trip-hotels' => ['images/partners/trip/hotels-wide.jpg', 'images/partners/trip/hotels-box.jpg'],
        'trip-flights-tall' => ['images/partners/trip/flights-tall.jpg', null],
    ]);

    // Unicaf's landscape posters stay out of the position under the home page's hero, and only they do.
    expect(Promotion::whereNotNull('not_positions')->pluck('partner')->unique()->all())->toBe(['Unicaf'])
        ->and(Promotion::where('partner', 'Unicaf')->get()->every(fn (Promotion $promotion) => $promotion->not_positions === ['home_top']
            && ! $promotion->fits('home_top', 'leaderboard')))->toBeTrue()
        ->and(Promotion::where('code', 'unicaf-million')->first()->fits('jobs_top', 'leaderboard'))->toBeTrue();

    // Every picture they use is in the banner library that ships with the site.
    Promotion::all()->flatMap(fn (Promotion $promotion) => array_filter([$promotion->image_path, $promotion->narrow_image_path]))
        ->each(fn (string $path) => expect(is_file(public_path($path)))->toBeTrue("{$path} is missing"));

    // The affiliate links carry the affiliate ids; the scholarship site and the printing company are ours.
    expect(Promotion::where('partner', 'Unicaf')->pluck('target_url')->unique()->all())->toBe(['https://apply.unicaf.org/refer-a-friend/en?refcode=1fgkQAJ42J'])
        ->and(Promotion::where('partner', 'InterServer')->get()->every(fn (Promotion $promotion) => str_contains($promotion->target_url, '1064728')))->toBeTrue()
        ->and(Promotion::where('partner', 'Trip.com')->get()->every(fn (Promotion $promotion) => str_contains($promotion->embed_url, 'Allianceid=5739175&SID=145396889')))->toBeTrue()
        ->and(Promotion::where('partner', 'Unistudy China')->get()->every(fn (Promotion $promotion) => ! $promotion->is_affiliate && $promotion->target_url === 'https://unistudyinchina.com/' && $promotion->image_path === 'images/partners/unistudy/logo.png'))->toBeTrue()
        ->and(Promotion::where('partner', 'Semita Print')->get()->every(fn (Promotion $promotion) => ! $promotion->is_affiliate && str_starts_with($promotion->target_url, 'https://semitaprint.co.zw/') && $promotion->image_path === 'images/partners/semitaprint/logo.png'))->toBeTrue();

    // Ours have a logo and no posters: each card is drawn as a poster, on its own background.
    expect(Promotion::whereIn('partner', ['Unistudy China', 'Semita Print'])->pluck('theme', 'code')->all())
        ->toBe(['unistudy-scholarships' => 'crimson', 'unistudy-graduates' => 'midnight', 'semitaprint-branding' => 'carbon', 'semitaprint-teams' => 'sunset']);

    // Each has a topic, so a page can mix them, and ours and Unicaf's scholarships count as one.
    expect(Promotion::pluck('topic')->unique()->sort()->values()->all())->toBe(['Hosting', 'Printing', 'Scholarships', 'Travel'])
        ->and(Promotion::whereIn('partner', ['Unistudy China', 'Unicaf'])->pluck('topic')->unique()->all())->toBe(['Scholarships']);

    // None names its shapes: each is placed by its size.
    $placed = fn (string $code) => Promotion::where('code', $code)->sole()->placedIn();

    expect(Promotion::whereNotNull('shapes')->count())->toBe(0)
        ->and($placed('interserver-servers'))->toBe(['leaderboard', 'native', 'sidebar'])   // 728 x 90 and 300 x 250
        ->and($placed('interserver-cloud-box'))->toBe(['sidebar', 'native'])                // 300 x 250
        ->and($placed('trip-flights'))->toBe(['leaderboard', 'native', 'sidebar'])          // a wide bar and a square box
        ->and($placed('unicaf-million'))->toBe(['leaderboard', 'sidebar', 'native'])        // a landscape poster
        ->and($placed('unistudy-scholarships'))->toBe(['leaderboard', 'sidebar', 'native']) // a card
        ->and($placed('semitaprint-branding'))->toBe(['leaderboard', 'sidebar', 'native']); // a card, whatever the shape of its logo

    // Where the partner gave posters or banners, the advert is that artwork, not a card of text.
    expect(Promotion::whereIn('partner', ['Unicaf', 'InterServer'])->where('kind', '!=', Promotion::KIND_IMAGE)->count())->toBe(0)
        ->and(Promotion::whereIn('partner', ['Unicaf', 'InterServer'])->get()->every(fn (Promotion $promotion) => filled($promotion->alt_text) && $promotion->width > 0))->toBeTrue()
        ->and(Promotion::where('kind', Promotion::KIND_CARD)->pluck('partner')->unique()->values()->all())->toBe(['Unistudy China', 'Semita Print']);

    // Hosting and travel show everywhere; only the ones aimed at particular readers are limited.
    expect(Promotion::where(fn ($query) => $query->whereNotNull('hubs')->orWhereNotNull('categories'))->pluck('code')->sort()->values()->all())
        ->toBe(['semitaprint-teams', 'unicaf-graduates', 'unicaf-mba', 'unistudy-graduates']);

    Promotion::where('code', 'unicaf-million')->first()->update(['headline' => 'Edited by an admin']);
    Promotion::where('code', 'interserver-web-light')->first()->delete();

    expect(StarterPromotions::install())->toBe(1)
        ->and(Promotion::where('code', 'unicaf-million')->value('headline'))->toBe('Edited by an admin');

    $this->artisan('promotions:install')->expectsOutputToContain('Nothing to add')->assertSuccessful();
});

it('lists the banner library for the picture picker', function () {
    $library = PromotionResource::library();

    expect(array_keys($library))->toBe(['Unistudy China', 'Semita Print', 'Unicaf', 'InterServer', 'Trip.com'])
        ->and($library['Unicaf']['images/partners/unicaf/unicaf-6.jpg'])->toBe('Boost your employability prospects (800 x 419)');

    foreach ($library as $files) {
        foreach (array_keys($files) as $file) {
            expect(is_file(public_path($file)))->toBeTrue("{$file} is missing");
            // Nothing an ad blocker would hide by its name.
            expect($file)->not->toMatch('/banner|\bads?\b|\d{3}x\d{2,3}/i');
        }
    }
});

it('manages promotions in the admin panel', function () {
    panelAdmin();
    $existing = Promotion::factory()->create(['name' => 'Unicaf: degrees', 'partner' => 'Unicaf']);
    Cache::store('file')->put('page:promotions-test', ['body' => 'stale', 'headers' => []], 600);

    $this->get('/admin/promotions')->assertOk();

    Livewire::test(ListPromotions::class)
        ->assertCanSeeTableRecords([$existing])
        ->callAction('starter')
        ->assertHasNoActionErrors();

    expect(Promotion::whereNotNull('code')->count())->toBe(count(StarterPromotions::all()));

    Livewire::test(CreatePromotion::class)
        ->fillForm([
            'name' => 'InterServer: VPS wide',
            'partner' => 'InterServer',
            'topic' => 'Hosting',
            'kind' => Promotion::KIND_IMAGE,
            'weight' => 3,
            'image_path' => 'images/partners/interserver/vps-blue-w728h90.gif',
            'narrow_image_path' => 'images/partners/interserver/vps-blue-w300h250.gif',
            'target_url' => 'https://www.interserver.net/vps?id=1064728',
            'hubs' => ['remote'],
            'categories' => ['technology'],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $banner = Promotion::where('name', 'InterServer: VPS wide')->firstOrFail();

    // The sizes are read from the files, and saving cleared the page cache.
    expect($banner)->kind->toBe(Promotion::KIND_IMAGE)
        ->width->toBe(728)->height->toBe(90)
        ->narrow_width->toBe(300)->narrow_height->toBe(250)
        ->hubs->toBe(['remote'])->categories->toBe(['technology'])
        ->topic->toBe('Hosting')
        ->is_affiliate->toBeTrue()->is_booked->toBeFalse()
        // No shapes were ticked, so it goes where its two sizes fit.
        ->and($banner->shapes)->toBeIn([null, []])
        ->and($banner->placedIn())->toBe(['leaderboard', 'native', 'sidebar'])
        ->and(Cache::store('file')->get('page:promotions-test'))->toBeNull();

    Livewire::test(EditPromotion::class, ['record' => $banner->getRouteKey()])
        ->assertFormSet(['image_path' => 'images/partners/interserver/vps-blue-w728h90.gif', 'weight' => 3])
        ->fillForm(['is_active' => false, 'weight' => 5, 'is_booked' => true, 'shapes' => ['leaderboard'], 'positions' => ['home_top']])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($banner->fresh())->is_active->toBeFalse()->weight->toBe(5)->width->toBe(728)
        ->is_booked->toBeTrue()->positions->toBe(['home_top'])
        ->placedIn()->toBe(['leaderboard']);

    // A card opens with its other headlines and keeps them when it is saved; a
    // promotion can be kept out of a position.
    $card = Promotion::where('code', 'semitaprint-branding')->firstOrFail();

    Livewire::test(EditPromotion::class, ['record' => $card->getRouteKey()])
        ->assertFormSet(['headline' => 'Printing, signage and branding in Harare'])
        ->fillForm(['weight' => 4, 'not_positions' => ['home_top']])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($card->fresh())->weight->toBe(4)
        ->not_positions->toBe(['home_top'])
        ->more_headlines->toBe(['Business signage and vehicle branding', 'Large format printing, with design support'])
        ->and($card->fresh()->fits('home_top', 'leaderboard'))->toBeFalse();

    // What a kind needs is asked for.
    Livewire::test(CreatePromotion::class)
        ->fillForm(['name' => 'No link', 'kind' => Promotion::KIND_CARD, 'headline' => 'A headline'])
        ->call('create')
        ->assertHasFormErrors(['target_url' => 'required']);

    Livewire::test(CreatePromotion::class)
        ->fillForm(['name' => 'No picture', 'kind' => Promotion::KIND_IMAGE, 'target_url' => 'https://partner.example/'])
        ->call('create')
        ->assertHasFormErrors(['image_path' => 'required']);

    Livewire::test(CreatePromotion::class)
        ->fillForm(['name' => 'Flights', 'partner' => 'Trip.com', 'kind' => Promotion::KIND_WIDGET, 'embed_url' => 'https://www.trip.com/partners/ad/S1?Allianceid=1', 'height' => 200, 'width' => 900])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Promotion::where('name', 'Flights')->firstOrFail())->height->toBe(200)->width->toBe(900)->isComplete()->toBeTrue();
});

it('sets the partner share and what each position takes on the Advertising page', function () {
    panelAdmin();
    $promotion = Promotion::factory()->create();

    Livewire::test(ManageAds::class)
        ->assertFormSet(['partner_share' => null, 'positions.home_top.show' => AdPositions::SHOW_BOTH])
        ->fillForm([
            'partner_share' => 0,
            'positions.home_top.show' => AdPositions::SHOW_PARTNERS,
            'positions.home_bottom.show' => AdPositions::SHOW_ADSENSE,
        ])
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertFormSet(['partner_share' => '0', 'positions.home_top.show' => AdPositions::SHOW_PARTNERS, 'positions.home_bottom.show' => AdPositions::SHOW_ADSENSE]);

    // As the next request's boot would apply it.
    app(SiteSettings::class)->forget();
    app(SiteSettings::class)->apply();
    app(AdPositions::class)->forget();

    expect(Promotions::share())->toBe(0);

    $html = $this->get('/')->assertOk()->getContent();

    // Share 0: the position kept for partners has the promotion, and the one
    // kept for AdSense has only its unit, with nothing standing in.
    expect(substr_count($html, 'data-partner-slot="'.$promotion->id.'"'))->toBe(1)
        ->and(substr_count($html, 'data-standin'))->toBe(0)
        ->and(substr_count($html, 'class="ad-unit'))->toBe(1);

    Livewire::test(ManageAds::class)
        ->fillForm(['partner_share' => 150])
        ->call('save')
        ->assertHasFormErrors(['partner_share']);
});
