<?php

namespace App\Domains\Admin\Support;

use App\Domains\Admin\Models\Promotion;
use App\Domains\Jobs\Support\CategoryTaxonomy;
use Illuminate\Support\Facades\Schema;

/**
 * The partner promotions the site starts with: our two sister sites (the
 * scholarship site and the printing company), Unicaf, InterServer and the
 * Trip.com flight and hotel search boxes.
 *
 * Installed once by the migration that creates the table, and again on
 * request with `php artisan promotions:install`. Each has a code, and one that
 * is already there (edited or not) is left alone, so nothing an admin changed
 * is overwritten. Everything here can be edited, switched off or deleted in
 * the admin (Settings, Partner promotions).
 *
 * Where a partner supplied posters or banners (Unicaf, InterServer) the advert
 * is that artwork, chosen to suit the page, never a card of text. Only our
 * own two sites, which have a logo and no posters, are cards, and a card
 * with no photo is drawn as a slim poster. A card here is a headline and a
 * button: no line of text under it, so the advert stays short.
 *
 * None of them names the shapes of position it goes in: a card fits anywhere,
 * and a banner, a poster or a widget is placed by its size (Promotion::placedIn).
 */
final class StarterPromotions
{
    private const SCHOLARSHIPS = 'https://unistudyinchina.com/';

    private const PRINTING = 'https://semitaprint.co.zw/';

    private const UNICAF ='https://apply.unicaf.org/refer-a-friend/en?refcode=1fgkQAJ42J';

    /** Where Unicaf's posters do not go: the position under the home page's hero. */
    public const UNICAF_NOT_IN = ['home_top'];

    /**
     * Trip.com's own artwork for each search box (its photo and logo, at the
     * widget's size), shown in the widget's place while it loads and where a
     * browser blocks it: by code, the wide one and the box.
     */
    public const TRIP_POSTERS = [
        'trip-flights' => ['images/partners/trip/flights-wide.jpg', 'images/partners/trip/flights-box.jpg'],
        'trip-hotels' => ['images/partners/trip/hotels-wide.jpg', 'images/partners/trip/hotels-box.jpg'],
        'trip-flights-tall' => ['images/partners/trip/flights-tall.jpg', null],
    ];

    /** The same search boxes by Trip.com's own number for the wide one, as it is in the address. */
    private const TRIP_WIDGETS = [
        'S746132' => 'trip-flights',
        'S746111' => 'trip-hotels',
        'S22759907' => 'trip-flights-tall',
    ];

    /**
     * The posters of a Trip.com search box, the wide one and the box: by its
     * code, else by the widget number in its address.
     *
     * @return array{0: string|null, 1: string|null}
     */
    public static function posters(?string $code, ?string $address): array
    {
        if (! isset(self::TRIP_POSTERS[(string) $code])) {
            $code = null;

            foreach (self::TRIP_WIDGETS as $number => $its) {
                if (preg_match('#trip\.com/partners/\w+/'.$number.'\b#', (string) $address) === 1) {
                    $code = $its;
                }
            }
        }

        return self::TRIP_POSTERS[(string) $code] ?? [null, null];
    }

    /**
     * What else our own cards say: a card takes turns through three looks in
     * a position, with a different headline each time. By code.
     */
    public const MORE_HEADLINES = [
        'unistudy-scholarships' => ['Scholarships of up to 100%', 'Degrees in China, India, Cyprus and the UK'],
        'unistudy-graduates' => ['Scholarships for students from the SADC region', 'Study medicine, engineering or business abroad'],
        'semitaprint-branding' => ['Business signage and vehicle branding', 'Large format printing, with design support'],
        'semitaprint-teams' => ['Corporate wear printed with your logo', 'Pull-up banners, gazebos and branded gifts'],
    ];

    private const INTERSERVER = 'https://www.interserver.net/r/1064728';

    private const INTERSERVER_VPS = 'https://www.interserver.net/vps?id=1064728';

    private const INTERSERVER_WEB = 'https://www.interserver.net/webhosting?id=1064728';

    /**
     * Trip.com: the affiliate ids every Trip.com address carries. `trip_sub1`
     * tells this site's bookings apart from the scholarship site's.
     */
    private const TRIP = 'Allianceid=5739175&SID=145396889&trip_sub1=jobs-site';

    /*
    | Topics. A page mixes them: they take turns down the page and one never
    | fills two positions in a row, so the scholarship offers (ours and
    | Unicaf's) are always broken up by something else.
    */
    private const SCHOLARSHIPS_TOPIC = 'Scholarships';

    private const PRINTING_TOPIC = 'Printing';

    private const HOSTING_TOPIC = 'Hosting';

    private const TRAVEL_TOPIC = 'Travel';

    /**
     * Add whichever starter promotions are not there yet.
     *
     * @return int how many were added
     */
    public static function install(): int
    {
        $added = 0;
        // The migration that creates the table installs these before later ones add these columns.
        $later = array_filter(['not_positions', 'more_headlines'], fn (string $column) => ! Schema::hasColumn('promotions', $column));

        foreach (self::all() as $promotion) {
            if (Promotion::where('code', $promotion['code'])->exists()) {
                continue;
            }

            foreach ($later as $column) {
                unset($promotion[$column]);
            }

            Promotion::create($promotion);
            $added++;
        }

        return $added;
    }

    /** @return array<int, array<string, mixed>> */
    public static function all(): array
    {
        return [
            // The scholarship site: ours, so a normal followed link. It has a logo and
            // no posters, so each card is drawn as a poster on a coloured background.
            self::card('unistudy-scholarships', 'Unistudy China', 'Scholarships abroad', [
                'is_affiliate' => false,
                'topic' => self::SCHOLARSHIPS_TOPIC,
                'image_path' => 'images/partners/unistudy/logo.png',
                'alt_text' => 'Unistudy China: study and work in China',
                'headline' => 'Study abroad on a scholarship',
                'cta' => 'Explore scholarships',
                'target_url' => self::SCHOLARSHIPS,
                'theme' => 'crimson',
                'weight' => 3,
            ]),
            self::card('unistudy-graduates', 'Unistudy China', 'Scholarships for school leavers and graduates', [
                'is_affiliate' => false,
                'topic' => self::SCHOLARSHIPS_TOPIC,
                'image_path' => 'images/partners/unistudy/logo.png',
                'alt_text' => 'Unistudy China: study and work in China',
                'headline' => 'Finished school or your first degree?',
                'cta' => 'See programmes',
                'target_url' => self::SCHOLARSHIPS,
                'theme' => 'midnight',
                // Only where school leavers and graduates are looking, and there it leads.
                'categories' => [CategoryTaxonomy::INTERNSHIPS, 'education-teaching'],
                'weight' => 8,
            ]),

            // The printing company: ours too, so a normal followed link. A logo and
            // no posters, so its cards are drawn as posters like the scholarship
            // site's. The logo is a mark with no name in it, so the card prints the
            // name beside it. Its own topic, so it takes turns with the others.
            self::card('semitaprint-branding', 'Semita Print', 'Printing, signage and branding', [
                'is_affiliate' => false,
                'topic' => self::PRINTING_TOPIC,
                'image_path' => 'images/partners/semitaprint/logo.png',
                'alt_text' => 'Semita Print',
                'headline' => 'Printing, signage and branding in Harare',
                'cta' => 'Request a quote',
                'target_url' => self::PRINTING,
                'theme' => 'carbon',
                'weight' => 3,
            ]),
            self::card('semitaprint-teams', 'Semita Print', 'Branding for teams and events', [
                'is_affiliate' => false,
                'topic' => self::PRINTING_TOPIC,
                'image_path' => 'images/partners/semitaprint/logo.png',
                'alt_text' => 'Semita Print',
                'headline' => 'Branding for your team and your next event',
                'cta' => 'See products',
                'target_url' => self::PRINTING.'products',
                'theme' => 'sunset',
                // Only where the readers are the ones who order it for a company, and there it leads.
                'categories' => ['sales-marketing', 'management-executive', 'human-resources', 'administration-office'],
                'weight' => 6,
            ]),

            // Unicaf: online degrees with scholarships. Unicaf's own posters are the
            // adverts (the poster is the link), never a card of our text. Where
            // Unicaf made a square version too it is the narrow one, for phones
            // and sidebars.
            self::image('unicaf-employability', 'Unicaf', 'Boost your employability (poster)', [
                'topic' => self::SCHOLARSHIPS_TOPIC,
                'image_path' => 'images/partners/unicaf/unicaf-6.jpg',
                'alt_text' => 'Unicaf: boost your employability prospects. $1 million worth of scholarships. Apply now',
                'target_url' => self::UNICAF,
                'weight' => 4,
            ]),
            self::image('unicaf-million', 'Unicaf', 'Over $1 million in scholarships (poster)', [
                'topic' => self::SCHOLARSHIPS_TOPIC,
                'image_path' => 'images/partners/unicaf/unicaf-1.jpg',
                'alt_text' => 'Unicaf: pursue your dream career today. Over $1 million worth of scholarships available. Apply now',
                'target_url' => self::UNICAF,
                'weight' => 3,
            ]),
            self::image('unicaf-career', 'Unicaf', 'Follow the career of your dreams (poster)', [
                'topic' => self::SCHOLARSHIPS_TOPIC,
                'image_path' => 'images/partners/unicaf/unicaf-15.jpg',
                'alt_text' => 'Unicaf: follow the career of your dreams with a generous Unicaf scholarship. Bachelor\'s, Master\'s and doctoral degrees',
                'target_url' => self::UNICAF,
                'weight' => 3,
            ]),
            self::image('unicaf-suffolk', 'Unicaf', 'University of Suffolk degrees (poster)', [
                'topic' => self::SCHOLARSHIPS_TOPIC,
                'image_path' => 'images/partners/unicaf/uos-4.jpg',
                'narrow_image_path' => 'images/partners/unicaf/uos-3.jpg',
                'alt_text' => 'University of Suffolk: 1 million pounds worth of scholarships. Earn a British degree through a Unicaf scholarship',
                'target_url' => self::UNICAF,
                'weight' => 2,
            ]),
            self::image('unicaf-mba', 'Unicaf', 'MBA scholarships, East London (poster)', [
                'topic' => self::SCHOLARSHIPS_TOPIC,
                'image_path' => 'images/partners/unicaf/uel-4.jpg',
                'narrow_image_path' => 'images/partners/unicaf/uel-2.jpg',
                'alt_text' => 'University of East London: MBA scholarship opportunities. Earn a scholarship for an online British Master\'s degree. Apply today',
                'target_url' => self::UNICAF,
                // Only where the readers are likely to want an MBA.
                'categories' => ['management-executive', 'accounting-finance', 'banking-insurance', 'human-resources', 'sales-marketing'],
                'weight' => 6,
            ]),
            self::image('unicaf-graduates', 'Unicaf', 'A life-changing opportunity, graduate (poster)', [
                'topic' => self::SCHOLARSHIPS_TOPIC,
                'image_path' => 'images/partners/unicaf/unicaf-11.jpg',
                'alt_text' => 'Unicaf: a life-changing opportunity is within your grasp. Achieve your career aspirations with Unicaf. Apply now',
                'target_url' => self::UNICAF,
                // Only where school leavers and graduates are looking.
                'categories' => [CategoryTaxonomy::INTERNSHIPS, 'education-teaching'],
                'weight' => 6,
            ]),

            // InterServer: hosting, with InterServer's own banners. Each comes in two
            // sizes, so it fits a wide position and a narrow one.
            self::image('interserver-servers', 'InterServer', 'Servers and hosting, animated banner', [
                'topic' => self::HOSTING_TOPIC,
                'image_path' => 'images/partners/interserver/vps-blue-w728h90.gif',
                'narrow_image_path' => 'images/partners/interserver/vps-blue-w300h250.gif',
                'alt_text' => 'InterServer hosting: virtual private and dedicated servers',
                'target_url' => self::INTERSERVER,
                'weight' => 3,
            ]),
            self::image('interserver-web', 'InterServer', 'Web hosting banner (dark)', [
                'topic' => self::HOSTING_TOPIC,
                'image_path' => 'images/partners/interserver/web-dark-w728h90.gif',
                'narrow_image_path' => 'images/partners/interserver/web-dark-w250h250.gif',
                'alt_text' => 'InterServer web hosting',
                'target_url' => self::INTERSERVER_WEB,
                'weight' => 3,
            ]),
            self::image('interserver-web-light', 'InterServer', 'Web hosting banner (light)', [
                'topic' => self::HOSTING_TOPIC,
                'image_path' => 'images/partners/interserver/web-light-w728h90.gif',
                'narrow_image_path' => 'images/partners/interserver/web-light-w336h280.gif',
                'alt_text' => 'InterServer web hosting: unlimited fast web hosting with support around the clock',
                'target_url' => self::INTERSERVER_WEB,
                'weight' => 2,
            ]),
            self::image('interserver-cloud-box', 'InterServer', 'VPS and cloud, box', [
                'topic' => self::HOSTING_TOPIC,
                'image_path' => 'images/partners/interserver/vps-cloud-w300h250.gif',
                'alt_text' => 'InterServer VPS and cloud hosting, no contract',
                'target_url' => self::INTERSERVER_VPS,
                'weight' => 2,
            ]),

            // Trip.com: flight and hotel search, at the sizes Trip.com makes them. A
            // widget does not bend, so each is shown only where it fits whole: the
            // wide bar in the wide positions on a computer, its box on a phone and
            // in the wider sidebar, the tall one in the sidebars. Each has Trip.com's
            // own poster behind it (TRIP_POSTERS), so the position shows Trip.com's
            // artwork whether or not the search box itself loads.
            self::widget('trip-flights', 'Flights search', ['ad/S746132', 900, 200], ['ad/S10601740', 364, 364], [
                'icon' => 'plane',
                'headline' => 'Book your next flight',
                'cta' => 'Search flights',
                'target_url' => 'https://www.trip.com/flights/?'.self::TRIP,
                'weight' => 2,
            ]),
            self::widget('trip-hotels', 'Hotels search', ['widgets/S746111', 841, 186], ['widgets/S22759963', 320, 320], [
                'icon' => 'building-2',
                'headline' => 'Find a place to stay',
                'cta' => 'Search hotels',
                'target_url' => 'https://www.trip.com/hotels/?'.self::TRIP,
                'weight' => 2,
            ]),
            self::widget('trip-flights-tall', 'Flights search, tall (sidebars)', ['widgets/S22759907', 276, 552], null, [
                'icon' => 'plane',
                'headline' => 'Book your next flight',
                'cta' => 'Search flights',
                'target_url' => 'https://www.trip.com/flights/?'.self::TRIP,
                // The only one made for a narrow column, so there it usually leads.
                'weight' => 4,
            ]),
        ];
    }

    /** @param  array<string, mixed>  $with */
    private static function card(string $code, string $partner, string $name, array $with): array
    {
        $size = self::size($with['image_path'] ?? null);

        return $with + [
            'code' => $code,
            'name' => $partner.': '.$name,
            'partner' => $partner,
            'kind' => Promotion::KIND_CARD,
            'more_headlines' => self::MORE_HEADLINES[$code] ?? null,
            'width' => $size[0] ?? null,
            'height' => $size[1] ?? null,
        ];
    }

    /** @param  array<string, mixed>  $with */
    private static function image(string $code, string $partner, string $name, array $with): array
    {
        $size = self::size($with['image_path'] ?? null);
        $narrow = self::size($with['narrow_image_path'] ?? null);

        return $with + [
            'code' => $code,
            'name' => $partner.': '.$name,
            'partner' => $partner,
            'kind' => Promotion::KIND_IMAGE,
            // Unicaf's posters are landscape, about 270 pixels tall at an advert's
            // size: too much under the home page's hero, so they stay out of it.
            'not_positions' => $partner === 'Unicaf' ? self::UNICAF_NOT_IN : null,
            'width' => $size[0] ?? null,
            'height' => $size[1] ?? null,
            'narrow_width' => $narrow[0] ?? null,
            'narrow_height' => $narrow[1] ?? null,
        ];
    }

    /**
     * @param  array{0: string, 1: int, 2: int}  $wide  the widget's path on Trip.com, its width and height
     * @param  array{0: string, 1: int, 2: int}|null  $narrow  the same for its box version, when there is one
     * @param  array<string, mixed>  $with
     */
    private static function widget(string $code, string $name, array $wide, ?array $narrow, array $with): array
    {
        $address = fn (string $path): string => 'https://www.trip.com/partners/'.$path.'?'.self::TRIP;

        return $with + [
            'code' => $code,
            'name' => 'Trip.com: '.$name,
            'partner' => 'Trip.com',
            'topic' => self::TRAVEL_TOPIC,
            'kind' => Promotion::KIND_WIDGET,
            'embed_url' => $address($wide[0]),
            'width' => $wide[1],
            'height' => $wide[2],
            'narrow_embed_url' => $narrow ? $address($narrow[0]) : null,
            'narrow_width' => $narrow[1] ?? null,
            'narrow_height' => $narrow[2] ?? null,
            'image_path' => self::TRIP_POSTERS[$code][0] ?? null,
            'narrow_image_path' => self::TRIP_POSTERS[$code][1] ?? null,
            'alt_text' => 'Trip.com: '.lcfirst((string) ($with['cta'] ?? 'search')),
        ];
    }

    /**
     * Pixel size of an image in the public folder, or null when it cannot be read.
     *
     * @return array{0: int, 1: int}|null
     */
    public static function size(?string $path): ?array
    {
        if (blank($path) || preg_match('#^https?://#i', (string) $path) === 1) {
            return null;
        }

        $file = public_path(ltrim((string) $path, '/'));
        $size = is_file($file) ? @getimagesize($file) : false;

        return $size ? [(int) $size[0], (int) $size[1]] : null;
    }
}
