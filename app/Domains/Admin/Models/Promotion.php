<?php

namespace App\Domains\Admin\Models;

use App\Domains\Admin\Services\Promotions;
use App\Domains\Admin\Support\StarterPromotions;
use Carbon\CarbonInterface;
use Database\Factories\Admin\PromotionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * One thing shown in an ad position that is not an AdSense unit: a banner
 * image, a card (picture, headline, button) or a widget in an iframe. It is
 * the site's own (a sister site), an affiliate offer, or a client's ad.
 *
 * Which one a page shows is decided by the Promotions service.
 */
class Promotion extends Model
{
    use HasFactory;

    public const KIND_IMAGE = 'image';

    public const KIND_CARD = 'card';

    public const KIND_WIDGET = 'widget';

    /** Kind => what it is called in the admin. */
    public const KINDS = [
        self::KIND_CARD => 'Card (picture, headline and button)',
        self::KIND_IMAGE => 'Banner or poster (the picture is the advert)',
        self::KIND_WIDGET => 'Widget (search box in a frame)',
    ];

    /** Backgrounds for a card drawn as a poster (one with no photo). Key => name in the admin. */
    public const THEMES = [
        'crimson' => 'Navy to crimson',
        'midnight' => 'Midnight blue',
        'emerald' => 'Emerald',
        'sunset' => 'Sunset',
        'carbon' => 'Charcoal to blue',
    ];

    protected $fillable = [
        'code', 'name', 'partner', 'topic', 'kind', 'is_affiliate', 'is_active', 'is_booked', 'weight',
        'image_path', 'narrow_image_path', 'width', 'height', 'narrow_width', 'narrow_height',
        'alt_text', 'icon', 'theme', 'headline', 'more_headlines', 'body', 'cta', 'target_url', 'embed_url', 'narrow_embed_url',
        'shapes', 'positions', 'not_positions', 'hubs', 'categories', 'starts_at', 'ends_at',
    ];

    /** How many looks a card with no photo has: they take turns in a position (partials/promotion). */
    public const LOOKS = 3;

    protected $attributes = [
        'kind' => self::KIND_CARD,
        'is_affiliate' => true,
        'is_active' => true,
        'is_booked' => false,
        'weight' => 1,
        'views' => 0,
        'clicks' => 0,
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'is_affiliate' => 'boolean',
            'is_active' => 'boolean',
            'is_booked' => 'boolean',
            'weight' => 'integer',
            'width' => 'integer',
            'height' => 'integer',
            'narrow_width' => 'integer',
            'narrow_height' => 'integer',
            'views' => 'integer',
            'clicks' => 'integer',
            'shapes' => 'array',
            'positions' => 'array',
            'not_positions' => 'array',
            'more_headlines' => 'array',
            'hubs' => 'array',
            'categories' => 'array',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // The public pages are cached whole, and the live rows with them.
        static::saved(fn () => app(Promotions::class)->flush());
        static::deleted(fn () => app(Promotions::class)->flush());
    }

    /** Whether it has everything its kind needs to be shown. */
    public function isComplete(): bool
    {
        return match ($this->kind) {
            self::KIND_IMAGE => filled($this->image_path) && filled($this->target_url),
            self::KIND_WIDGET => filled($this->embed_url) && (int) $this->height > 0,
            default => filled($this->headline) && filled($this->target_url),
        };
    }

    /** Active, complete and inside its run dates. */
    public function isLive(?CarbonInterface $at = null): bool
    {
        $at ??= now();

        return $this->is_active
            && $this->isComplete()
            && ($this->starts_at === null || $this->starts_at->lte($at))
            && ($this->ends_at === null || $this->ends_at->gt($at));
    }

    /**
     * The shapes of position a banner or widget of this size belongs in.
     *
     * Wide and short (728 x 90, 970 x 90, 468 x 60) is a wide banner; a box
     * (300 x 250, 336 x 280, a square) is a sidebar box. Both sit well between
     * cards, so both fit the in-feed positions. A landscape poster (1200 x 628,
     * 16:9) fits all three: it is shown at an advert's size, not the file's
     * (partials/promotion). Tall and thin (160 x 600) only has room in a
     * sidebar.
     *
     * @return list<string>
     */
    public static function shapesForSize(?int $width, ?int $height): array
    {
        if (! $width || ! $height) {
            return ['leaderboard', 'sidebar', 'native'];
        }

        $ratio = $width / $height;

        return match (true) {
            $ratio >= 2.5 => ['leaderboard', 'native'],
            $ratio >= 1.5 => ['leaderboard', 'sidebar', 'native'],
            $ratio < 0.7 => ['sidebar'],
            default => ['sidebar', 'native'],
        };
    }

    /**
     * The shapes of position it shows in. Chosen by an admin, or else worked
     * out: a card fits anywhere, a banner or a widget goes where its size
     * fits. One with a second, narrow version fits both sizes' positions, and
     * the page shows whichever version the position is wide enough for.
     *
     * @return list<string>
     */
    public function placedIn(): array
    {
        $chosen = array_values(array_filter((array) $this->shapes));

        if ($chosen !== []) {
            return $chosen;
        }

        if ($this->kind === self::KIND_CARD) {
            return ['leaderboard', 'sidebar', 'native'];
        }

        $widget = $this->kind === self::KIND_WIDGET;
        // A widget with no width fills the position: it is a wide one.
        $shapes = self::shapesForSize($this->width ?: ($widget ? 900 : null), $this->height);
        $hasNarrow = $widget ? filled($this->narrow_embed_url) : filled($this->narrow_image_path);

        if ($hasNarrow && $this->narrow_height) {
            $shapes = array_merge($shapes, self::shapesForSize($this->narrow_width ?: 300, $this->narrow_height));
        }

        return array_values(array_unique($shapes));
    }

    /**
     * The outline of what it prints, wide and narrow. Adverts that take turns
     * in one position must share it: the box is as tall as its tallest advert,
     * so a strip taking its turn after a square would stand in a half empty box.
     */
    public function form(): string
    {
        if ($this->kind !== self::KIND_IMAGE) {
            return (string) $this->kind;
        }

        $outline = function (?int $width, ?int $height): string {
            if (! $width || ! $height) {
                return 'any';
            }
            $ratio = $width / $height;

            return match (true) {
                $ratio >= 2.5 => 'strip',
                $ratio >= 1.5 => 'landscape',
                $ratio < 0.7 => 'tall',
                default => 'box',
            };
        };
        $wide = $outline($this->width, $this->height);

        return $wide.'/'.(filled($this->narrow_image_path) ? $outline($this->narrow_width, $this->narrow_height) : $wide);
    }

    /**
     * A card with no photo, which the page draws as a slim poster in one of
     * its looks. Its picture, if it has one, is a logo: square, or long and
     * thin (a wordmark). Anything in between is a photo.
     */
    public function isSlimPoster(): bool
    {
        if ($this->kind !== self::KIND_CARD) {
            return false;
        }

        if (blank($this->image_path)) {
            return true;
        }

        $ratio = $this->width && $this->height ? $this->width / $this->height : null;

        return $ratio !== null && ($ratio < 1.3 || $ratio >= 3);
    }

    /**
     * Every headline it has, the main one first. A card that takes turns
     * through its looks says a different one each time.
     *
     * @return list<string>
     */
    public function headlines(): array
    {
        $more = array_filter(array_map(fn ($line) => trim((string) $line), (array) $this->more_headlines), 'filled');

        return array_values(array_unique([(string) $this->headline, ...$more]));
    }

    /** The headline for its nth time in a position (0 the first): they go round. */
    public function headlineFor(int $turn): string
    {
        $headlines = $this->headlines();

        return $headlines[$turn % count($headlines)];
    }

    /**
     * What a page counts as "the same kind of ad" when it mixes them: the
     * topic, or failing that the partner.
     */
    public function group(): string
    {
        return Str::lower(trim((string) ($this->topic ?: $this->partner))) ?: 'promotion-'.$this->getKey();
    }

    /**
     * Whether it may show in a position of this shape, on a page about this
     * hub and category. Empty lists do not limit anything. Hubs and categories
     * are one audience: a page in any of the chosen hubs or any of the chosen
     * categories is a match. A position it is kept out of is never a match,
     * whatever else says: that is for an advert whose shape sits badly there.
     */
    public function fits(?string $position, string $shape, ?string $hub = null, ?string $category = null): bool
    {
        $positions = (array) $this->positions;
        $hubs = (array) $this->hubs;
        $categories = (array) $this->categories;

        if (! in_array($shape, $this->placedIn(), true)) {
            return false;
        }

        if ($positions !== [] && ! in_array($position, $positions, true)) {
            return false;
        }

        if ($position !== null && in_array($position, (array) $this->not_positions, true)) {
            return false;
        }

        if ($hubs === [] && $categories === []) {
            return true;
        }

        return ($hub !== null && in_array($hub, $hubs, true))
            || ($category !== null && in_array($category, $categories, true));
    }

    public function imageUrl(): ?string
    {
        return self::publicUrl($this->image_path ?: $this->starterPoster()[0]);
    }

    public function narrowImageUrl(): ?string
    {
        return self::publicUrl($this->narrow_image_path ?: $this->starterPoster()[1]);
    }

    /**
     * The partner's own poster for a starter widget that has no picture on
     * file: one installed before the posters were, on a database the change
     * that sets them never reached. Without it such a widget would stand on a
     * plain background of ours while it loads and where a browser blocks it.
     *
     * @return array{0: string|null, 1: string|null}
     */
    private function starterPoster(): array
    {
        return $this->kind === self::KIND_WIDGET && blank($this->image_path)
            ? StarterPromotions::posters($this->code, $this->embed_url)
            : [null, null];
    }

    /**
     * Where a click goes. Affiliate links leave through /go/{id}, which counts
     * the click; the site's own links go straight there, as normal links.
     */
    public function href(): string
    {
        return $this->is_affiliate ? '/go/'.$this->getKey() : (string) $this->target_url;
    }

    /** Affiliate and paid links are marked as such for search engines. */
    public function rel(): string
    {
        return $this->is_affiliate ? 'sponsored nofollow noopener' : 'noopener';
    }

    /** A path under the public folder as a root-relative address. */
    public static function publicUrl(?string $path): ?string
    {
        $path = trim((string) $path);

        if ($path === '') {
            return null;
        }

        return preg_match('#^https?://#i', $path) === 1 ? $path : '/'.ltrim($path, '/');
    }

    protected static function newFactory(): PromotionFactory
    {
        return PromotionFactory::new();
    }
}
