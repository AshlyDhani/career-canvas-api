<?php

namespace App\Domains\Advertising\Models;

use App\Domains\Admin\Services\AdPositions;
use App\Domains\Admin\Services\PageCache;
use App\Domains\Advertising\Support\CreativeSpec;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Something a business can book on /advertise: a kind of advert (a banner or a
 * card), the positions it shows in, and a price for each length of run.
 *
 * Edited in the admin (Sales, Advert packages). The page and the checkout both
 * read the price from here, so the page never shows a figure the checkout
 * does not charge.
 */
class AdPackage extends Model
{
    protected $fillable = [
        'code', 'name', 'tagline', 'description', 'kind', 'shape', 'positions', 'features', 'prices',
        'slots', 'is_popular', 'is_active', 'position',
    ];

    protected $attributes = [
        'is_popular' => false,
        'is_active' => true,
        'position' => 0,
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'positions' => 'array',
            'features' => 'array',
            'prices' => 'array',
            'slots' => 'integer',
            'is_popular' => 'boolean',
            'is_active' => 'boolean',
            'position' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        // /advertise is cached whole, prices included.
        static::saved(fn () => app(PageCache::class)->flush());
        static::deleted(fn () => app(PageCache::class)->flush());
    }

    public function campaigns(): HasMany
    {
        return $this->hasMany(AdCampaign::class);
    }

    /** @param  Builder<AdPackage>  $query */
    public function scopeOnSale(Builder $query): void
    {
        $query->where('is_active', true)->orderBy('position')->orderBy('id');
    }

    /**
     * The lengths of run on sale, shortest first.
     *
     * @return array<int, int> days => price in cents
     */
    public function durations(): array
    {
        $durations = [];

        foreach ((array) $this->prices as $days => $cents) {
            if ((int) $days > 0 && (int) $cents > 0) {
                $durations[(int) $days] = (int) $cents;
            }
        }

        ksort($durations);

        return $durations;
    }

    /** The price of a run of this many days, in cents; null when that length is not on sale. */
    public function priceFor(int $days): ?int
    {
        return $this->durations()[$days] ?? null;
    }

    /** The lowest price it can be booked for, in cents. */
    public function fromPrice(): ?int
    {
        $durations = $this->durations();

        return $durations === [] ? null : min($durations);
    }

    /** The artwork it needs (see CreativeSpec). */
    public function spec(): array
    {
        return CreativeSpec::for((string) $this->kind, (string) $this->shape);
    }

    /**
     * The pages it shows on, by name, in the order they are listed in the
     * admin: "Home page", "Jobs listing", "Job page".
     *
     * @return list<string>
     */
    public function pages(): array
    {
        $chosen = array_values(array_filter((array) $this->positions));
        $pages = [];

        foreach (AdPositions::POSITIONS as $key => [$page, , $shape]) {
            if ($chosen !== [] ? in_array($key, $chosen, true) : $shape === $this->shape) {
                $pages[$page] = true;
            }
        }

        return array_keys($pages);
    }

    /** How many bookings hold one of its places right now. */
    public function taken(): int
    {
        return $this->campaigns()->holdingAPlace()->count();
    }

    /** Whether every place is taken. Never, for a package with no limit. */
    public function isFull(): bool
    {
        return $this->slots !== null && $this->taken() >= $this->slots;
    }

    /**
     * When the next place comes free, for a full package. Null when that is
     * not known yet (a booking that holds a place has not started its run).
     */
    public function nextOpening(): ?CarbonInterface
    {
        $holding = $this->campaigns()->holdingAPlace()->get(['id', 'ends_at']);

        if ($holding->contains(fn (AdCampaign $campaign) => $campaign->ends_at === null)) {
            return null;
        }

        return $holding->min('ends_at');
    }
}
