<?php

namespace App\Domains\Web\Support;

use Illuminate\Support\HtmlString;

/** Inline SVG icons (lucide set, see resources/icons.php). */
final class Icon
{
    /** @var array<string, string>|null */
    private static ?array $icons = null;

    public static function svg(string $name, string $class = 'size-4'): HtmlString
    {
        self::$icons ??= require resource_path('icons.php');
        $inner = self::$icons[$name] ?? self::$icons['briefcase'];

        return new HtmlString(
            '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" '
            .'stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" class="'
            .e($class).'">'.$inner.'</svg>'
        );
    }
}
