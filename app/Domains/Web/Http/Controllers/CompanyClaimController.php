<?php

namespace App\Domains\Web\Http\Controllers;

use App\Domains\Employer\Models\EmployerProfile;
use App\Domains\Employer\Services\CompanyClaims;
use App\Domains\Shared\Http\Controllers\Controller;
use App\Domains\Web\Support\Seo;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * Where the link in the "confirm your work email" message lands: it shows the
 * employer the address is theirs, which is what links a listed company to
 * their account (CompanyClaims).
 */
class CompanyClaimController extends Controller
{
    public function __invoke(Request $request, int $profile, string $key, CompanyClaims $claims): View
    {
        $profile = EmployerProfile::with(['claimedCompany', 'company', 'user'])->find($profile);
        $company = $profile?->claimedCompany;

        // Opened twice, or after an admin already said yes: still good news.
        if ($profile !== null && $profile->claimApproved() && $company !== null && $request->hasValidSignature()) {
            return $this->page('linked', $company->name);
        }

        $valid = $request->hasValidSignature()
            && $profile !== null
            && $company !== null
            && $profile->hasPendingClaim()
            && hash_equals($claims->key($profile), $key);

        if (! $valid) {
            return $this->page('invalid');
        }

        $claims->confirmEmail($profile);

        return $this->page($profile->claimApproved() ? 'linked' : 'review', $company->name);
    }

    private function page(string $state, ?string $company = null): View
    {
        return view('pages.employer.claim', [
            'state' => $state,
            'company' => $company,
            'seo' => Seo::page('Confirm your work email', 'Confirm the work email you gave to link your company.', '/employer', robots: Seo::NOINDEX),
        ]);
    }
}
