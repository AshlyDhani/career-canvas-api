<?php

namespace App\Domains\Advertising\Http\Controllers;

use App\Domains\Advertising\Models\AdCampaign;
use App\Domains\Advertising\Models\AdPackage;
use App\Domains\Advertising\Services\CampaignCheckout;
use App\Domains\Advertising\Services\CampaignStats;
use App\Domains\Advertising\Services\MediaKit;
use App\Domains\Advertising\Support\AdvertiseContent;
use App\Domains\Advertising\Support\CreativeSpec;
use App\Domains\Seo\Services\StructuredData;
use App\Domains\Seo\Support\SiteUrl;
use App\Domains\Shared\Http\Controllers\Controller;
use App\Domains\Web\Support\Seo;
use Illuminate\Contracts\View\View;

/**
 * /advertise: what a business gets, what it costs and the form to book it.
 * The same page for every visitor, so it is cached whole like the rest of the
 * site; the booking itself goes to the API (BookingController).
 */
class AdvertisePageController extends Controller
{
    public const PATH = '/advertise';

    public function index(MediaKit $kit, CampaignCheckout $checkout, StructuredData $schema): View
    {
        $packages = AdPackage::query()->onSale()->get()
            ->filter(fn (AdPackage $package) => $package->durations() !== [])
            ->values();

        $online = $checkout->online();
        $faqs = AdvertiseContent::faqs($online);

        return view('pages.advertise.index', [
            'packages' => $packages,
            'figures' => $kit->figures(),
            'audienceNote' => $kit->audienceNote(),
            'faqs' => $faqs,
            'online' => $online,
            // Everything the booking form needs to know about each package.
            'catalogue' => $packages->map(fn (AdPackage $package) => $this->forForm($package))->all(),
            'methods' => collect(AdCampaign::METHODS)
                ->reject(fn (string $label, string $method) => ! $online && $method !== AdCampaign::METHOD_TRANSFER)
                ->map(fn (string $label, string $method) => ['value' => $method, 'label' => $label, 'mobile' => in_array($method, AdCampaign::MOBILE_METHODS, true)])
                ->values()->all(),
            'limits' => [
                'headline' => CreativeSpec::HEADLINE_MAX,
                'body' => CreativeSpec::BODY_MAX,
                'cta' => CreativeSpec::CTA_MAX,
                'upload_kb' => (int) config('advertising.max_upload_kb', 1024),
                'today' => CampaignStats::today(),
                'latest' => now(CampaignStats::zone())->addDays((int) config('advertising.max_lead_days', 90))->toDateString(),
            ],
            'seo' => Seo::page(
                'Advertise With Us: Reach Job Seekers in Zimbabwe',
                'Put your brand in front of job seekers and employers on '.config('seo.site.name').'. See the audience, ad formats, prices and artwork sizes, book and pay online, and track every impression and click.',
                self::PATH,
                [
                    $schema->breadcrumbList(['Home' => SiteUrl::home(), 'Advertise' => SiteUrl::to(self::PATH)]),
                    Seo::faq(array_map(fn (array $faq) => ['q' => $faq[0], 'a' => $faq[1]], $faqs)),
                ],
            ),
        ]);
    }

    /** The page a client follows one booking on. The token in the address is read by the page's script. */
    public function booking(): View
    {
        return view('pages.advertise.booking', [
            'methods' => collect(AdCampaign::METHODS)
                ->map(fn (string $label, string $method) => ['value' => $method, 'label' => $label, 'mobile' => in_array($method, AdCampaign::MOBILE_METHODS, true)])
                ->values()->all(),
            'seo' => Seo::page('Your Advert Booking', 'Follow the payment and review of your advert booking.', self::PATH, robots: 'noindex, nofollow'),
        ]);
    }

    /** @return array<string, mixed> */
    private function forForm(AdPackage $package): array
    {
        $spec = $package->spec();
        $full = $package->isFull();

        return [
            'code' => $package->code,
            'name' => $package->name,
            'kind' => $package->kind,
            'text' => $spec['text'],
            'images' => $spec['images'],
            'prices' => $package->durations(),
            'full' => $full,
        ];
    }
}
