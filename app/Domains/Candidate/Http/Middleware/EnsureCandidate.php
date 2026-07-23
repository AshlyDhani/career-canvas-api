<?php

namespace App\Domains\Candidate\Http\Middleware;

use App\Domains\Shared\Support\ApiResponse;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gate the candidate domain to authenticated users with the `candidate` role.
 *
 * Referenced by FQCN directly in routes/candidate.php so no alias needs to be
 * registered in the shared bootstrap/app.php (parallel-safety, §3). Assumes
 * `auth:sanctum` already ran, so an absent user means the wrong role reached
 * here. We return the FORBIDDEN envelope (docs/API.md §4) directly rather than
 * throwing: Laravel's prepareException rewrites a thrown AuthorizationException
 * into a generic HttpException before the shared handler can tag it FORBIDDEN.
 */
class EnsureCandidate
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null || ! $user->isCandidate()) {
            return ApiResponse::error(
                'FORBIDDEN',
                'Only candidate accounts may access this resource.',
                status: 403,
            );
        }

        return $next($request);
    }
}
