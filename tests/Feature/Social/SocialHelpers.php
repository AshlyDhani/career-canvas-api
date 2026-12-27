<?php

use App\Domains\Jobs\Enums\HubSlug;
use App\Domains\Jobs\Models\Category;
use App\Domains\Jobs\Models\Company;
use App\Domains\Jobs\Models\Job;
use App\Domains\Social\Contracts\MakesFlyers;
use App\Domains\Social\Models\SocialPost;
use App\Domains\Social\Support\Flyer;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/*
| Helpers for the social posting tests. Required by each test file; guarded so
| several requires never redeclare. The flyer renderer is another part of the
| module: here a stand-in is bound, so no image is ever drawn.
*/

if (! class_exists('FakeFlyerMaker')) {
    class FakeFlyerMaker implements MakesFlyers
    {
        /** @var list<array{job: int, template: ?string}> */
        public array $made = [];

        public function for(Job $job, ?string $template = null): Flyer
        {
            $this->made[] = ['job' => $job->id, 'template' => $template];

            $original = $this->hasOriginal($job);
            $used = $original ? null : ($template ?? match ($job->hub?->slug) {
                HubSlug::Remote->value => 'remote',
                HubSlug::CruiseShip->value => 'cruise',
                default => 'navy-bold',
            });
            $path = 'social/flyers/'.$job->id.'-'.($original ? 'original' : $used).'.png';
            Storage::disk('public')->put($path, 'fake image bytes');

            return new Flyer($path, 'https://flyers.example.test/'.$path, $original, $used);
        }

        public function hasOriginal(Job $job): bool
        {
            return filled($job->flyer_url) || filled($job->jobPost?->flyer_url);
        }
    }
}

if (! function_exists('socialSetUp')) {
    /**
     * A fake public disk, a stand-in flyer maker, no platform credentials and
     * a clock set to early morning in Harare, before the posting window opens.
     */
    function socialSetUp(string $at = '2026-11-16 05:00'): FakeFlyerMaker
    {
        Storage::fake('public');
        config([
            'social.enabled' => true,
            'social.timezone' => 'Africa/Harare',
            'social.window' => ['from' => '07:00', 'to' => '20:00', 'gap_minutes' => 90],
            'social.excluded_sources' => ['Remotive', 'Remote OK'],
            'social.flyers.rotation' => ['navy-bold', 'lime-split', 'clean-card'],
            'social.platforms.facebook' => ['page_id' => null, 'token' => null, 'version' => 'v23.0', 'daily_limit' => 8, 'pick' => 'rotate'],
            'social.platforms.linkedin' => ['organization_id' => null, 'token' => null, 'version' => '202610', 'daily_limit' => 2, 'pick' => 'strongest'],
        ]);
        test()->travelTo(Carbon::parse($at, 'Africa/Harare'));

        $maker = new FakeFlyerMaker;
        app()->instance(MakesFlyers::class, $maker);

        return $maker;
    }

    /** A published, open job with dates relative to the test clock. */
    function socialJob(array $attributes = [], ?string $hub = null): Job
    {
        $factory = Job::factory();
        $factory = match ($hub) {
            'remote' => $factory->remote(),
            'cruise' => $factory->cruise(),
            default => $factory,
        };

        return $factory->create($attributes + [
            'source_name' => 'Vacancy Mail',
            'published_at' => now()->subDays(2),
            'deadline_at' => now()->addDays(20),
            'is_featured' => false,
            'flyer_url' => null,
        ]);
    }

    /** One job in a category of its own, at a company of its own. */
    function socialJobIn(string $category, array $attributes = []): Job
    {
        return socialJob($attributes + [
            'category_id' => Category::factory()->create(['name' => $category])->id,
            'company_id' => Company::factory()->create(['logo_url' => null, 'is_featured' => false])->id,
        ]);
    }

    /** A queued post that is due now, with its flyer on the fake disk. */
    function socialPost(Job $job, string $platform = SocialPost::FACEBOOK, array $attributes = []): SocialPost
    {
        $path = 'social/flyers/'.$job->id.'-navy-bold.png';
        Storage::disk('public')->put($path, 'fake image bytes');

        return SocialPost::create($attributes + [
            'job_id' => $job->id,
            'platform' => $platform,
            'status' => SocialPost::QUEUED,
            'scheduled_for' => now()->subMinutes(5),
            'flyer_path' => $path,
            'flyer_url' => 'https://flyers.example.test/'.$path,
            'template' => 'navy-bold',
            'caption' => 'Now hiring: '.$job->title,
        ]);
    }

    function connectFacebook(): void
    {
        config(['social.platforms.facebook.page_id' => '1234567890', 'social.platforms.facebook.token' => 'test-page-token']);
    }

    function connectLinkedIn(): void
    {
        config(['social.platforms.linkedin.organization_id' => '5550001', 'social.platforms.linkedin.token' => 'test-member-token']);
    }

    /** Minutes since midnight, Harare time, of a stored moment. */
    function harareMinutes(Carbon $moment): int
    {
        $local = $moment->copy()->timezone('Africa/Harare');

        return $local->hour * 60 + $local->minute;
    }
}
