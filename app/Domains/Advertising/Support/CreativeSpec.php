<?php

namespace App\Domains\Advertising\Support;

use App\Domains\Admin\Models\Promotion;

/**
 * What artwork a package needs, in one place: the /advertise page prints it
 * as the requirements, the booking form checks an upload against it in the
 * browser, and the API checks it again before anything is saved.
 *
 * A banner must be the stated size or a sharper copy of it (up to three times
 * the pixels, same proportions). It is always shown at the stated size.
 */
final class CreativeSpec
{
    /** File types a client may upload. No SVG: it can carry script. */
    public const TYPES = ['jpg', 'jpeg', 'png', 'webp', 'gif'];

    public const HEADLINE_MAX = 70;

    public const BODY_MAX = 160;

    public const CTA_MAX = 24;

    /** How far an upload's proportions may be from the stated size. */
    private const TOLERANCE = 0.03;

    /**
     * @return array{
     *     text: bool,
     *     images: array<string, array{label: string, width: int, height: int, required: bool, square: bool, hint: string}>
     * }
     */
    public static function for(string $kind, string $shape): array
    {
        if ($kind === Promotion::KIND_CARD) {
            return [
                'text' => true,
                'images' => [
                    'image' => self::image('Logo', 400, 400, required: false, square: true),
                ],
            ];
        }

        if ($shape === 'leaderboard') {
            return [
                'text' => false,
                'images' => [
                    'image' => self::image('Desktop banner', 728, 90),
                    'narrow_image' => self::image('Mobile banner', 300, 250),
                ],
            ];
        }

        return [
            'text' => false,
            'images' => [
                'image' => self::image('Banner', 300, 250),
            ],
        ];
    }

    /**
     * Why an upload of this size does not fit the rule, or null when it does.
     *
     * @param  array{label: string, width: int, height: int, square: bool}  $rule
     */
    public static function problem(array $rule, int $width, int $height): ?string
    {
        if ($width < 1 || $height < 1) {
            return "We could not read the {$rule['label']} image. Upload a JPG, PNG, WebP or GIF file.";
        }

        if ($rule['square']) {
            $ratio = $width / $height;

            if ($ratio < 0.8 || $ratio > 1.25) {
                return "The {$rule['label']} must be square. Yours is {$width} x {$height} px.";
            }

            if (min($width, $height) < 200) {
                return "The {$rule['label']} must be at least 200 x 200 px. Yours is {$width} x {$height} px.";
            }

            return null;
        }

        $wanted = $rule['width'] / $rule['height'];
        $off = abs(($width / $height) - $wanted) / $wanted;

        if ($off > self::TOLERANCE || $width < $rule['width'] || $width > $rule['width'] * 3) {
            return "The {$rule['label']} must be {$rule['width']} x {$rule['height']} px (or a sharper copy of the same shape, up to "
                .($rule['width'] * 3).' x '.($rule['height'] * 3)." px). Yours is {$width} x {$height} px.";
        }

        return null;
    }

    /** @return array{label: string, width: int, height: int, required: bool, square: bool, hint: string} */
    private static function image(string $label, int $width, int $height, bool $required = true, bool $square = false): array
    {
        return [
            'label' => $label,
            'width' => $width,
            'height' => $height,
            'required' => $required,
            'square' => $square,
            'hint' => $square ? 'Square, at least 200 x 200 px' : "{$width} x {$height} px",
        ];
    }
}
