<?php

namespace App\Domains\Web\Support;

use App\Domains\Jobs\Support\CategoryTaxonomy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Category URLs from before the taxonomy was fixed (for example
 * /zimbabwe/category/ict-technology) are still in search results and in
 * people's bookmarks. Send them to the category that replaced them with a 301
 * instead of a 404, so the page keeps its ranking.
 */
final class LegacyCategory
{
    public static function redirect(Request $request): RedirectResponse
    {
        $old = (string) $request->route('category');
        $new = CategoryTaxonomy::resolve($old);

        if ($new === null || $new === $old) {
            throw new NotFoundHttpException;
        }

        $path = preg_replace('#/category/[^/]+$#', '/category/'.$new, '/'.ltrim($request->path(), '/'));

        return redirect($path, 301);
    }
}
