<?php

namespace App\Domains\Social\Flyers;

/**
 * The few line icons the flyers use, drawn on a 24-unit grid in the same
 * rounded-stroke style as the icons on the site.
 */
final class Icons
{
    public static function draw(Canvas $canvas, string $name, float $x, float $y, float $size, string $hex, float $weight = 2.0): void
    {
        $unit = $size / 24;
        $width = $weight * $unit;

        foreach (self::paths($name) as $path) {
            $canvas->stroke(
                array_map(fn (array $point): array => [$x + $point[0] * $unit, $y + $point[1] * $unit], $path),
                $width,
                $hex,
            );
        }
    }

    /**
     * @return list<list<array{0: float, 1: float}>>
     */
    private static function paths(string $name): array
    {
        return match ($name) {
            'pin' => [
                array_merge(
                    Canvas::bezier([12, 22], [9.5, 19.5], [4, 15], [4, 10], 20),
                    Canvas::arc(12, 10, 8, 8, 180, 360, 28),
                    Canvas::bezier([20, 10], [20, 15], [14.5, 19.5], [12, 22], 20),
                ),
                Canvas::arc(12, 10, 3, 3, 0, 360, 24),
            ],
            'briefcase' => [
                Canvas::roundRectPath(2, 7, 20, 14, 2),
                [[8, 7], [8, 5], [8.6, 3.6], [10, 3], [14, 3], [15.4, 3.6], [16, 5], [16, 7]],
                [[2, 13], [22, 13]],
            ],
            'calendar' => [
                Canvas::roundRectPath(3, 4, 18, 18, 2),
                [[3, 10], [21, 10]],
                [[8, 2], [8, 6]],
                [[16, 2], [16, 6]],
            ],
            'banknote' => [
                Canvas::roundRectPath(2, 6, 20, 12, 2),
                Canvas::arc(12, 12, 2.2, 2.2, 0, 360, 20),
                [[6, 12], [6.01, 12]],
                [[18, 12], [18.01, 12]],
            ],
            'check' => [
                [[20, 6], [9, 17], [4, 12]],
            ],
            'ship' => [
                // The sea.
                array_merge(
                    Canvas::bezier([2, 21], [3.2, 22.3], [5.5, 22.3], [7, 21], 10),
                    Canvas::bezier([7, 21], [8.5, 19.7], [10.5, 19.7], [12, 21], 10),
                    Canvas::bezier([12, 21], [13.5, 22.3], [15.5, 22.3], [17, 21], 10),
                    Canvas::bezier([17, 21], [18.5, 19.7], [20.8, 19.7], [22, 21], 10),
                ),
                // The hull.
                array_merge(
                    Canvas::bezier([4.6, 18.6], [3.5, 17.2], [3, 15.6], [3, 14], 10),
                    [[12, 10], [21, 14]],
                    Canvas::bezier([21, 14], [21, 15.8], [20.5, 17.4], [19.5, 18.8], 10),
                ),
                // The cabin and the mast.
                [[5, 13.1], [5, 7], [5.6, 5.6], [7, 5], [17, 5], [18.4, 5.6], [19, 7], [19, 13.1]],
                [[12, 2], [12, 5]],
                [[12, 10], [12, 14]],
            ],
            // The ship without the sea, for a large faint drawing riding real waves.
            'vessel' => array_slice(self::paths('ship'), 1),
            default => [],
        };
    }
}
