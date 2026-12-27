<?php

namespace App\Domains\Web\Http\Controllers;

use App\Domains\Shared\Http\Controllers\Controller;
use App\Domains\Web\Support\AppPages;
use App\Domains\Web\Support\Seo;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/** Serves the application page shells listed in AppPages. */
class AppPageController extends Controller
{
    public function __invoke(Request $request): View
    {
        $uri = (string) $request->route()?->uri();
        $page = AppPages::find($uri) ?? abort(404);

        // A page with a {token} is one person's page: its canonical is the bare
        // section, never the tokenised address.
        $path = '/'.trim((string) preg_replace('#/\{[^}]+\}#', '', $uri), '/');

        return view($page['view'], [
            'seo' => Seo::page($page['title'], $page['description'], $path, robots: $page['robots']),
        ]);
    }
}
