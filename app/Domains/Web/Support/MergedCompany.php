<?php

namespace App\Domains\Web\Support;

use App\Domains\Jobs\Models\CompanyAlias;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The page of a company that was merged into another (CompanyMerger) is still
 * in search results and in people's bookmarks. Send it to the company that
 * took it over with a 301 instead of a 404, so the page keeps its ranking.
 */
final class MergedCompany
{
    public static function redirect(Request $request): RedirectResponse
    {
        $company = CompanyAlias::with('company')
            ->where('slug', (string) $request->route('company'))
            ->first()
            ?->company;

        if ($company === null) {
            throw new NotFoundHttpException;
        }

        return redirect()->route('companies.show', $company->slug, 301);
    }
}
