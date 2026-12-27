<?php

namespace App\Domains\Social\Flyers;

/**
 * The site's two typefaces, bundled as static TTF files in resources/fonts
 * (both under the SIL Open Font License, see the OFL files beside them).
 * Instrument Sans is the display face, Inter the text face.
 */
final class Font
{
    public const DISPLAY = 'InstrumentSans-Bold.ttf';

    public const DISPLAY_SEMI = 'InstrumentSans-SemiBold.ttf';

    public const DISPLAY_MEDIUM = 'InstrumentSans-Medium.ttf';

    public const TEXT = 'Inter-Regular.ttf';

    public const TEXT_MEDIUM = 'Inter-Medium.ttf';

    public const TEXT_SEMI = 'Inter-SemiBold.ttf';

    public const TEXT_BOLD = 'Inter-Bold.ttf';

    /** @var array<string, string> */
    private static array $paths = [];

    public static function path(string $file): string
    {
        return self::$paths[$file] ??= resource_path('fonts'.DIRECTORY_SEPARATOR.$file);
    }
}
