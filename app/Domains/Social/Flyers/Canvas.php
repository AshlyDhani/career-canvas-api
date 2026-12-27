<?php

namespace App\Domains\Social\Flyers;

use GdImage;
use RuntimeException;

/**
 * A small drawing surface over GD for the flyer templates.
 *
 * Every coordinate and size a template passes in is in final pixels (the
 * 1080x1350 design grid). The canvas draws on a larger image and scales it
 * down on export, which is what smooths the edges of circles, rounded corners
 * and icon strokes that GD would otherwise leave jagged.
 */
final class Canvas
{
    private GdImage $image;

    /** @var array<string, int> */
    private array $colors = [];

    /** @var array<string, float> */
    private array $advances = [];

    public function __construct(
        public readonly int $width,
        public readonly int $height,
        private readonly int $scale = 2,
    ) {
        if (! function_exists('imagettftext')) {
            throw new RuntimeException('Flyers need the GD extension with FreeType support.');
        }

        $image = imagecreatetruecolor($width * $scale, $height * $scale);

        if ($image === false) {
            throw new RuntimeException('Could not allocate the flyer canvas.');
        }

        $this->image = $image;
        imagealphablending($this->image, true);
        imageantialias($this->image, true);
    }

    /** Blend `$over` onto `$base` at the given opacity and return the flat colour. */
    public static function mix(string $base, string $over, float $opacity): string
    {
        [$r1, $g1, $b1] = self::rgb($base);
        [$r2, $g2, $b2] = self::rgb($over);

        return sprintf(
            '#%02x%02x%02x',
            (int) round($r1 + ($r2 - $r1) * $opacity),
            (int) round($g1 + ($g2 - $g1) * $opacity),
            (int) round($b1 + ($b2 - $b1) * $opacity),
        );
    }

    /** @return array{0: int, 1: int, 2: int} */
    public static function rgb(string $hex): array
    {
        $hex = ltrim($hex, '#');

        if (strlen($hex) === 3) {
            $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2];
        }

        if (preg_match('/^[0-9a-fA-F]{6}$/', $hex) !== 1) {
            return [10, 25, 48];
        }

        return [(int) hexdec(substr($hex, 0, 2)), (int) hexdec(substr($hex, 2, 2)), (int) hexdec(substr($hex, 4, 2))];
    }

    /** Round a position to the nearest pixel of the working canvas. */
    public function snap(float $value): float
    {
        return round($value * $this->scale) / $this->scale;
    }

    /** Round a length up to a whole number of working-canvas pixels. */
    public function snapUp(float $value): float
    {
        return ceil($value * $this->scale - 1e-9) / $this->scale;
    }

    // ------------------------------------------------------------------
    // Shapes
    // ------------------------------------------------------------------

    public function fill(string $hex): void
    {
        imagefilledrectangle($this->image, 0, 0, $this->width * $this->scale, $this->height * $this->scale, $this->color($hex));
    }

    public function rect(float $x, float $y, float $w, float $h, string $hex, float $opacity = 1.0): void
    {
        if ($w <= 0 || $h <= 0) {
            return;
        }

        imagefilledrectangle(
            $this->image,
            $this->px($x),
            $this->px($y),
            $this->px($x + $w) - 1,
            $this->px($y + $h) - 1,
            $this->color($hex, $opacity),
        );
    }

    /** A top-to-bottom gradient. */
    public function gradient(float $x, float $y, float $w, float $h, string $top, string $bottom): void
    {
        $y0 = $this->px($y);
        $y1 = $this->px($y + $h);
        $x0 = $this->px($x);
        $x1 = $this->px($x + $w) - 1;
        $rows = max(1, $y1 - $y0);

        // Rows that come out the same colour are painted as one band.
        $start = 0;
        $current = self::mix($top, $bottom, 0.0);

        for ($row = 1; $row <= $rows; $row++) {
            $hex = $row === $rows ? null : self::mix($top, $bottom, $row / $rows);

            if ($hex === $current) {
                continue;
            }

            imagefilledrectangle($this->image, $x0, $y0 + $start, $x1, $y0 + $row - 1, $this->color($current));
            $start = $row;
            $current = $hex;
        }
    }

    /**
     * A rectangle with rounded corners. The pieces never overlap, so it can
     * also be drawn half-transparent (shadows).
     */
    public function roundRect(float $x, float $y, float $w, float $h, float $radius, string $hex, float $opacity = 1.0): void
    {
        if ($w <= 0 || $h <= 0) {
            return;
        }

        $radius = max(0.0, min($radius, $w / 2, $h / 2));
        $color = $this->color($hex, $opacity);

        $x0 = $this->px($x);
        $y0 = $this->px($y);
        $x1 = $this->px($x + $w) - 1;
        $y1 = $this->px($y + $h) - 1;
        $r = (int) round($radius * $this->scale);

        if ($r < 1) {
            imagefilledrectangle($this->image, $x0, $y0, $x1, $y1, $color);

            return;
        }

        // Centre column, then the two side strips between the corners.
        imagefilledrectangle($this->image, $x0 + $r, $y0, $x1 - $r, $y1, $color);

        if ($y1 - $r >= $y0 + $r) {
            imagefilledrectangle($this->image, $x0, $y0 + $r, $x0 + $r - 1, $y1 - $r, $color);
            imagefilledrectangle($this->image, $x1 - $r + 1, $y0 + $r, $x1, $y1 - $r, $color);
        }

        $d = $r * 2;
        imagefilledarc($this->image, $x0 + $r, $y0 + $r, $d, $d, 180, 270, $color, IMG_ARC_PIE);
        imagefilledarc($this->image, $x1 - $r, $y0 + $r, $d, $d, 270, 360, $color, IMG_ARC_PIE);
        imagefilledarc($this->image, $x0 + $r, $y1 - $r, $d, $d, 90, 180, $color, IMG_ARC_PIE);
        imagefilledarc($this->image, $x1 - $r, $y1 - $r, $d, $d, 0, 90, $color, IMG_ARC_PIE);
    }

    /** A rounded rectangle with a border, drawn as border colour then fill. */
    public function borderedRect(float $x, float $y, float $w, float $h, float $radius, float $border, string $borderHex, string $fillHex): void
    {
        $this->roundRect($x, $y, $w, $h, $radius, $borderHex);
        $this->roundRect($x + $border, $y + $border, $w - 2 * $border, $h - 2 * $border, max(0.0, $radius - $border), $fillHex);
    }

    /**
     * A soft shadow along the bottom edge of a rounded rectangle, as if it
     * floated a little above the page. Draw it before the rectangle itself.
     */
    public function shadowBelow(float $x, float $y, float $w, float $h, float $radius, float $drop, string $hex, float $opacity): void
    {
        $layers = 24;
        $each = 1 - (1 - $opacity) ** (1 / $layers);
        $top = $y + $h - 2 * $radius - $drop;

        // Only the strip that shows below the rectangle is painted.
        imagesetclip($this->image, $this->px($x), $this->px($y + $h - $radius), $this->px($x + $w), $this->px($y + $h + $drop));

        for ($i = 0; $i < $layers; $i++) {
            $t = $i / ($layers - 1);
            $inset = $t * $drop * 1.5;
            $this->roundRect($x + $inset, $top, $w - 2 * $inset, $y + $h + $drop * (1 - $t) - $top, $radius, $hex, $each);
        }

        imagesetclip($this->image, 0, 0, $this->width * $this->scale - 1, $this->height * $this->scale - 1);
    }

    public function circle(float $cx, float $cy, float $radius, string $hex): void
    {
        $d = (int) round($radius * 2 * $this->scale);
        imagefilledellipse($this->image, $this->px($cx), $this->px($cy), $d, $d, $this->color($hex));
    }

    /**
     * A filled polygon.
     *
     * @param  list<array{0: float, 1: float}>  $points
     */
    public function polygon(array $points, string $hex): void
    {
        if (count($points) < 3) {
            return;
        }

        $flat = [];

        foreach ($points as [$px, $py]) {
            $flat[] = $this->px($px);
            $flat[] = $this->px($py);
        }

        imagefilledpolygon($this->image, $flat, $this->color($hex));
    }

    /**
     * A line through the given points with round ends and joins. GD has no
     * good thick lines, so the stroke is laid down as closely spaced dots.
     *
     * @param  list<array{0: float, 1: float}>  $points
     */
    public function stroke(array $points, float $width, string $hex): void
    {
        $color = $this->color($hex);
        $d = max(1, (int) round($width * $this->scale));
        $step = max(0.5, $d / 5);
        $count = count($points);

        if ($count === 1) {
            imagefilledellipse($this->image, $this->px($points[0][0]), $this->px($points[0][1]), $d, $d, $color);

            return;
        }

        for ($i = 1; $i < $count; $i++) {
            $ax = $points[$i - 1][0] * $this->scale;
            $ay = $points[$i - 1][1] * $this->scale;
            $bx = $points[$i][0] * $this->scale;
            $by = $points[$i][1] * $this->scale;
            $steps = max(1, (int) ceil(hypot($bx - $ax, $by - $ay) / $step));

            for ($s = 0; $s <= $steps; $s++) {
                $t = $s / $steps;
                imagefilledellipse(
                    $this->image,
                    (int) round($ax + ($bx - $ax) * $t),
                    (int) round($ay + ($by - $ay) * $t),
                    $d,
                    $d,
                    $color,
                );
            }
        }
    }

    /**
     * Points along an ellipse arc, angles in degrees clockwise from 3 o'clock.
     *
     * @return list<array{0: float, 1: float}>
     */
    public static function arc(float $cx, float $cy, float $rx, float $ry, float $from, float $to, int $segments = 48): array
    {
        $points = [];

        for ($i = 0; $i <= $segments; $i++) {
            $angle = deg2rad($from + ($to - $from) * $i / $segments);
            $points[] = [$cx + $rx * cos($angle), $cy + $ry * sin($angle)];
        }

        return $points;
    }

    /**
     * Points along a cubic Bezier curve.
     *
     * @param  array{0: float, 1: float}  $p0
     * @param  array{0: float, 1: float}  $p1
     * @param  array{0: float, 1: float}  $p2
     * @param  array{0: float, 1: float}  $p3
     * @return list<array{0: float, 1: float}>
     */
    public static function bezier(array $p0, array $p1, array $p2, array $p3, int $segments = 32): array
    {
        $points = [];

        for ($i = 0; $i <= $segments; $i++) {
            $t = $i / $segments;
            $u = 1 - $t;
            $points[] = [
                $u ** 3 * $p0[0] + 3 * $u ** 2 * $t * $p1[0] + 3 * $u * $t ** 2 * $p2[0] + $t ** 3 * $p3[0],
                $u ** 3 * $p0[1] + 3 * $u ** 2 * $t * $p1[1] + 3 * $u * $t ** 2 * $p2[1] + $t ** 3 * $p3[1],
            ];
        }

        return $points;
    }

    /**
     * The outline of a rounded rectangle as a closed path, for stroke().
     *
     * @return list<array{0: float, 1: float}>
     */
    public static function roundRectPath(float $x, float $y, float $w, float $h, float $r): array
    {
        $points = array_merge(
            self::arc($x + $w - $r, $y + $r, $r, $r, 270, 360, 8),
            self::arc($x + $w - $r, $y + $h - $r, $r, $r, 0, 90, 8),
            self::arc($x + $r, $y + $h - $r, $r, $r, 90, 180, 8),
            self::arc($x + $r, $y + $r, $r, $r, 180, 270, 8),
        );
        $points[] = $points[0];

        return $points;
    }

    /** Paste an image into the box, scaled to fill it exactly. */
    public function image(GdImage $source, float $x, float $y, float $w, float $h): void
    {
        imagecopyresampled(
            $this->image,
            $source,
            $this->px($x),
            $this->px($y),
            0,
            0,
            max(1, $this->px($x + $w) - $this->px($x)),
            max(1, $this->px($y + $h) - $this->px($y)),
            imagesx($source),
            imagesy($source),
        );
    }

    /**
     * Paste an image using only its transparency, painted in one flat colour
     * (the wordmark on a lime background, where its own lime would vanish).
     */
    public function silhouette(GdImage $source, float $x, float $y, float $w, float $h, string $hex): void
    {
        $tw = max(1, $this->px($x + $w) - $this->px($x));
        $th = max(1, $this->px($y + $h) - $this->px($y));

        $small = imagecreatetruecolor($tw, $th);
        imagealphablending($small, false);
        imagesavealpha($small, true);
        imagefilledrectangle($small, 0, 0, $tw, $th, imagecolorallocatealpha($small, 0, 0, 0, 127));
        imagecopyresampled($small, $source, 0, 0, 0, 0, $tw, $th, imagesx($source), imagesy($source));

        [$r, $g, $b] = self::rgb($hex);
        $ox = $this->px($x);
        $oy = $this->px($y);
        $shades = [];

        for ($py = 0; $py < $th; $py++) {
            for ($pxx = 0; $pxx < $tw; $pxx++) {
                $alpha = (imagecolorat($small, $pxx, $py) >> 24) & 0x7F;

                if ($alpha >= 126) {
                    continue;
                }

                $shades[$alpha] ??= imagecolorallocatealpha($this->image, $r, $g, $b, $alpha);
                imagesetpixel($this->image, $ox + $pxx, $oy + $py, $shades[$alpha]);
            }
        }
    }

    // ------------------------------------------------------------------
    // Text
    // ------------------------------------------------------------------

    /** Width of a run of text; `$tracking` is letter-spacing in em. */
    public function textWidth(string $text, string $font, float $size, float $tracking = 0.0): float
    {
        if ($text === '') {
            return 0.0;
        }

        $extra = $tracking === 0.0 ? 0.0 : $tracking * $size * (mb_strlen($text) - 1);

        return $this->advance($text, $font, $size) / $this->scale + $extra;
    }

    /** Height of a capital letter, used to centre text optically. */
    public function capHeight(string $font, float $size): float
    {
        $box = imagettfbbox($this->points($size), 0, Font::path($font), 'H');

        return $box === false ? $size * 0.7 : abs($box[7] - $box[1]) / $this->scale;
    }

    /** Draw one run of text with its baseline at `$baseline`. */
    public function text(string $text, float $x, float $baseline, string $font, float $size, string $hex, float $tracking = 0.0, string $align = 'left'): void
    {
        if ($text === '') {
            return;
        }

        if ($align !== 'left') {
            $width = $this->textWidth($text, $font, $size, $tracking);
            $x -= $align === 'right' ? $width : $width / 2;
        }

        $color = $this->color($hex);
        $path = Font::path($font);
        $points = $this->points($size);
        $y = $this->px($baseline);

        if ($tracking === 0.0) {
            imagettftext($this->image, $points, 0, $this->px($x), $y, $color, $path, $text);

            return;
        }

        // Letter-spaced text is set one character at a time.
        $prefix = '';

        foreach (mb_str_split($text) as $index => $char) {
            $offset = $this->advance($prefix, $font, $size) / $this->scale + $index * $tracking * $size;

            if (trim($char) !== '') {
                imagettftext($this->image, $points, 0, $this->px($x + $offset), $y, $color, $path, $char);
            }

            $prefix .= $char;
        }
    }

    /**
     * Draw one line of text inside a line box that starts at `$top` and is
     * `$lineHeight` tall, with the capitals centred in it. Returns the bottom
     * of the box.
     */
    public function line(string $text, float $x, float $top, float $lineHeight, string $font, float $size, string $hex, float $tracking = 0.0, string $align = 'left'): float
    {
        $baseline = $top + ($lineHeight + $this->capHeight($font, $size)) / 2;
        $this->text($text, $x, $baseline, $font, $size, $hex, $tracking, $align);

        return $top + $lineHeight;
    }

    /**
     * Draw text as an outline only (hollow letters) over a flat background.
     */
    public function outlinedLine(string $text, float $x, float $top, float $lineHeight, string $font, float $size, string $strokeHex, string $backgroundHex, float $stroke, float $tracking = 0.0): float
    {
        $baseline = $top + ($lineHeight + $this->capHeight($font, $size)) / 2;

        foreach (self::arc(0, 0, $stroke, $stroke, 0, 360, 16) as [$dx, $dy]) {
            $this->text($text, $x + $dx, $baseline + $dy, $font, $size, $strokeHex, $tracking);
        }

        $this->text($text, $x, $baseline, $font, $size, $backgroundHex, $tracking);

        return $top + $lineHeight;
    }

    /**
     * Break text into lines no wider than `$maxWidth`. Words are never split,
     * except that a word too long for a whole line may break after a slash or
     * a hyphen.
     *
     * @return list<string>
     */
    public function wrap(string $text, string $font, float $size, float $maxWidth, float $tracking = 0.0): array
    {
        $words = [];

        foreach (preg_split('/\s+/u', trim($text)) ?: [] as $word) {
            if ($word === '') {
                continue;
            }

            if ($this->textWidth($word, $font, $size, $tracking) > $maxWidth) {
                foreach (preg_split('#(?<=[/\-])(?=[^/\-\s])#u', $word) ?: [$word] as $i => $part) {
                    $words[] = [$part, $i > 0];
                }

                continue;
            }

            $words[] = [$word, false];
        }

        $lines = [];
        $current = '';

        foreach ($words as [$word, $glued]) {
            $candidate = $current === '' ? $word : $current.($glued ? '' : ' ').$word;

            if ($current !== '' && $this->textWidth($candidate, $font, $size, $tracking) > $maxWidth) {
                $lines[] = $current;
                $current = $word;

                continue;
            }

            $current = $candidate;
        }

        if ($current !== '') {
            $lines[] = $current;
        }

        return $lines;
    }

    /**
     * Fit text into a box: try each size from the largest down and take the
     * first where the wrapped text fits the width, the height and the line
     * limit. If even the smallest does not, clamp to the lines that fit and
     * end the last one with an ellipsis.
     *
     * @param  list<float|int>  $sizes  largest first
     * @return array{size: float, lines: list<string>, lineHeight: float}
     */
    public function fit(string $text, string $font, array $sizes, float $maxWidth, float $maxHeight, float $lineHeight = 1.0, float $tracking = 0.0, int $maxLines = 4): array
    {
        foreach ($sizes as $size) {
            $size = (float) $size;
            $lines = $this->wrap($text, $font, $size, $maxWidth, $tracking);

            if (count($lines) > $maxLines || count($lines) * $size * $lineHeight > $maxHeight + 0.5) {
                continue;
            }

            foreach ($lines as $line) {
                if ($this->textWidth($line, $font, $size, $tracking) > $maxWidth) {
                    continue 2;
                }
            }

            return ['size' => $size, 'lines' => $lines, 'lineHeight' => $size * $lineHeight];
        }

        $size = (float) ($sizes[count($sizes) - 1] ?? 40);
        $allowed = max(1, min($maxLines, (int) floor(($maxHeight + 0.5) / ($size * $lineHeight))));
        $lines = $this->wrap($text, $font, $size, $maxWidth, $tracking);

        if (count($lines) > $allowed) {
            $rest = implode(' ', array_slice($lines, $allowed - 1));
            $lines = array_slice($lines, 0, $allowed - 1);
            $lines[] = $this->ellipsize($rest, $font, $size, $maxWidth, $tracking, true);
        }

        foreach ($lines as $i => $line) {
            if ($this->textWidth($line, $font, $size, $tracking) > $maxWidth) {
                $lines[$i] = $this->ellipsize($line, $font, $size, $maxWidth, $tracking);
            }
        }

        return ['size' => $size, 'lines' => $lines, 'lineHeight' => $size * $lineHeight];
    }

    /**
     * Shorten text to one line of at most `$maxWidth`, cutting at a word
     * boundary where there is one and ending with an ellipsis. With `$force`
     * the ellipsis is added even when the text already fits.
     */
    public function ellipsize(string $text, string $font, float $size, float $maxWidth, float $tracking = 0.0, bool $force = false): string
    {
        $text = trim($text);

        if (! $force && $this->textWidth($text, $font, $size, $tracking) <= $maxWidth) {
            return $text;
        }

        $ellipsis = "\u{2026}";
        $words = preg_split('/\s+/u', $text) ?: [];

        if ($force && $this->textWidth($text.$ellipsis, $font, $size, $tracking) <= $maxWidth) {
            return self::tidyEnd($text).$ellipsis;
        }

        while (count($words) > 1) {
            array_pop($words);
            $candidate = self::tidyEnd(implode(' ', $words)).$ellipsis;

            if ($this->textWidth($candidate, $font, $size, $tracking) <= $maxWidth) {
                return $candidate;
            }
        }

        // One word wider than the line: the only case where letters are cut.
        $word = $words[0] ?? '';

        while ($word !== '' && $this->textWidth($word.$ellipsis, $font, $size, $tracking) > $maxWidth) {
            $word = mb_substr($word, 0, -1);
        }

        return $word.$ellipsis;
    }

    /**
     * The largest of the given sizes at which one line of text fits the
     * width; the smallest when none does (ellipsize the text then).
     *
     * @param  list<float|int>  $sizes  largest first
     */
    public function fitSize(string $text, string $font, array $sizes, float $maxWidth, float $tracking = 0.0): float
    {
        foreach ($sizes as $size) {
            if ($this->textWidth($text, $font, (float) $size, $tracking) <= $maxWidth) {
                return (float) $size;
            }
        }

        return (float) ($sizes[count($sizes) - 1] ?? 20);
    }

    // ------------------------------------------------------------------
    // Output
    // ------------------------------------------------------------------

    /** The finished picture as PNG bytes, at the design size unless another is asked for. */
    public function png(?int $width = null, ?int $height = null): string
    {
        $width ??= $this->width;
        $height ??= $this->height;
        $final = imagecreatetruecolor($width, $height);

        if ($final === false) {
            throw new RuntimeException('Could not allocate the flyer image.');
        }

        imagecopyresampled(
            $final,
            $this->image,
            0,
            0,
            0,
            0,
            $width,
            $height,
            $this->width * $this->scale,
            $this->height * $this->scale,
        );

        ob_start();
        imagepng($final, null, 6);
        $bytes = (string) ob_get_clean();

        if ($bytes === '') {
            throw new RuntimeException('GD produced an empty flyer.');
        }

        return $bytes;
    }

    private static function tidyEnd(string $text): string
    {
        return rtrim($text, " \t,;:-/(&+|.\u{2013}");
    }

    private function px(float $value): int
    {
        return (int) round($value * $this->scale);
    }

    /** GD sizes text in points at 96 dpi. */
    private function points(float $size): float
    {
        return $size * $this->scale * 0.75;
    }

    /** How far the pen moves over a run of text, in canvas pixels. */
    private function advance(string $text, string $font, float $size): float
    {
        if ($text === '') {
            return 0.0;
        }

        $key = $font.'|'.$size.'|'.$text;

        if (isset($this->advances[$key])) {
            return $this->advances[$key];
        }

        // The box of "text + H" minus the box of "H" is the pen position
        // after the text, which also counts trailing spaces.
        $path = Font::path($font);
        $points = $this->points($size);
        $with = imagettfbbox($points, 0, $path, $text.'H');
        $alone = imagettfbbox($points, 0, $path, 'H');

        if ($with === false || $alone === false) {
            throw new RuntimeException("Could not measure text with the font [$font].");
        }

        return $this->advances[$key] = (float) ($with[2] - $alone[2]);
    }

    private function color(string $hex, float $opacity = 1.0): int
    {
        $alpha = (int) round((1 - max(0.0, min(1.0, $opacity))) * 127);
        $key = strtolower($hex).'/'.$alpha;

        if (isset($this->colors[$key])) {
            return $this->colors[$key];
        }

        [$r, $g, $b] = self::rgb($hex);

        return $this->colors[$key] = (int) imagecolorallocatealpha($this->image, $r, $g, $b, $alpha);
    }
}
