<?php

namespace App\Filament\Employer\Http;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Everything in the recruitment workspace hangs off the employer's company. A
 * new employer account has none yet, so every page leads to the company form
 * until it is filled in.
 */
class EnsureCompanyProfile
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (
            $user !== null
            && $request->isMethod('GET')
            && ! $request->routeIs('filament.employer.pages.company-profile', 'filament.employer.auth.*')
            && $user->employerProfile === null
        ) {
            return redirect()->route('filament.employer.pages.company-profile');
        }

        return $next($request);
    }
}
