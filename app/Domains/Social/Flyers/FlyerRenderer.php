<?php

namespace App\Domains\Social\Flyers;

use App\Domains\Social\Flyers\Templates\CleanCard;
use App\Domains\Social\Flyers\Templates\Cruise;
use App\Domains\Social\Flyers\Templates\LimeSplit;
use App\Domains\Social\Flyers\Templates\NavyBold;
use App\Domains\Social\Flyers\Templates\Remote;
use App\Domains\Social\Flyers\Templates\Template;
use InvalidArgumentException;

/**
 * Draws a flyer: one of the five templates filled with a job's details, as a
 * PNG. Pure PHP on GD with FreeType; nothing else is needed at run time.
 */
class FlyerRenderer
{
    /**
     * Bump when a template's look changes, so flyers already on disk are
     * drawn again instead of served from the cache.
     */
    public const VERSION = 1;

    /** The grid every template is designed on. */
    private const DESIGN_WIDTH = 1080;

    private const DESIGN_HEIGHT = 1350;

    /** @var array<string, class-string<Template>> */
    private const TEMPLATES = [
        'navy-bold' => NavyBold::class,
        'lime-split' => LimeSplit::class,
        'clean-card' => CleanCard::class,
        'remote' => Remote::class,
        'cruise' => Cruise::class,
    ];

    /** PNG bytes of the flyer. */
    public function render(FlyerContent $content, string $template): string
    {
        $class = self::TEMPLATES[$template] ?? null;

        if ($class === null) {
            throw new InvalidArgumentException("Unknown flyer template [$template].");
        }

        $canvas = new Canvas(
            self::DESIGN_WIDTH,
            self::DESIGN_HEIGHT,
            max(1, min(3, (int) config('social.flyers.supersample', 2))),
        );

        (new $class)->draw($canvas, $content);

        return $canvas->png(
            (int) config('social.flyers.width', self::DESIGN_WIDTH),
            (int) config('social.flyers.height', self::DESIGN_HEIGHT),
        );
    }
}
